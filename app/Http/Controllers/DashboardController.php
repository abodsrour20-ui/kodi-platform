<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Badge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Pathway;
use App\Models\User;
use App\Services\EnrollmentEnsurer;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function parent(): View
    {
        // شفاء كسول كما في قائمة الأطفال: لوحة ولي الأمر هي صفحة
        // ما بعد الدخول، فلا تُظهر طفلًا بلا تسجيل ومساره منشور.
        foreach (request()->user()->children()->whereDoesntHave('enrollment')->get() as $unenrolled) {
            EnrollmentEnsurer::ensureForChild($unenrolled);
        }

        return view('dashboards.parent', [
            'children' => request()->user()->children()->with('enrollment.pathVersion.pathway')->orderBy('children.id')->get(),
        ]);
    }

    public function learn(): View
    {
        $child = request()->user()->childProfile;
        abort_unless($child, 403);

        // إنشاء كسول: طفل أُنشئ قبل نشر مساره يُسجَّل فور دخوله بعد النشر.
        EnrollmentEnsurer::ensureForChild($child);
        $enrollment = $child->enrollment()
            ->with(['pathVersion.pathway', 'startLevel'])
            ->first();

        if (! $enrollment) {
            return view('dashboards.learn-waiting');
        }

        return view('dashboards.learn', self::learnData($enrollment, $child, request()->user()));
    }

    /**
     * بيانات لوحة التعلم الواحدة — تُستخدم هنا وفي معاينة ولي الأمر
     * (Parent\ChildController::preview) حتى يرى الوالد اللوحة كما يراها
     * الطفل تمامًا: نفس التقدم والدروس والأقفال والأوسمة.
     */
    public static function learnData(Enrollment $enrollment, Child $child, User $viewingAs): array
    {
        // أعمدة العرض اللازمة فقط: بلا body الدروس ولا config/
        // grading_key التحديات الكاملة في كل فتح للوحة الطفل.
        $enrollment->load([
            'pathVersion.levels' => fn ($query) => $query
                ->select(['id', 'path_version_id', 'title', 'position'])
                ->orderBy('position'),
            'pathVersion.levels.lessons' => fn ($query) => $query
                ->select(['id', 'level_id', 'title', 'position'])
                ->with([
                    'challenge:id,lesson_id,kind',
                    'progress' => fn ($progress) => $progress
                        ->select(['id', 'enrollment_id', 'lesson_id', 'completed_at'])
                        ->where('enrollment_id', $enrollment->id),
                ])
                ->orderBy('position'),
        ]);
        $placementAssessment = $enrollment->pathVersion->assessments()
            ->select(['id', 'path_version_id', 'kind'])
            ->where('kind', 'placement')
            ->first();

        // دروس ما قبل مستوى البداية لا تُحتسب: لا تظهر في الرحلة أصلًا ولا
        // يمكن إكمالها، فعدّها كان يجعل شريط التقدم عاجزًا عن بلوغ 100%.
        $startPosition = $enrollment->startLevel?->position;
        $badges = $child->childBadges()->with('badge')->orderByDesc('earned_at')->orderByDesc('id')->get();
        // الأوسمة المعروضة هي القابلة للتحقق في هذا التسجيل فقط:
        // «المثابر» يحتاج 5 دروس مطلوبة (من مستوى البداية)، و«نجم
        // ساطع» 5 تحديات مطلوبة، و«صائد الأخطاء» تحدي إصلاح واحدًا
        // على الأقل في الدروس المطلوبة. المكتسب يبقى معروضًا دائمًا.
        $requiredLessons = $enrollment->pathVersion->levels
            ->filter(fn ($level) => $startPosition === null || $level->position >= $startPosition)
            ->flatMap(fn ($level) => $level->lessons);
        $requiredChallenges = $requiredLessons
            ->map(fn ($lesson) => $lesson->challenge)
            ->filter();
        // المجموع والمكتمل من الدروس والتقدم المحمّلين أصلًا أعلاه،
        // بلا استعلامي عدّ إضافيين.
        $totalLessons = $requiredLessons->count();
        $completedLessons = $requiredLessons
            ->filter(fn ($lesson) => $lesson->progress->first()?->completed_at !== null)
            ->count();
        $earnedBadgeIds = $badges->pluck('badge_id');
        // «نجم ساطع» قابل فقط إن بقيت 5 تحديات يمكن نيل 3 نجوم
        // فيها: ما نال 3 + ما لم يُحاول بعد (المحاولة الأولى
        // الخاطئة تجعل 3 نجوم مستحيلة في ذلك التحدي).
        $attemptedChallengeIds = $enrollment->challengeAttempts()
            ->distinct()->pluck('challenge_id');
        $threeStarChallengeIds = $enrollment->challengeAttempts()
            ->where('stars', 3)->distinct()->pluck('challenge_id');
        $brightStarAttainable = $requiredChallenges->filter(
            fn ($challenge) => $threeStarChallengeIds->contains($challenge->id)
                || ! $attemptedChallengeIds->contains($challenge->id)
        )->count() >= 5;
        $allBadges = Badge::orderBy('id')->get()
            ->filter(fn (Badge $badge) => $earnedBadgeIds->contains($badge->id)
                || match ($badge->code) {
                    'five_lessons' => $requiredLessons->count() >= 5,
                    'bright_star' => $brightStarAttainable,
                    'bug_hunter' => $requiredChallenges->contains(
                        fn ($challenge) => $challenge->kind === 'fix',
                    ),
                    default => true,
                })
            ->values();

        // المسارات الأخرى (للاطلاع فقط): كل مسار منشور غير مسار الطفل.
        $otherPathways = Pathway::query()
            ->select(['id', 'title', 'age_group'])
            ->with([
                'publishedVersion:id,pathway_id',
                'publishedVersion.levels:id,path_version_id',
                'publishedVersion.levels.lessons:id,level_id',
            ])
            ->where('id', '!=', $enrollment->pathVersion->pathway_id)
            ->get();

        // الدرس التالي المتاح: أول درس غير مكتمل يسمح به LessonPolicy —
        // السياسة هي مصدر الحقيقة الوحيد؛ ما عداه مقفل في العرض.
        $nextLesson = self::nextAvailableLesson($enrollment, $viewingAs);

        // اختبارات نهايات المستويات: زر البدء يظهر عند اكتمال دروس
        // المستوى، وحالة الاجتياز تظهر بعد النجاح.
        $levelEndTests = self::levelEndTests($enrollment);

        return compact(
            'enrollment',
            'completedLessons',
            'totalLessons',
            'badges',
            'allBadges',
            'placementAssessment',
            'otherPathways',
            'nextLesson',
            'levelEndTests',
        );
    }

    private static function nextAvailableLesson(Enrollment $enrollment, User $viewingAs): ?Lesson
    {
        if ($enrollment->start_level_id === null) {
            return null;
        }

        $completedIds = $enrollment->lessonProgress()
            ->whereNotNull('completed_at')
            ->pluck('lesson_id');

        $lessons = Lesson::query()
            ->join('levels', 'lessons.level_id', '=', 'levels.id')
            ->where('levels.path_version_id', $enrollment->path_version_id)
            ->where('levels.position', '>=', $enrollment->startLevel->position)
            ->orderBy('levels.position')
            ->orderBy('lessons.position')
            // ما تحتاجه السياسة والعرض فقط (لا body الدرس).
            ->select(['lessons.id', 'lessons.level_id', 'lessons.title', 'lessons.position', 'lessons.deleted_at'])
            ->get();

        foreach ($lessons as $lesson) {
            if ($completedIds->contains($lesson->id)) {
                continue;
            }

            // أول درس غير مكتمل: إن سمحت السياسة به فهو التالي، وإلا فكل
            // ما بعده مقفل أيضًا (التسلسل) فلا درس تالٍ.
            return Gate::forUser($viewingAs)->allows('view', $lesson) ? $lesson : null;
        }

        return null;
    }

    private static function levelEndTests(Enrollment $enrollment): array
    {
        $assessments = Assessment::query()
            ->select(['id', 'path_version_id', 'level_id', 'kind'])
            ->where('path_version_id', $enrollment->path_version_id)
            ->where('kind', 'level_end')
            ->whereNotNull('level_id')
            ->get()
            ->keyBy('level_id');

        if ($assessments->isEmpty()) {
            return [];
        }

        $passedIds = AssessmentAttempt::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('passed', true)
            ->whereIn('assessment_id', $assessments->pluck('id'))
            ->pluck('assessment_id');

        $tests = [];
        foreach ($assessments as $levelId => $assessment) {
            $tests[$levelId] = [
                'assessment' => $assessment,
                'passed' => $passedIds->contains($assessment->id),
            ];
        }

        return $tests;
    }
}
