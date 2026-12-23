<?php

namespace App\Policies;

use App\Models\AssessmentAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\User;

class LessonPolicy
{
    public function view(User $user, Lesson $lesson): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isChild()) {
            return false;
        }

        // الدرس المؤرشف (محذوف مؤقتًا) لا يراه الطفل أبدًا ولا وسائطه.
        if ($lesson->trashed()) {
            return false;
        }

        $pathVersion = $lesson->level?->pathVersion;

        if (! in_array($pathVersion?->status, ['published', 'archived'], true)) {
            return false;
        }

        $enrollment = $user->childProfile?->enrollment()
            ->where('path_version_id', $pathVersion->id)
            ->with('startLevel')
            ->first();

        if (! $enrollment || $enrollment->start_level_id === null) {
            return false;
        }

        $startPosition = $enrollment->startLevel?->position;

        if ($startPosition === null || $lesson->level->position < $startPosition) {
            return false;
        }

        // FR-14 / T-05: لا يُفتح درس مستوى لاحق قبل اجتياز اختبار نهاية
        // كل مستوى سابق له من مستوى البداية حتى مستواه. الرسوب (3 من 5)
        // يبقي التالي مقفلًا، والنجاح (4 من 5) يفتحه. دروس مستوى البداية
        // نفسه لا تحتاج اختبارًا سابقًا، والمستويات المتجاوزة بتحديد
        // المستوى (BR-03) خارج هذا الفحص أصلًا.
        if ($lesson->level->position > $startPosition) {
            $passedLevelIds = AssessmentAttempt::query()
                ->where('enrollment_id', $enrollment->id)
                ->where('passed', true)
                ->whereHas('assessment', fn ($query) => $query->where('kind', 'level_end'))
                ->with('assessment:id,level_id')
                ->get()
                ->pluck('assessment.level_id');

            $requiredLevelIds = Level::query()
                ->where('path_version_id', $pathVersion->id)
                ->where('position', '>=', $startPosition)
                ->where('position', '<', $lesson->level->position)
                ->pluck('id');

            if ($requiredLevelIds->diff($passedLevelIds)->isNotEmpty()) {
                return false;
            }
        }

        // التسلسل (BR-05): لا يُفتح الدرس قبل إكمال كل الدروس السابقة له
        // من مستوى البداية حتى درسه.
        $completedLessonIds = LessonProgress::where('enrollment_id', $enrollment->id)
            ->whereNotNull('completed_at')
            ->pluck('lesson_id');

        $previousLessonIds = Lesson::query()
            ->join('levels', 'lessons.level_id', '=', 'levels.id')
            ->where('levels.path_version_id', $pathVersion->id)
            ->where(function ($query) use ($startPosition, $lesson) {
                $query->where(function ($query) use ($startPosition, $lesson) {
                    $query->where('levels.position', '>=', $startPosition)
                        ->where('levels.position', '<', $lesson->level->position);
                })->orWhere(function ($query) use ($lesson) {
                    $query->where('levels.position', $lesson->level->position)
                        ->where('lessons.position', '<', $lesson->position);
                });
            })
            ->pluck('lessons.id');

        return $previousLessonIds->diff($completedLessonIds)->isEmpty();
    }
}
