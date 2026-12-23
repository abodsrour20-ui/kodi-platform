<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChallengeAttempt;
use App\Models\Child;
use App\Models\ChildBadge;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $parentsCount = User::where('role', 'parent')->count();
        $childrenCount = Child::count();
        $pathwaysCount = Pathway::count();
        $lessonsCount = Lesson::whereHas('level.pathVersion', fn ($q) => $q->where('status', 'published'))->count();
        $enrollmentsCount = Enrollment::count();
        $completionPercent = $enrollmentsCount
            ? (int) floor(Enrollment::whereNotNull('completed_at')->count() / $enrollmentsCount * 100)
            : 0;

        // الأوسمة الممنوحة فعلًا (من سجلات child_badges) — لا أرقام مختلَقة.
        $badgesAwarded = ChildBadge::count();

        // النشاط الأسبوعي الحقيقي (آخر 7 أيام حتى اليوم):
        // الدروس المكتملة من lesson_progress.completed_at، والتحديات
        // المكتملة من محاولات التحدي الصحيحة (challenge_attempts.is_correct).
        // الأيام بتوقيت فلسطين (Asia/Hebron) لا UTC: نشاط بعد
        // منتصف الليل محليًا كان يُنسب لليوم السابق. التخزين يبقى
        // UTC؛ نحوّل حدود الأسبوع إلى UTC للاستعلام ونجمّع في PHP
        // بعد التحويل (DATE() في SQL تجمّع بتوقيت التخزين).
        $today = Carbon::today('Asia/Hebron');
        $days = collect(range(6, 0))->map(function (int $ago) use ($today) {
            $date = $today->copy()->subDays($ago);

            return [
                'date' => $date->toDateString(),
                'label' => self::arabicDayName($date->dayOfWeek),
            ];
        })->all();
        $weekStartUtc = $today->copy()->subDays(6)->startOfDay()->utc();
        $weekEndUtc = $today->copy()->endOfDay()->utc();

        // تجميع بمؤشر (cursor) لا تحميل كل الطوابع دفعة واحدة:
        // ذاكرة ثابتة مهما كبرت محاولات الأسبوع.
        $countByHebronDay = function ($query, string $column) {
            $counts = collect();
            foreach ($query->select($column)->cursor() as $row) {
                $day = Carbon::parse($row->{$column}, 'UTC')
                    ->setTimezone('Asia/Hebron')->toDateString();
                $counts[$day] = ($counts[$day] ?? 0) + 1;
            }

            return $counts;
        };

        $completedLessonsByDay = $countByHebronDay(
            LessonProgress::whereNotNull('completed_at')
                ->whereBetween('completed_at', [$weekStartUtc, $weekEndUtc]),
            'completed_at',
        );

        // أول إجابة صحيحة فقط لكل (تسجيل، تحدٍّ): إعادة حل التحدي
        // نفسه للتدرب لا تضخّم «التحديات المكتملة» الأسبوعية.
        $completedChallengesByDay = collect();
        $seenChallengePairs = [];
        $firstCorrect = ChallengeAttempt::where('is_correct', true)
            ->whereBetween('created_at', [$weekStartUtc, $weekEndUtc])
            ->whereNotExists(function ($query) use ($weekStartUtc) {
                $query->selectRaw('1')->from('challenge_attempts as earlier')
                    ->whereColumn('earlier.enrollment_id', 'challenge_attempts.enrollment_id')
                    ->whereColumn('earlier.challenge_id', 'challenge_attempts.challenge_id')
                    ->where('earlier.is_correct', true)
                    ->where('earlier.created_at', '<', $weekStartUtc);
            })
            ->orderBy('created_at')->orderBy('id')
            ->select(['enrollment_id', 'challenge_id', 'created_at']);
        foreach ($firstCorrect->cursor() as $attempt) {
            $pair = $attempt->enrollment_id.':'.$attempt->challenge_id;
            if (isset($seenChallengePairs[$pair])) {
                continue;
            }
            $seenChallengePairs[$pair] = true;
            $day = Carbon::parse($attempt->created_at, 'UTC')->setTimezone('Asia/Hebron')->toDateString();
            $completedChallengesByDay[$day] = ($completedChallengesByDay[$day] ?? 0) + 1;
        }

        $weeklyActivity = collect($days)->map(function (array $day) use ($completedLessonsByDay, $completedChallengesByDay) {
            return [
                'date' => $day['date'],
                'label' => $day['label'],
                'lessons' => (int) ($completedLessonsByDay[$day['date']] ?? 0),
                'challenges' => (int) ($completedChallengesByDay[$day['date']] ?? 0),
            ];
        })->all();

        // حالة المسارات التعليمية: أحدث نسخة فقط لكل مسار عبر
        // استعلام فرعي، بدل تحميل كل النسخ واختيار الأولى في PHP.
        // الرقم والحالة من أحدث نسخة نفسها: مسودة v2 لا تظهر
        // «منشور» لمجرد وجود v1 منشورة.
        $latestVersion = fn (string $column) => PathVersion::select($column)
            ->whereColumn('path_versions.pathway_id', 'pathways.id')
            ->orderByDesc('version_no')
            ->limit(1);
        $publishedVersionNo = fn () => PathVersion::select('version_no')
            ->whereColumn('path_versions.pathway_id', 'pathways.id')
            ->where('status', 'published')
            ->orderByDesc('version_no')
            ->limit(1);
        $draftVersionNo = fn () => PathVersion::select('version_no')
            ->whereColumn('path_versions.pathway_id', 'pathways.id')
            ->where('status', 'draft')
            ->orderByDesc('version_no')
            ->limit(1);
        $pathwaysStatus = Pathway::query()
            ->select(['id', 'title', 'age_group'])
            ->addSelect(['version_no' => $latestVersion('version_no')])
            ->addSelect(['status' => $latestVersion('status')])
            ->addSelect(['published_version_no' => $publishedVersionNo()])
            ->addSelect(['draft_version_no' => $draftVersionNo()])
            ->orderBy('age_group')
            ->get()
            ->map(fn (Pathway $pathway) => [
                'title' => $pathway->title,
                'age_group' => $pathway->age_group,
                'version_no' => $pathway->version_no !== null ? (int) $pathway->version_no : null,
                'status' => $pathway->status,
                'published_version_no' => $pathway->published_version_no !== null ? (int) $pathway->published_version_no : null,
                'draft_version_no' => $pathway->draft_version_no !== null ? (int) $pathway->draft_version_no : null,
            ]);

        return view('admin.dashboard', compact(
            'parentsCount',
            'childrenCount',
            'pathwaysCount',
            'lessonsCount',
            'completionPercent',
            'badgesAwarded',
            'weeklyActivity',
            'pathwaysStatus',
        ));
    }

    private static function arabicDayName(int $dayOfWeek): string
    {
        return [
            0 => 'الأحد',
            1 => 'الاثنين',
            2 => 'الثلاثاء',
            3 => 'الأربعاء',
            4 => 'الخميس',
            5 => 'الجمعة',
            6 => 'السبت',
        ][$dayOfWeek] ?? '';
    }
}
