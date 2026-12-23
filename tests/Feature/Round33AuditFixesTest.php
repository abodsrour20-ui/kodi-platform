<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Services\VideoProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 33. */
class Round33AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_clears_stale_intended_destination(): void
    {
        $this->withSession(['url.intended' => 'http://localhost/parent/children/999/preview'])
            ->post(route('parent.register.store'), [
                'name' => 'ولي جديد',
                'email' => 'new-parent@example.test',
                'password' => 'ParentPass123',
                'password_confirmation' => 'ParentPass123',
            ])
            ->assertRedirect(route('parent.dashboard'))
            ->assertSessionMissing('url.intended');
    }

    public function test_instant_video_coverage_is_trimmed_by_server_clock(): void
    {
        [$user, $lesson] = $this->videoScenario();
        $this->actingAs($user);

        // طلب فوري بلا فتح الدرس: يُعتمد ربع المدة فقط (15 من 60).
        $this->postJson(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertOk()->assertJson(['watched_percent' => 25, 'video_done' => false]);

        // طلب فوري ثانٍ لا يضيف إلا هامش التقريب تقريبًا.
        $this->postJson(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[15, 54]],
        ])->assertOk()->assertJson(['video_done' => false]);
    }

    public function test_video_limit_new_coverage_unit(): void
    {
        $this->assertSame(
            [[0.0, 15.0]],
            VideoProgressService::limitNewCoverage([[0, 10]], [[0, 30]], 5),
        );
    }

    public function test_placement_intended_reaches_explanation_and_forgot_is_denied(): void
    {
        $parent = User::factory()->parent()->create([
            'email' => 'intended-parent@example.test',
            'password' => 'ParentPass123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->withSession(['url.intended' => 'http://localhost/placement'])
            ->post(route('login.store'), [
                'identity' => $parent->email,
                'password' => 'ParentPass123',
                'role' => 'parent',
            ])
            ->assertRedirect(route('placement.start'));

        $this->post(route('logout'));
        $this->withSession(['url.intended' => 'http://localhost/forgot-password'])
            ->post(route('login.store'), [
                'identity' => $parent->email,
                'password' => 'ParentPass123',
                'role' => 'parent',
            ])
            ->assertRedirect(route('parent.dashboard'));
    }

    public function test_must_change_parent_with_booking_age_continues_to_child_create(): void
    {
        $parent = User::factory()->parent()->create([
            'password' => 'TempPass123',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $this->actingAs($parent)
            ->withSession(['booking_age_group' => '10-12'])
            ->put(route('password.change.update'), [
                'password' => 'NewParentPass123',
                'password_confirmation' => 'NewParentPass123',
            ])
            ->assertRedirect(route('parent.children.create'));
    }

    public function test_games_have_persistent_live_region(): void
    {
        $js = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringContainsString("live.setAttribute('aria-live', 'polite')", $js);
        $this->assertStringContainsString('announceGame(id, box, feedbackText)', $js);
        $this->assertStringNotContainsString('<div role="status" class="mt-3 rounded-2xl', $js);
    }

    private function videoScenario(): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'r33-video-path',
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $version->id,
            'title' => 'مستوى',
            'position' => 1,
        ]);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس',
            'body' => 'محتوى',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => 'https://example.test/video.mp4',
            'duration_seconds' => 60,
            'position' => 1,
        ]);
        Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $version->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        return [$user, $lesson];
    }
}
