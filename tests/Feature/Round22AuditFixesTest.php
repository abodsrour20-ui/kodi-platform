<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Notifications\LoginNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** إصلاحات الجولة 22. */
class Round22AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_dashboard_lazy_enrolls_child(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r22-path']);
        PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published']);

        $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()
            ->assertDontSee('بلا تسجيل في مسار بعد');
        $this->assertDatabaseHas('enrollments', ['child_id' => $child->id]);
    }

    public function test_maze_blank_step_ends_commands(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create(['email' => null, 'must_change_password' => false]);
        $child = Child::create([
            'child_user_id' => $user->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r22-maze']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'none', 'reward_xp' => 10, 'position' => 1,
        ]);
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'maze', 'prompt' => 'متاهة',
            'config' => [
                'grid' => [[0, 0], [0, 0]], 'start' => [0, 0], 'goal' => [0, 1],
                'commands' => ['right', 'down'],
            ],
            'grading_key' => ['max_steps' => 4],
        ]);
        Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        // فارغ أولًا ثم right: «إنهاء هنا» تعني لا أوامر أصلًا،
        // فلا تُحتسب محاولة ولا تُصحَّح كـ[right] ناجحة.
        $this->actingAs($user)->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'commands' => ['', 'right'],
        ])->assertSessionHasErrors('commands');
        $this->assertDatabaseCount('challenge_attempts', 0);

        // right ثم فارغ ثم down: تُنفَّذ right وحدها وتصل الهدف.
        $this->actingAs($user)->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'commands' => ['right', '', 'down'],
        ])->assertSessionHas('challenge_result.is_correct', true);
        $this->assertDatabaseCount('challenge_attempts', 1);
    }

    public function test_csv_delimiter_skips_bom_and_delimiter_only_lines(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $csv = "\xEF\xBB\xBF\n ; ; \nname;email;password\nجديد;r22@test.local;password123\n";
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'r22@test.local', 'role' => 'parent']);
    }

    public function test_import_zero_rows_flashes_error_not_success(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        User::factory()->parent()->create(['email' => 'dup22@test.local']);
        $csv = "name,email,password\nمكرر,dup22@test.local,password123\n";
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
        ])->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_http_image_and_caption_hidden_on_https_site(): void
    {
        config(['app.url' => 'https://kodi.example.edu']);
        $image = new LessonMedia(['kind' => 'image', 'storage_key' => 'http://example.com/i.png']);
        $caption = new LessonMedia(['kind' => 'caption', 'storage_key' => 'http://example.com/c.vtt']);
        $this->assertNull($image->imageSrc());
        $this->assertNull($caption->captionSrc());
        $image->storage_key = 'https://example.com/i.png';
        $this->assertSame('https://example.com/i.png', $image->imageSrc());
    }

    public function test_login_stores_password_fingerprint_immediately(): void
    {
        $parent = User::factory()->parent()->create([
            'is_active' => true, 'must_change_password' => false,
        ]);
        $this->post(route('login.store'), [
            'identity' => $parent->email, 'password' => 'password', 'role' => 'parent',
        ])->assertRedirect(route('parent.dashboard'));
        $fingerprint = session('password_hash_web_'.$parent->id);
        $this->assertNotEmpty($fingerprint);

        // تغيّرت الكلمة من جلسة أخرى قبل أول طلب محمي: تُغلق الجلسة.
        $parent->forceFill(['password' => 'Changed12345'])->save();
        $this->actingAs($parent->fresh())
            ->withSession(['password_hash_web_'.$parent->id => $fingerprint])
            ->get(route('parent.dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_mail_greeting_escapes_markdown_link(): void
    {
        $user = User::factory()->parent()->create(['name' => '[اضغط هنا](https://attacker.example)']);
        $mail = (new LoginNotification('الآن', '127.0.0.1'))->toMail($user);
        $this->assertStringContainsString('\\[اضغط هنا\\]', $mail->greeting);
        $this->assertStringNotContainsString('[اضغط هنا](', $mail->greeting);
    }

    public function test_legacy_public_avatar_migrates_to_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'قديم', 'age_group' => '7-9',
            'avatar' => 'uploads/avatars/bbbbbbbb-cccc-dddd-eeee-ffffffffffff.png',
        ]);
        $img = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($img);
        Storage::disk('public')->put($child->avatar, (string) ob_get_clean());
        imagedestroy($img);

        $this->actingAs($parent)->get(route('children.avatar', $child))->assertOk();
        Storage::disk('local')->assertExists($child->avatar);
        Storage::disk('public')->assertMissing($child->avatar);
    }

    public function test_header_links_mark_current_page(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('aria-current="page"', false);
        $this->get(route('public.booking'))->assertOk()
            ->assertSee('aria-current="page"', false);
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($parent)->get(route('notifications.index'))->assertOk()
            ->assertSee('aria-current="page"', false);
    }

    public function test_pathways_hash_guard_and_docs_and_password_hint(): void
    {
        $blade = file_get_contents(resource_path('views/public/pathways.blade.php'));
        $this->assertStringContainsString("if (!document.querySelector('[data-pw=\"' + slug + '\"]')) return;", $blade);
        $readme = file_get_contents(base_path('README.md'));
        $this->assertStringContainsString('routes/channels.php', $readme);
        $this->assertStringNotContainsString('`routes/web.php` — كل المسارات', $readme);
        foreach (['change-password', 'parent-register', 'reset-password'] as $view) {
            $this->assertStringContainsString(
                'ولا تتجاوز 72 بايتًا',
                file_get_contents(resource_path("views/auth/{$view}.blade.php")),
            );
        }
    }
}
