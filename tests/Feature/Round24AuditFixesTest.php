<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Services\VideoProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** إصلاحات الجولة 24. */
class Round24AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
    }

    private function lesson(string $status = 'draft', string $ageGroup = '7-9'): Lesson
    {
        $pathway = Pathway::create(['age_group' => $ageGroup, 'title' => 'مسار', 'slug' => 'r24-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => $status]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);

        return Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'none', 'reward_xp' => 10, 'position' => 1,
        ]);
    }

    public function test_login_ip_cap_rejects_before_identity_keys(): void
    {
        $ip = '203.0.113.77';
        for ($i = 0; $i < 60; $i++) {
            RateLimiter::hit('login-fail-ip|'.$ip, 60);
        }
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('login.store'), [
                'identity' => 'unique-r24@example.test', 'password' => 'whatever123', 'role' => 'parent',
            ])->assertStatus(429);
        $identityKey = 'login-fail-identity|'.hash('sha256', 'unique-r24@example.test');
        $this->assertSame(0, RateLimiter::attempts($identityKey));
    }

    public function test_video_ranges_quantized_inward_and_bounded(): void
    {
        $epsilon = [];
        for ($i = 0; $i < 500; $i++) {
            $epsilon[] = [$i * 0.001, $i * 0.001 + 0.0005];
        }
        $this->assertSame([], VideoProgressService::mergeRanges($epsilon, 60));
        $this->assertSame([[0.0, 54.2]], VideoProgressService::mergeRanges([[0, 54.24]], 60));
        $this->assertSame([[0.3, 9.7]], VideoProgressService::mergeRanges([[0.21, 9.79]], 60));
    }

    public function test_pathway_locked_fields_validation_redirect_not_422(): void
    {
        $lesson = $this->lesson('published');
        $pathway = $lesson->level->pathVersion->pathway;
        $this->actingAs($this->admin())
            ->from(route('admin.pathways.edit', $pathway))
            ->put(route('admin.pathways.update', $pathway), [
                'age_group' => $pathway->age_group, 'title' => $pathway->title, 'slug' => 'changed-slug',
            ])->assertRedirect(route('admin.pathways.edit', $pathway))
            ->assertSessionHasErrors('slug');
    }

    public function test_duration_without_video_rejected_and_challenge_dropdown_marks_occupied(): void
    {
        $lesson = $this->lesson();
        $admin = $this->admin();
        $this->actingAs($admin)->from(route('admin.lessons.create'))
            ->post(route('admin.lessons.store'), [
                'level_id' => $lesson->level_id, 'title' => 'جديد', 'body' => 'محتوى',
                'code_language' => 'none', 'reward_xp' => 10, 'position' => 2,
                'duration_seconds' => 300,
            ])->assertSessionHasErrors('duration_seconds');

        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'س؟',
            'config' => ['options' => [['id' => 'o1', 'text' => '1']]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        $this->actingAs($admin)->get(route('admin.challenges.create'))
            ->assertOk()->assertSee('(له تحدٍّ أصلًا)')->assertSee('disabled', false);
    }

    public function test_copy_and_empty_states(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($parent)->get(route('password.change'))->assertOk()
            ->assertSee('كلمة المرور القديمة لا تعمل بعد التغيير')
            ->assertDontSee('ولا تظهر لأحد ولا تظهر لأحد');

        $this->actingAs($this->admin())->get(route('admin.pathways.index'))->assertOk()
            ->assertSee('لا توجد مسارات بعد');

        $games = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringNotContainsString('أولاً', $games);
        $badge = file_get_contents(app_path('Models/Badge.php'));
        $this->assertStringContainsString('اختبار نهاية المستوى الأخير', $badge);
        $users = file_get_contents(resource_path('views/admin/users/index.blade.php'));
        $this->assertStringContainsString('formaction', $users);
        $quizEdit = file_get_contents(resource_path('views/admin/quizzes/edit.blade.php'));
        $this->assertStringContainsString('اختر الإجابة الصحيحة', $quizEdit);
    }
}
