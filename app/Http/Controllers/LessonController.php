<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PathVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LessonController extends Controller
{
    public function show(Lesson $lesson): View|Response
    {
        try {
            Gate::authorize('view', $lesson);
        } catch (AuthorizationException $exception) {
            // الطفل الذي يصل إلى درس مقفل برابط مباشر لا يرى صفحة 403
            // الخام؛ بل صفحة عربية ودودة تشرح القفل وتدله على خطوته
            // التالية. غير الطفل (ولي أمر/زائر/بلا تسجيل) يبقى على 403
            // الخام كما كان — والحالة نفسها 403 هنا أيضًا.
            $locked = $this->lockedContextForChild($lesson);

            if ($locked !== null) {
                return response()->view('learn.lessons.locked', $locked, 403);
            }

            throw $exception;
        }

        $lesson->load(['level.pathVersion.pathway', 'media', 'challenge']);
        if (auth()->user()->isChild() && $lesson->challenge?->kind === 'ordering') {
            $challenge = $lesson->challenge;
            $config = $challenge->config;
            $steps = $config['steps'] ?? [];
            $expectedOrder = $challenge->grading_key['order'] ?? [];

            for ($offset = 1; $offset < count($steps); $offset++) {
                $shuffledSteps = array_merge(
                    array_slice($steps, $offset),
                    array_slice($steps, 0, $offset),
                );
                if (array_column($shuffledSteps, 'id') !== $expectedOrder) {
                    $config['steps'] = $shuffledSteps;
                    $challenge->setAttribute('config', $config);
                    break;
                }
            }
        }

        // مرساة زمنية خادمية لتتبع الفيديو: التغطية الجديدة تُقيد
        // بالزمن المنقضي منذ فتح الدرس/آخر اعتماد، فلا تُقبل 90%
        // بطلب فوري واحد. تُجدد فقط إن غابت أو قدمت (>10 دقائق)
        // حتى لا يصفّر تبويب ثانٍ زمن مشاهدة جارية.
        $enrollment = auth()->user()->isChild()
            ? auth()->user()->childProfile?->enrollment
            : null;
        $video = $lesson->media->firstWhere('kind', 'video');
        if ($enrollment && $video && (float) ($video->duration_seconds ?? 0) > 0 && $video->playableVideoSrc()) {
            try {
                $progress = LessonProgress::firstOrCreate(
                    ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
                    ['xp_awarded' => false],
                );
            } catch (QueryException) {
                // فتحان متزامنان أول مرة: القيد الفريد حسم، نعيد الاستعلام.
                $progress = LessonProgress::where('enrollment_id', $enrollment->id)
                    ->where('lesson_id', $lesson->id)->firstOrFail();
            }
            if ($progress->video_watch_anchor_at === null
                || $progress->video_watch_anchor_at->lt(now()->subMinutes(10))) {
                $progress->forceFill(['video_watch_anchor_at' => now()])->save();
            }
        }

        return view('lessons.show', [
            'lesson' => $lesson,
            'enrollment' => $enrollment,
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    /**
     * سياق صفحة القفل الودودة للطفل، أو null إن لم يكن القفل من نوع
     * «درس مقفل ضمن مسار الطفل» (عندها يبقى 403 الخام).
     *
     * ملاحظة: هذا للرسائل فقط؛ التفويض نفسه يبقى في LessonPolicy.
     */
    private function lockedContextForChild(Lesson $lesson): ?array
    {
        $user = auth()->user();
        if (! $user || ! $user->isChild()) {
            return null;
        }

        $enrollment = $user->childProfile?->enrollment()
            ->where('path_version_id', $lesson->level?->path_version_id)
            ->with('startLevel')
            ->first();

        if (! $enrollment) {
            // الطفل مسجَّل في مسار آخر (أو بلا تسجيل أصلًا): سياق الصفحة
            // العربية الودودة بدل 403 الخام، يدلّه على درسه التالي
            // في مساره هو (أو على اختبار تحديد المستوى).
            return $this->otherPathwayContextForChild($lesson);
        }

        if (! in_array($lesson->level?->pathVersion?->status, ['published', 'archived'], true)) {
            return null;
        }

        $startPosition = $enrollment->startLevel?->position;

        if ($startPosition === null) {
            $placement = $enrollment->pathVersion->assessments()
                ->where('kind', 'placement')
                ->first();

            return [
                'lesson' => $lesson,
                'reason' => 'placement',
                'nextLesson' => null,
                'pendingTest' => null,
                'placementAssessment' => $placement,
            ];
        }

        if ($lesson->level->position < $startPosition) {
            [$nextLesson, $pendingTest] = $this->guidanceFor($enrollment, $startPosition);

            return [
                'lesson' => $lesson,
                'reason' => 'skipped',
                'nextLesson' => $nextLesson,
                'pendingTest' => $pendingTest,
                'placementAssessment' => null,
            ];
        }

        $nextLesson = $this->nextUncompletedLesson($enrollment, $startPosition);

        if ($nextLesson === null) {
            // كل الدروس مكتملة لكن الدرس ما زال مقفلًا: العائق اختبار
            // نهاية مستوى سابق لم يُجتَز بعد.
            return [
                'lesson' => $lesson,
                'reason' => 'level_test',
                'nextLesson' => null,
                'pendingTest' => $this->firstUnpassedLevelTest($enrollment, $startPosition, $lesson->level->position),
                'placementAssessment' => null,
            ];
        }

        // الدرس التالي نفسه قد يكون مقفلًا باختبار مستوى سابق؛ عندها
        // الدليل الصحيح هو الاختبار لا الدرس.
        $pendingTest = $nextLesson->level->position > $startPosition
            ? $this->firstUnpassedLevelTest($enrollment, $startPosition, $nextLesson->level->position)
            : null;

        if ($pendingTest !== null) {
            return [
                'lesson' => $lesson,
                'reason' => 'level_test',
                'nextLesson' => null,
                'pendingTest' => $pendingTest,
                'placementAssessment' => null,
            ];
        }

        return [
            'lesson' => $lesson,
            'reason' => 'sequence',
            'nextLesson' => $nextLesson,
            'pendingTest' => null,
            'placementAssessment' => null,
        ];
    }

    /**
     * سياق ودود للطفل الذي يفتح درسًا من مسار غير مساره (أو بلا تسجيل
     * في أي مسار): يدلّه على درسه التالي في مساره، أو على اختبار
     * تحديد المستوى إن لم يكن مسجَّلًا بعد. null إن تعذّر تحديد أي
     * وجهة (عندها يبقى 403 الخام).
     */
    private function otherPathwayContextForChild(Lesson $lesson): ?array
    {
        // درس مسار آخر غير منشور/مؤرشف (مسودة) لا يظهر عنوانه
        // للطفل في صفحة القفل الودودة؛ يبقى 403 الخام بلا تسريب.
        if (! in_array($lesson->level?->pathVersion?->status, ['published', 'archived'], true)) {
            return null;
        }

        $user = auth()->user();
        $ownEnrollment = $user?->childProfile?->enrollment()->with('startLevel')->first();

        if ($ownEnrollment === null) {
            // بلا تسجيل: اختبار تحديد المستوى هو نقطة الدخول —
            // اختبار فئة الطفل العمرية (النسخة المنشورة لمسار
            // فئته، كما ينشئ EnrollmentEnsurer تسجيله)، لا اختبار
            // نسخة الدرس المقفل إن كان من فئة أخرى: فتحه كان
            // يرفضه AssessmentAttemptController لاختلاف النسخة.
            $placement = Assessment::query()
                ->where('kind', 'placement')
                ->whereHas('pathVersion', fn ($query) => $query
                    ->where('status', 'published')
                    ->whereHas('pathway', fn ($pathway) => $pathway
                        ->where('age_group', $user?->childProfile?->age_group)))
                ->orderByDesc(
                    PathVersion::query()
                        ->select('version_no')
                        ->whereColumn('path_versions.id', 'assessments.path_version_id')
                )
                ->first();

            if ($placement === null) {
                return null;
            }

            return [
                'lesson' => $lesson,
                'reason' => 'placement',
                'nextLesson' => null,
                'pendingTest' => null,
                'placementAssessment' => $placement,
            ];
        }

        $startPosition = $ownEnrollment->startLevel?->position;

        if ($startPosition === null) {
            $placement = $ownEnrollment->pathVersion->assessments()
                ->where('kind', 'placement')
                ->first();

            return [
                'lesson' => $lesson,
                'reason' => 'placement',
                'nextLesson' => null,
                'pendingTest' => null,
                'placementAssessment' => $placement,
            ];
        }

        [$nextLesson, $pendingTest] = $this->guidanceFor($ownEnrollment, $startPosition);

        return [
            'lesson' => $lesson,
            'reason' => 'other_pathway',
            'nextLesson' => $nextLesson,
            'pendingTest' => $pendingTest,
            'placementAssessment' => null,
        ];
    }

    /**
     * وجهة الإرشاد الصحيحة: الدرس التالي، أو اختبار نهاية المستوى
     * السابق إن كان الدرس التالي نفسه مقفلًا به (أو لا دروس متبقية
     * والاختبار هو العائق).
     *
     * @return array{0: ?Lesson, 1: mixed}
     */
    private function guidanceFor(Enrollment $enrollment, int $startPosition): array
    {
        $nextLesson = $this->nextUncompletedLesson($enrollment, $startPosition);

        if ($nextLesson === null) {
            $pendingTest = $this->firstUnpassedLevelTest($enrollment, $startPosition, PHP_INT_MAX);

            return [null, $pendingTest];
        }

        $pendingTest = $nextLesson->level->position > $startPosition
            ? $this->firstUnpassedLevelTest($enrollment, $startPosition, $nextLesson->level->position)
            : null;

        return $pendingTest !== null ? [null, $pendingTest] : [$nextLesson, null];
    }

    /** أول درس غير مكتمل من مستوى البداية فصاعدًا (بترتيب المستوى والدرس). */
    private function nextUncompletedLesson(Enrollment $enrollment, int $startPosition): ?Lesson
    {
        $completedIds = $enrollment->lessonProgress()
            ->whereNotNull('completed_at')
            ->pluck('lesson_id');

        return Lesson::query()
            ->join('levels', 'lessons.level_id', '=', 'levels.id')
            ->where('levels.path_version_id', $enrollment->path_version_id)
            ->where('levels.position', '>=', $startPosition)
            ->whereNotIn('lessons.id', $completedIds)
            ->orderBy('levels.position')
            ->orderBy('lessons.position')
            ->select('lessons.*')
            ->first();
    }

    /** أول اختبار نهاية مستوى غير مجتاز للمستويات [startPosition, beforePosition). */
    private function firstUnpassedLevelTest(
        Enrollment $enrollment,
        int $startPosition,
        int $beforePosition,
    ): ?Assessment {
        $tests = Assessment::query()
            ->where('path_version_id', $enrollment->path_version_id)
            ->where('kind', 'level_end')
            ->whereHas('level', fn ($query) => $query
                ->where('position', '>=', $startPosition)
                ->where('position', '<', $beforePosition))
            ->with('level')
            ->get()
            ->sortBy(fn (Assessment $test) => $test->level->position)
            ->values();

        if ($tests->isEmpty()) {
            return null;
        }

        $passedIds = $enrollment->assessmentAttempts()
            ->where('passed', true)
            ->pluck('assessment_id');

        return $tests->firstWhere(fn (Assessment $test) => ! $passedIds->contains($test->id));
    }
}
