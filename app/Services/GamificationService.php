<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ChildBadge;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class GamificationService
{
    /**
     * إكمال الدرس حسب SRS (FR-11 / BR-04): يُكمل الدرس فقط عند تحقق
     * الشروط الثلاثة معًا: مشاهدة الفيديو 90% + قراءة صريحة + محاولة
     * نشاط صالحة. لا تُمنح XP إلا عند الإكمال.
     * استثناء: شرط الفيديو ينطبق فقط عند وجود فيديو قابل للتتبع
     * (ملف مرفوع)؛ الدرس الذي فيديوه الوحيد رابط يوتيوب — بلا ملف
     * قابل للتشغيل — يُكمل بالقراءة + محاولة النشاط فقط.
     */
    public function tryCompleteLesson(Enrollment $enrollment, Lesson $lesson): ?LessonProgress
    {
        $progress = LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        if (! $progress
            || $progress->completed_at !== null
            || $progress->read_at === null
            || $progress->activity_tried_at === null) {
            return $progress;
        }

        // FR-08: شرط الفيديو 90% ينطبق فقط عند وجود فيديو قابل للتتبع
        // (ملف مرفوع يُشغَّل في <video>). الدرس الذي فيديوه الوحيد رابط
        // يوتيوب — بلا ملف قابل للتشغيل — يُكمل بالقراءة + محاولة
        // النشاط فقط؛ وإلا استحال إكمال الدروس المزروعة الـ 27 من الواجهة.
        if ($this->lessonHasPlayableVideo($lesson) && $progress->video_done_at === null) {
            return $progress;
        }

        $progress = $this->completeLesson($enrollment, $lesson);
        // completeLesson يعدّل xp_total وcompleted_at في الذاكرة فقط؛
        // الحفظ هنا لأن مسارات الفيديو/القراءة لا تحفظ التسجيل بعدها.
        $enrollment->save();

        return $progress;
    }

    /**
     * هل للدرس فيديو قابل للتتبع (ملف مرفوع يُشغَّل في <video>)؟
     * الفيديو المزروع بمفتاح وهمي أو رابط يوتيوب ليس قابلًا للتشغيل،
     * فيُعفى الدرس من شرط الفيديو 90% (FR-08).
     */
    private function lessonHasPlayableVideo(Lesson $lesson): bool
    {
        return $lesson->media->firstWhere('kind', 'video')?->playableVideoSrc() !== null;
    }

    public function completeLesson(Enrollment $enrollment, Lesson $lesson): LessonProgress
    {
        // قفل صفّي التسجيل والتقدم: طلبان متزامنان لا يمنحان XP مرتين.
        return DB::transaction(function () use ($enrollment, $lesson) {
            $lockedEnrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $enrollment->xp_total = $lockedEnrollment->xp_total;
            $enrollment->completed_at = $lockedEnrollment->completed_at;

            LessonProgress::firstOrCreate(
                ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
                ['xp_awarded' => false],
            );
            $progress = LessonProgress::where('enrollment_id', $enrollment->id)
                ->where('lesson_id', $lesson->id)
                ->lockForUpdate()
                ->firstOrFail();

            $progress->completed_at ??= now();
            if (! $progress->xp_awarded) {
                $progress->xp_awarded = true;
                $enrollment->xp_total += $lesson->reward_xp;
            }
            $progress->save();
            $enrollment->last_activity_at = now();

            return $this->afterLessonCompleted($enrollment, $progress);
        });
    }

    private function afterLessonCompleted(Enrollment $enrollment, LessonProgress $progress): LessonProgress
    {

        $completedCount = LessonProgress::where('enrollment_id', $enrollment->id)
            ->whereNotNull('completed_at')
            ->count();

        if ($completedCount >= 1) {
            $this->awardBadge($enrollment, 'first_lesson');
        }

        if ($completedCount >= 5) {
            $this->awardBadge($enrollment, 'five_lessons');
        }

        // «عابر المستوى» لا يُمنح بإكمال الدروس وحده: عبور المستوى هو
        // اجتياز اختبار نهايته (awardAssessmentPass)، تمييزًا يفرضه FR-14
        // بين إكمال الدروس واجتياز المستوى.

        // BR-06 / T-06: «المسار مكتمل» يتطلب نجاح آخر اختبار؛ اكتمال
        // الدروس وحده (حتى 100%) يبقي المسار بانتظار الاختبار.
        if ($this->allLessonsComplete($enrollment) && $this->lastLevelTestPassed($enrollment)) {
            $this->completePath($enrollment);
        }

        return $progress;
    }

    public function awardChallengeStars(
        Enrollment $enrollment,
        Challenge $challenge,
        ChallengeAttempt $attempt,
    ): void {
        if ($attempt->stars < 1) {
            return;
        }

        $starredChallenges = ChallengeAttempt::where('enrollment_id', $enrollment->id)
            ->where('stars', 3)
            ->distinct()
            ->count('challenge_id');

        if ($starredChallenges >= 5) {
            $this->awardBadge($enrollment, 'bright_star');
        }

        if ($challenge->kind === 'fix') {
            $this->awardBadge($enrollment, 'bug_hunter');
        }
    }

    public function awardAssessmentPass(
        Enrollment $enrollment,
        Assessment $assessment,
        AssessmentAttempt $attempt,
    ): void {
        if (! $attempt->passed) {
            return;
        }

        $alreadyPassed = AssessmentAttempt::where('enrollment_id', $enrollment->id)
            ->where('assessment_id', $assessment->id)
            ->where('passed', true)
            ->where('id', '!=', $attempt->id)
            ->exists();

        if (! $alreadyPassed) {
            $enrollment->xp_total += 30;
        }

        if ($assessment->kind === 'level_end') {
            $this->awardBadge($enrollment, 'level_passer');

            // FR-14: اجتياز اختبار المستوى الأخير مع اكتمال كل الدروس
            // يكمل المسار (تاريخ الإكمال يُسجَّل مرة واحدة في completePath).
            if ($this->isLastLevelAssessment($enrollment, $assessment)
                && $this->allLessonsComplete($enrollment)) {
                $this->completePath($enrollment);
            }
        }
    }

    private function allLessonsComplete(Enrollment $enrollment): bool
    {
        // دروس ما قبل مستوى البداية لا تُحتسب: الطفل المحدَّد في مستوى
        // متقدم لا يستطيع فتحها أصلًا (BR-03 / LessonPolicy)، فاشتراطها
        // كان يجعل «خريج المسار» مستحيلًا لمن بدأ من المستوى 2 أو 3.
        $startPosition = $enrollment->startLevel?->position ?? 1;
        $allLessonIds = $enrollment->pathVersion->levels()
            ->where('position', '>=', $startPosition)
            ->with('lessons:id,level_id')
            ->get()
            ->flatMap(fn ($level) => $level->lessons->pluck('id'));
        $completedLessonIds = LessonProgress::where('enrollment_id', $enrollment->id)
            ->whereNotNull('completed_at')
            ->pluck('lesson_id');

        return $allLessonIds->isNotEmpty() && $allLessonIds->diff($completedLessonIds)->isEmpty();
    }

    private function lastLevelTestPassed(Enrollment $enrollment): bool
    {
        $lastLevel = $this->lastLevel($enrollment);

        return $lastLevel !== null && $this->levelTestPassed($enrollment, $lastLevel->id);
    }

    private function isLastLevelAssessment(Enrollment $enrollment, Assessment $assessment): bool
    {
        $lastLevel = $this->lastLevel($enrollment);

        return $lastLevel !== null && $assessment->level_id === $lastLevel->id;
    }

    /**
     * آخر مستوى في نسخة المسار. ملاحظة: علاقة levels() مرتبة تصاعديًا
     * أصلًا، لذا لا يصح تقييدها بـ orderByDesc — يُستعلم المستوى مباشرة.
     */
    private function lastLevel(Enrollment $enrollment): ?Level
    {
        return Level::where('path_version_id', $enrollment->path_version_id)
            ->orderByDesc('position')
            ->first();
    }

    private function levelTestPassed(Enrollment $enrollment, int $levelId): bool
    {
        return AssessmentAttempt::where('enrollment_id', $enrollment->id)
            ->where('passed', true)
            ->whereHas('assessment', fn ($query) => $query
                ->where('kind', 'level_end')
                ->where('level_id', $levelId))
            ->exists();
    }

    public function completePath(Enrollment $enrollment): void
    {
        if ($enrollment->completed_at === null) {
            $enrollment->completed_at = now();
        }

        $this->awardBadge($enrollment, 'path_graduate');
    }

    public function awardBadge(Enrollment $enrollment, string $code): void
    {
        $badge = Badge::where('code', $code)->first();
        if ($badge) {
            try {
                ChildBadge::firstOrCreate(
                    ['child_id' => $enrollment->child_id, 'badge_id' => $badge->id],
                    ['earned_at' => now()],
                );
            } catch (QueryException) {
                // سباق منح متزامن: الوسام مُنح للتو، وهذا هو المطلوب.
            }
        }
    }
}
