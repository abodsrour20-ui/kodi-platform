<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use App\Notifications\ChildCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** إصلاحات الجولة 26. */
class Round26AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
    }

    private function curriculum(string $status = 'published', string $ageGroup = '7-9'): Lesson
    {
        $pathway = Pathway::create(['age_group' => $ageGroup, 'title' => 'مسار', 'slug' => 'r26-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => $status]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى جديد كليًا', 'position' => 1]);

        return Lesson::create([
            'level_id' => $level->id, 'title' => 'درس جديد', 'body' => "وصف الدرس الجديد من محتواه.\nتفاصيل إضافية.",
            'code_language' => 'none', 'reward_xp' => 10, 'position' => 1,
        ]);
    }

    public function test_public_pathways_uses_published_level_lesson_and_challenge_truth(): void
    {
        $lesson = $this->curriculum();
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'maze', 'prompt' => 'س؟',
            'config' => ['grid' => [[0]], 'start' => [0, 0], 'goal' => [0, 0], 'commands' => ['up']],
            'grading_key' => ['max_steps' => 1],
        ]);

        $this->get(route('public.pathways'))->assertOk()
            ->assertSee('مستوى جديد كليًا')
            ->assertSee('وصف الدرس الجديد من محتواه.')
            ->assertSee('تحدي: متاهة')
            ->assertSee('age_group=7-9', false);
    }

    public function test_admin_dashboard_counts_only_published_lessons_and_report_fills_months(): void
    {
        $this->curriculum('published');
        $this->curriculum('draft', '10-12');
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('الدروس المنشورة')
            ->assertViewHas('lessonsCount', 1);

        $response = $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
        $this->assertCount(12, $response->viewData('byMonth'));
        $response->assertSee('حسب الفترة (آخر 12 شهرًا)');
    }

    public function test_booking_prefills_age_group_and_role(): void
    {
        $this->get(route('public.booking', ['age_group' => '13-15']))->assertOk()
            ->assertSee('value="13-15" selected', false);

        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($parent)->get(route('public.booking'))->assertOk()
            ->assertSee($parent->email)
            ->assertSee('متابعة إلى إنشاء حساب الطفل');

        $this->actingAs($this->admin())->get(route('public.booking'))->assertOk()
            ->assertSee('الحجز مخصّص لأولياء الأمور')
            ->assertDontSee('نموذج الحجز</h2>'."\n".'                <p class="mt-2', false);
    }

    public function test_oversized_body_without_content_length_is_rejected(): void
    {
        $content = json_encode(['name' => str_repeat('a', 3 * 1024 * 1024 + 10)]);
        $this->call('POST', route('public.booking.store'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'text/html',
        ], $content)->assertStatus(413);

        $routes = file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString("throttle:placement", $routes);
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString('web(prepend:', $bootstrap);
        $this->assertLessThan(
            strpos($bootstrap, 'SanitizeOldInputMiddleware::class'),
            strpos($bootstrap, 'RequestLoggerMiddleware::class'),
        );
    }

    public function test_level_end_passed_notice_and_parent_training_label(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $childUser = User::factory()->child()->create(['is_active' => true, 'must_change_password' => false]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => Child::DEFAULT_AVATAR,
        ]);
        $lesson = $this->curriculum();
        $version = $lesson->level->pathVersion;
        $enrollment = Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $lesson->level_id, 'xp_total' => 0,
        ]);
        LessonProgress::create([
            'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id,
            'completed_at' => now(), 'xp_awarded' => true,
        ]);
        $assessment = Assessment::create([
            'path_version_id' => $version->id, 'level_id' => $lesson->level_id,
            'kind' => 'level_end', 'pass_percent' => 80,
        ]);
        $question = Question::create(['assessment_id' => $assessment->id, 'prompt' => 'س؟', 'position' => 1]);
        Option::create(['question_id' => $question->id, 'label' => 'صح', 'is_correct' => true, 'position' => 1]);
        AssessmentAttempt::create([
            'enrollment_id' => $enrollment->id, 'assessment_id' => $assessment->id,
            'request_key' => (string) Str::uuid(), 'score_percent' => 100, 'passed' => true,
        ]);
        AssessmentAttempt::create([
            'enrollment_id' => $enrollment->id, 'assessment_id' => $assessment->id,
            'request_key' => (string) Str::uuid(), 'score_percent' => 0, 'passed' => false,
        ]);

        $this->actingAs($childUser)->get(route('learn.assessments.show', $assessment))
            ->assertOk()->assertSee('اجتزت هذا الاختبار أصلًا');
        $this->actingAs($parent)->get(route('parent.children.show', $child))
            ->assertOk()->assertSee('محاولة تدريبية بعد الاجتياز')
            ->assertDontSee('يحتاج إلى المحاولة مجددًا');
    }

    public function test_children_cap_and_child_created_notification_copy(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        for ($i = 0; $i < 20; $i++) {
            $childUser = User::factory()->child()->create(['is_active' => true, 'must_change_password' => false]);
            Child::create([
                'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
                'display_name' => 'طفل '.$i, 'age_group' => '7-9', 'avatar' => Child::DEFAULT_AVATAR,
            ]);
        }

        $this->actingAs($parent)->get(route('parent.children.create'))->assertOk()
            ->assertSee('وصلت إلى الحد الأقصى لعدد الأطفال')
            ->assertDontSee('enctype="multipart/form-data"', false);
        $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()
            ->assertSee('بلغت حد الأطفال الأقصى');

        $child = $parent->children()->first();
        $message = (new ChildCreatedNotification($child, false))->toDatabase($parent)['message'];
        $this->assertStringContainsString('لا يوجد مسار منشور لفئته العمرية بعد', $message);
    }

    public function test_mark_all_read_only_marks_seen_snapshot(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $parent->notify(new ChildCreatedNotification(
            Child::create([
                'child_user_id' => User::factory()->child()->create()->id,
                'parent_user_id' => $parent->id, 'display_name' => 'طفل',
                'age_group' => '7-9', 'avatar' => Child::DEFAULT_AVATAR,
            ]),
            false,
        ));
        $this->actingAs($parent)->get(route('notifications.index'))->assertOk();
        $parent->unreadNotifications()->first()->update(['created_at' => now()->subMinute()]);
        // إشعار جديد يصل بعد فتح الصفحة.
        $parent->notify(new ChildCreatedNotification($parent->children()->first(), false));

        $this->actingAs($parent)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(1, $parent->unreadNotifications()->count());
    }

    public function test_round26_ui_guards(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('rel="icon"', false)
            ->assertSee('name="theme-color"', false)
            ->assertSee('| كودي</title>', false)
            ->assertDontSee('10 نقاط XP لكل درس');
        $games = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringContainsString('shuffledChoiceRounds', $games);
        $this->assertStringContainsString('copy.correct = order.indexOf(r.correct)', $games);
        $change = file_get_contents(resource_path('views/auth/change-password.blade.php'));
        $this->assertStringContainsString('إظهار كلمة المرور الحالية', $change);
        $this->assertStringContainsString('إظهار تأكيد كلمة المرور', $change);
    }
}
