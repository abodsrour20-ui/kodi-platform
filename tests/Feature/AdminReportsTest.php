<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تقارير المدير FR-22: تسجيل وتقدم مجمّعة حسب المسار
 * والفئة العمرية والفترة.
 */
class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_enrollment_and_progress_report(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->seedScenario(completedLessons: 2, xpTotal: 40);
        $this->actingAs($admin);

        $response = $this->get(route('admin.reports.index'));

        $response->assertOk();
        $response->assertSee('تقارير التسجيل والتقدم');
        $response->assertSee('مسار تجريبي');
        $response->assertSee('10-12');
        // تسجيل واحد، درسان مكتملان، متوسط XP‏ 40.
        $response->assertSee('<td class="px-3 py-3">1</td>', false);
        $response->assertSee('<td class="px-3 py-3">2</td>', false);
        $response->assertSee('40.0');
        $response->assertSee(now()->format('Y-m'));
    }

    public function test_admin_sees_empty_state_without_enrollments(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($admin);

        $response = $this->get(route('admin.reports.index'));

        $response->assertOk();
        $response->assertSee('لا توجد تسجيلات بعد.');
        $response->assertSee('لا يوجد أطفال مسجلون بعد.');
    }

    public function test_parent_cannot_view_reports(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $this->actingAs($parent);

        $this->get(route('admin.reports.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.reports.index'))->assertRedirect('/login');
    }

    private function seedScenario(int $completedLessons, int $xpTotal): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'reports-test-path',
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $pathVersion->id,
            'title' => 'مستوى تجريبي',
            'position' => 1,
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => $xpTotal,
        ]);

        for ($i = 1; $i <= $completedLessons; $i++) {
            $lesson = Lesson::create([
                'level_id' => $level->id,
                'title' => "درس {$i}",
                'body' => 'محتوى الدرس',
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => $i,
            ]);
            LessonProgress::create([
                'enrollment_id' => $enrollment->id,
                'lesson_id' => $lesson->id,
                'completed_at' => now(),
                'xp_awarded' => true,
            ]);
        }
    }
}
