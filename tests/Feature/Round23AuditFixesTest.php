<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Notifications\LoginNotification;
use App\Support\KodiText;
use App\Support\SafeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 23. */
class Round23AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
    }

    private function curriculum(string $status = 'draft', string $ageGroup = '7-9'): array
    {
        $pathway = Pathway::create(['age_group' => $ageGroup, 'title' => 'مسار', 'slug' => 'r23-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => $status]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس تجريبي', 'body' => 'محتوى',
            'code_language' => 'none', 'reward_xp' => 10, 'position' => 1,
        ]);

        return [$pathway, $version, $level, $lesson];
    }

    public function test_challenge_create_preserves_json_on_validation_error(): void
    {
        [, , , $lesson] = $this->curriculum();
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'س؟',
            'config' => ['options' => [['id' => 'o1', 'text' => '1']]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        $admin = $this->admin();
        $config = '{"code":"print(9)","language":"python","options":[{"id":"o1","text":"9"}]}';
        $this->actingAs($admin)->from(route('admin.challenges.create'))
            ->post(route('admin.challenges.store'), [
                'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'جديد؟',
                'config' => $config, 'grading_key' => '{"option_id":"o1"}',
            ])->assertSessionHasErrors('lesson_id');
        $this->actingAs($admin)->get(route('admin.challenges.create'))
            ->assertOk()->assertSee('print(9)', false);
    }

    public function test_lessons_index_archive_only_for_draft_and_show_links_edit_challenge(): void
    {
        [, , , $published] = $this->curriculum('published');
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.lessons.index'))
            ->assertOk()->assertSee('لا أرشفة لإصدار منشور/مؤرشف')
            ->assertDontSee('aria-label="أرشفة درس', false);

        [, , , $draft] = $this->curriculum('draft', '10-12');
        $challenge = Challenge::create([
            'lesson_id' => $draft->id, 'kind' => 'predict', 'prompt' => 'س؟',
            'config' => ['options' => [['id' => 'o1', 'text' => '1']]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        $this->actingAs($admin)->get(route('admin.lessons.show', $draft))
            ->assertOk()->assertSee('تعديل التحدي')
            ->assertSee(route('admin.challenges.edit', $challenge), false)
            ->assertDontSee('إضافة تحدٍّ');
    }

    public function test_voluntary_password_change_copy_and_missing_placement_message(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($parent)->get(route('password.change'))->assertOk()
            ->assertSee('غيّر كلمة مرورك متى شئت')
            ->assertDontSee('يجب تغيير كلمة المرور المؤقتة');

        [, $version, $level] = $this->curriculum('published');
        $childUser = User::factory()->child()->create(['email' => null, 'must_change_password' => false]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png',
        ]);
        Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => null, 'xp_total' => 0,
        ]);
        $this->actingAs($childUser)->get(route('learn.dashboard'))->assertOk()
            ->assertSee('اختبار تحديد المستوى غير متاح بعد');
    }

    public function test_log_text_strips_bidi_and_greeting_escapes_autolink(): void
    {
        $this->assertSame('evil@example.com', SafeLog::text("evil\u{202E}@example.com"));
        $user = User::factory()->parent()->create(['name' => '<https://attacker.example>']);
        $mail = (new LoginNotification('الآن', '127.0.0.1'))->toMail($user);
        $this->assertStringContainsString('\\<https://attacker.example\\>', $mail->greeting);
    }

    public function test_labels_docs_and_responsive_strip(): void
    {
        $this->assertSame('مسار تعليمي', KodiText::label('pathways', 1));
        $this->assertSame('مساران تعليميان', KodiText::label('pathways', 2));
        $this->assertSame('مسارات تعليمية', KodiText::label('pathways', 3));
        $this->assertSame('درسًا', KodiText::label('lessons', 27));
        $this->assertSame('أسئلة اختبار نهاية المستوى', KodiText::label('questions_test', 5));

        $logging = file_get_contents(base_path('LOGGING.md'));
        $this->assertStringNotContainsString('مع رسالة الخطأ', $logging);
        $this->assertStringNotContainsString('عند أي فشل دخول', $logging);
        $dashboard = file_get_contents(resource_path('views/admin/dashboard.blade.php'));
        $this->assertStringContainsString('grid-cols-4', $dashboard);
        $welcome = file_get_contents(resource_path('views/welcome.blade.php'));
        $this->assertStringContainsString('30 نقطة لاجتياز اختبار نهاية المستوى', $welcome);
        $this->assertStringNotContainsString('اسم دخول', $welcome);
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.kody-input:focus-visible', $css);
    }
}
