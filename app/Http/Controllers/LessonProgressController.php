<?php

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Services\GamificationService;
use App\Services\VideoProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LessonProgressController extends Controller
{
    /**
     * تسجيل تقدّم مشاهدة الفيديو (FR-08 / BR-04): تُرسل الأجزاء المشاهَدة
     * كفترات [بداية، نهاية] بالثواني، وتُدمج مع المخزّن، وتُحسب التغطية
     * الفريدة من مدة فيديو الدرس. عند بلوغ 90% يُسجَّل video_done_at.
     * تكرار الثواني لا يُضاعف، والقفز للنهاية وحده لا يكفي.
     */
    public function updateVideo(
        Request $request,
        Lesson $lesson,
        GamificationService $gamification,
    ): JsonResponse {
        Gate::authorize('view', $lesson);
        abort_unless($request->user()->isChild(), 403);

        $enrollment = $request->user()->childProfile?->enrollment;
        abort_unless($enrollment, 403);

        $validated = $request->validate([
            // حد لعدد الفترات وقيمها حتى لا تُغرق قاعدة البيانات بطلب واحد.
            'played_ranges' => ['required', 'array', 'min:1', 'max:100'],
            'played_ranges.*' => ['required', 'array', 'size:2'],
            'played_ranges.*.0' => ['required', 'numeric', 'min:0', 'max:86400'],
            'played_ranges.*.1' => ['required', 'numeric', 'max:86400', 'gt:played_ranges.*.0'],
        ]);

        $video = $lesson->media->firstWhere('kind', 'video');
        $duration = (float) ($video?->duration_seconds ?? 0);
        abort_unless($duration > 0, 422, 'لا يوجد فيديو محدد المدة لهذا الدرس.');
        abort_unless($video && $video->playableVideoSrc(), 422, 'لا يوجد فيديو قابل للتشغيل لهذا الدرس.');

        // قفل التسجيل والتقدم حتى لا تتصارع طلبات متزامنة على XP.
        [$merged, $percent, $progress, $completed] = DB::transaction(function () use ($enrollment, $lesson, $validated, $duration, $gamification) {
            $lockedEnrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            LessonProgress::firstOrCreate(
                ['enrollment_id' => $lockedEnrollment->id, 'lesson_id' => $lesson->id],
                ['xp_awarded' => false],
            );
            $progress = LessonProgress::where('enrollment_id', $lockedEnrollment->id)
                ->where('lesson_id', $lesson->id)
                ->lockForUpdate()
                ->firstOrFail();

            $candidate = VideoProgressService::mergeRanges(
                array_merge($progress->played_ranges ?? [], $validated['played_ranges']),
                $duration,
            );
            // قيد زمني خادمي: تغطية جديدة لا تتجاوز الزمن الحقيقي
            // المنقضي منذ فتح الدرس/آخر اعتماد × أقصى سرعة معتمدة
            // (2×) + هامش تقريب. بلا مرساة (طلب مباشر دون فتح
            // الدرس) يُعتمد ربع المدة كحد أقصى 20 ثانية فقط.
            $now = now();
            if ($progress->video_watch_anchor_at === null) {
                $allowance = min(20.0, max(2.0, $duration * 0.25));
            } else {
                $elapsed = max(0.0, $progress->video_watch_anchor_at->diffInSeconds($now, false));
                // هامش التقريب مرة واحدة لكل نافذة حقيقية فقط:
                // منحه مع كل طلب كان يُستنزف بانفجار 60 طلبًا فوريًا
                // فيُعتمد 30 ثانية دون مشاهدة.
                $allowance = $elapsed * 2 + ($elapsed >= 5 ? 0.5 : 0.0);
            }
            $merged = VideoProgressService::limitNewCoverage(
                $progress->played_ranges ?? [],
                $candidate,
                $allowance,
            );
            $progress->video_watch_anchor_at = $now;
            $percent = VideoProgressService::watchedPercent($merged, $duration);

            $progress->played_ranges = $merged;
            $lockedEnrollment->last_activity_at = now();
            $lockedEnrollment->save();
            if ($percent >= 90) {
                $progress->video_done_at ??= now();
            }
            $progress->save();

            $completed = $gamification->tryCompleteLesson($lockedEnrollment, $lesson);

            return [$merged, $percent, $progress, $completed];
        });

        return response()->json([
            'played_ranges' => $merged,
            'watched_percent' => $percent,
            'video_done' => $progress->video_done_at !== null,
            'completed' => $completed?->completed_at !== null,
        ]);
    }

    /**
     * زر «قرأت الدرس» (FR-09): فعل صريح من الطفل يسجّل read_at مرة واحدة.
     */
    public function markRead(
        Request $request,
        Lesson $lesson,
        GamificationService $gamification,
    ): RedirectResponse {
        Gate::authorize('view', $lesson);
        abort_unless($request->user()->isChild(), 403);

        $enrollment = $request->user()->childProfile?->enrollment;
        abort_unless($enrollment, 403);

        DB::transaction(function () use ($enrollment, $lesson, $gamification) {
            $lockedEnrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            LessonProgress::firstOrCreate(
                ['enrollment_id' => $lockedEnrollment->id, 'lesson_id' => $lesson->id],
                ['xp_awarded' => false],
            );
            $progress = LessonProgress::where('enrollment_id', $lockedEnrollment->id)
                ->where('lesson_id', $lesson->id)
                ->lockForUpdate()
                ->firstOrFail();

            // idempotent: إعادة الضغط لا تغيّر وقت القراءة الأول.
            $progress->read_at ??= now();
            $progress->save();

            $gamification->tryCompleteLesson($lockedEnrollment, $lesson);
            // القراءة نشاط صريح: آخر نشاط يتحدث حتى لو لم يكتمل الدرس بعد.
            $lockedEnrollment->last_activity_at = now();
            $lockedEnrollment->save();
        });

        return redirect()
            ->route('learn.lessons.show', $lesson)
            ->with('status', 'تم تسجيل قراءة الدرس.');
    }
}
