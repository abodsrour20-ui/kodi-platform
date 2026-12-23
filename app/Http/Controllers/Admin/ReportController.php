<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * تقارير التسجيل والتقدم (FR-22): مجمّعة حسب المسار والفئة العمرية
     * والفترة، من البيانات الموجودة فقط، دون مكتبات رسوم بيانية.
     */
    public function index(): View
    {
        $byPathway = Enrollment::query()
            ->join('path_versions', 'enrollments.path_version_id', '=', 'path_versions.id')
            ->join('pathways', 'path_versions.pathway_id', '=', 'pathways.id')
            ->select([
                'pathways.id as pathway_id',
                'pathways.title as pathway_title',
                'pathways.age_group',
                DB::raw('COUNT(*) as enrollments_count'),
                DB::raw('COUNT(DISTINCT enrollments.child_id) as children_count'),
                DB::raw('COALESCE(AVG(enrollments.xp_total), 0) as avg_xp'),
            ])
            ->groupBy('pathways.id', 'pathways.title', 'pathways.age_group')
            ->orderBy('pathways.age_group')
            ->orderBy('pathways.title')
            ->get();

        $completedByPathway = LessonProgress::query()
            ->join('enrollments', 'lesson_progress.enrollment_id', '=', 'enrollments.id')
            ->join('path_versions', 'enrollments.path_version_id', '=', 'path_versions.id')
            ->whereNotNull('lesson_progress.completed_at')
            ->select([
                'path_versions.pathway_id',
                DB::raw('COUNT(*) as completed_lessons'),
            ])
            ->groupBy('path_versions.pathway_id')
            ->pluck('completed_lessons', 'pathway_id');

        $byPathway->each(function ($row) use ($completedByPathway) {
            $row->completed_lessons = (int) ($completedByPathway[$row->pathway_id] ?? 0);
        });

        $byAgeGroup = Child::query()
            ->leftJoin('enrollments', 'children.id', '=', 'enrollments.child_id')
            ->select([
                'children.age_group',
                DB::raw('COUNT(DISTINCT children.id) as children_count'),
                DB::raw('COUNT(enrollments.id) as enrollments_count'),
            ])
            ->groupBy('children.age_group')
            ->orderBy('children.age_group')
            ->get();

        // الشهر بتوقيت فلسطين (Asia/Hebron) لا UTC: تسجيل أول
        // الشهر بعد منتصف الليل محليًا كان يُنسب للشهر السابق.
        // التخزين UTC؛ نجلب طوابع آخر 12 شهرًا محليًا ونجمّع في
        // PHP بعد التحويل (محمول بين محركات قواعد البيانات).
        $monthsStartUtc = Carbon::now('Asia/Hebron')->startOfMonth()
            ->subMonths(11)->utc();
        $monthCounts = collect();
        foreach (Enrollment::query()->where('created_at', '>=', $monthsStartUtc)->select('created_at')->cursor() as $row) {
            $month = Carbon::parse($row->created_at, 'UTC')->setTimezone('Asia/Hebron')->format('Y-m');
            $monthCounts[$month] = ($monthCounts[$month] ?? 0) + 1;
        }
        // الأشهر الـ12 كلها حتى الصفرية: حذفها كان يخفي الفجوات
        // ويعرض «لا توجد تسجيلات بعد» رغم وجود تسجيلات أقدم.
        $byMonth = collect(range(0, 11))
            ->map(function (int $ago) use ($monthCounts) {
                $month = Carbon::now('Asia/Hebron')->startOfMonth()->subMonths($ago)->format('Y-m');

                return (object) [
                    'month' => $month,
                    'enrollments_count' => (int) ($monthCounts[$month] ?? 0),
                ];
            })
            ->values();

        return view('admin.reports.index', [
            'byPathway' => $byPathway,
            'byAgeGroup' => $byAgeGroup,
            'byMonth' => $byMonth,
            'totals' => [
                'enrollments' => Enrollment::count(),
                'children' => Child::count(),
                'completed_lessons' => LessonProgress::whereNotNull('completed_at')->count(),
                'completed_enrollments' => Enrollment::whereNotNull('completed_at')->count(),
            ],
        ]);
    }
}
