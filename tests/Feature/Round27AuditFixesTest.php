<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Services\ChallengeConfigurationValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/** إصلاحات الجولة 27. */
class Round27AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_intended_destination_must_fit_role_and_get(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'is_active' => true, 'must_change_password' => false]);

        // وجهة مدير محفوظة لولي أمر: لوحته لا 403.
        $this->withSession(['url.intended' => route('admin.dashboard')])
            ->post(route('login.store'), ['role' => 'parent', 'identity' => $parent->email, 'password' => 'password'])
            ->assertRedirect(route('parent.dashboard'));
        $this->post(route('logout'));

        // وجهة POST فقط: لوحته لا 405.
        $this->withSession(['url.intended' => route('logout')])
            ->post(route('login.store'), ['role' => 'parent', 'identity' => $parent->email, 'password' => 'password'])
            ->assertRedirect(route('parent.dashboard'));
    }

    public function test_challenge_duplicate_visible_text_and_maze_start_goal_rejected(): void
    {
        $validator = new ChallengeConfigurationValidator;
        $predict = new Challenge([
            'kind' => 'predict', 'prompt' => '؟',
            'config' => ['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'a', 'text' => '1'], ['id' => 'b', 'text' => ' 1 '],
            ]],
            'grading_key' => ['option_id' => 'a'],
        ]);
        $this->assertNotEmpty($validator->errors($predict));

        $maze = new Challenge([
            'kind' => 'maze', 'prompt' => '؟',
            'config' => ['grid' => [[0, 0]], 'start' => [0, 0], 'goal' => [0, 0], 'commands' => ['right', 'left']],
            'grading_key' => ['max_steps' => 2],
        ]);
        $this->assertNotEmpty($validator->errors($maze));
    }

    public function test_weekly_challenges_count_first_correct_only(): void
    {
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r27-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create(['level_id' => $level->id, 'title' => 'درس', 'body' => 'نص', 'code_language' => 'none', 'reward_xp' => 10, 'position' => 1]);
        $challenge = Challenge::create(['lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => '؟',
            'config' => ['code' => 'x', 'language' => 'python', 'options' => [['id' => 'a', 'text' => '1']]],
            'grading_key' => ['option_id' => 'a']]);
        $childUser = User::factory()->create(['role' => 'child', 'is_active' => true]);
        $parent = User::factory()->create(['role' => 'parent', 'is_active' => true]);
        $child = Child::create(['child_user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => Child::DEFAULT_AVATAR]);
        $enrollment = Enrollment::create(['child_id' => $child->id, 'pathway_id' => $pathway->id, 'path_version_id' => $version->id]);
        foreach (range(1, 5) as $i) {
            ChallengeAttempt::create(['enrollment_id' => $enrollment->id, 'challenge_id' => $challenge->id,
                'response' => ['option_id' => 'a'], 'is_correct' => true, 'stars' => 3, 'request_key' => 'r27-'.$i]);
        }
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertSame(1, collect($response->viewData('weeklyActivity'))->sum('challenges'));
    }

    public function test_request_logger_logs_exception_responses(): void
    {
        Log::spy();
        $this->get('/no-such-page-r27')->assertNotFound();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        Log::shouldHaveReceived('info')->with('HTTP request', Mockery::on(
            fn (array $c) => $c['status'] === 404 && str_contains($c['url'], 'no-such-page-r27')
        ));
        Log::shouldHaveReceived('info')->with('HTTP request', Mockery::on(
            fn (array $c) => $c['status'] === 302 && str_contains($c['url'], '/admin')
        ));
    }

    public function test_quiz_show_placement_pass_percent_and_login_radios_and_guards(): void
    {
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r27q-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published']);
        $quiz = \App\Models\Assessment::create(['path_version_id' => $version->id, 'kind' => 'placement', 'pass_percent' => null]);
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($admin)->get(route('admin.quizzes.show', $quiz))->assertOk()
            ->assertSee('لا توجد نسبة نجاح')
            ->assertDontSee('غير محددة%');

        $this->post(route('logout'));
        $this->get(route('login'))->assertOk()
            ->assertSee('type="radio" name="role" value="child"', false)
            ->assertSee('noindex, nofollow', false);
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertSame('كلمة المرور الحالية', trans('validation.attributes.current_password'));
        $this->assertStringContainsString('MAIL_FROM_NAME="كودي"', file_get_contents(base_path('.env.example')));
        // فيديو موضع بعنوان مختلف لا يُلصق بدرس آخر.
        $this->assertNull(Lesson::youtubeEntryFor('masar-7-9', 1, 1, 'عنوان مختلف تمامًا'));
        $this->assertNotNull(Lesson::youtubeEntryFor('masar-7-9', 1, 1, 'رتّب الخطوات'));
    }
}
