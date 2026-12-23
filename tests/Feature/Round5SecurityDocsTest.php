<?php

namespace Tests\Feature;

use App\Http\Middleware\ValidateHostMiddleware;
use App\Models\Child;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** إصلاحات الجولة 5: حدود كلمة المرور والجلسة والمضيف والنصوص والوثائق. */
class Round5SecurityDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_password_over_72_bytes_is_generic_rejection_before_lookup(): void
    {
        $exact = str_repeat('a', 72);
        User::factory()->parent()->create([
            'email' => 'exists@test.local',
            'password' => Hash::make($exact),
        ]);

        // ما بعد البايت 72 كان يُقتطع فيُقبل؛ الآن رفض عام واحد
        // للحساب الموجود وغير الموجود قبل أي بحث عن الحساب.
        foreach (['exists@test.local', 'missing@test.local'] as $identity) {
            $this->from(route('login'))->post(route('login.store'), [
                'identity' => $identity,
                'password' => $exact.'b',
                'role' => 'parent',
            ])->assertRedirect(route('login'))
                ->assertSessionHasErrors(['identity' => 'بيانات الدخول غير صحيحة.']);
            $this->assertGuest();
        }

        // 72 بايت بالضبط تبقى صالحة كما كانت.
        $this->post(route('login.store'), [
            'identity' => 'exists@test.local',
            'password' => $exact,
            'role' => 'parent',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_current_password_over_72_bytes_is_rejected(): void
    {
        $exact = str_repeat('c', 72);
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create([
            'email' => null,
            'password' => Hash::make($exact),
            'must_change_password' => false,
        ]);
        Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => Child::DEFAULT_AVATAR,
        ]);

        $this->actingAs($childUser)->put('/password/change', [
            'current_password' => $exact.'d',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check($exact, $childUser->fresh()->password));

        $this->actingAs($childUser)->put('/password/change', [
            'current_password' => $exact,
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NewPass123!', $childUser->fresh()->password));
    }

    public function test_placement_invalidates_stale_password_session(): void
    {
        $parent = User::factory()->parent()->create();

        $this->actingAs($parent)
            ->withSession(['password_hash_web_'.$parent->id => 'stale-hash-from-old-password'])
            ->get(route('placement.start'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        // الزائر يبقى يذهب للدخول كما كان (الوسيط لا يمنعه بنفسه).
        $this->get(route('placement.start'))->assertRedirect(route('login'));
    }

    public function test_invalid_utf8_file_field_key_and_filename_is_json_validation_error(): void
    {
        $admin = User::factory()->admin()->create();
        $makeFile = function (): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'kodi-r5-');
            file_put_contents($path, "name,email,password\n");

            return new UploadedFile($path, "\xFF.csv", 'text/csv', null, true);
        };

        // مفتاح حقل ملف تالف + اسم ملف تالف: خطأ على input لا 500.
        $this->actingAs($admin)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('admin.users.import'), ["\xFF" => $makeFile()])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['input']]);

        // ومتداخلًا: الخطأ على الحقل الأب.
        $this->actingAs($admin)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('admin.users.import'), ['files' => ["\xFF" => $makeFile()]])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['files']]);
    }

    public function test_production_host_with_single_trailing_dot_is_accepted(): void
    {
        $patterns = ValidateHostMiddleware::trustedPatterns('kodi.example.edu', false);
        $matches = fn (string $host) => collect($patterns)
            ->contains(fn ($pattern) => preg_match('/'.$pattern.'/i', $host) === 1);
        $this->assertTrue($matches('kodi.example.edu.'));
        $this->assertTrue($matches('www.kodi.example.edu.'));
        $this->assertFalse($matches('kodi.example.edu..'));
        $this->assertFalse($matches('evil.example.edu.'));
        // مضيف محلي بنقطة أخيرة يبقى مرفوضًا في الإنتاج.
        $this->assertSame([], ValidateHostMiddleware::trustedPatterns('kodi.test.', false));
        $this->assertSame([], ValidateHostMiddleware::trustedPatterns('localhost.', false));

        config(['app.env' => 'production', 'app.url' => 'https://kodi.example.edu']);
        try {
            $this->get('https://kodi.example.edu./login')->assertOk();
            $this->get('https://evil.example.edu./login')->assertStatus(400);
        } finally {
            config(['app.env' => 'testing', 'app.url' => 'http://localhost']);
        }
    }

    public function test_control_and_bidi_characters_rejected_in_names_and_titles(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (["مسار \u{202E}منتحل", "مسار\x1B[31mأحمر", "مسار\u{2066}مخفي"] as $title) {
            $this->actingAs($admin)
                ->from(route('admin.pathways.create'))
                ->post(route('admin.pathways.store'), [
                    'age_group' => '7-9', 'title' => $title, 'slug' => 'masar-7-9',
                ])->assertSessionHasErrors('title');
        }
        $this->assertSame(0, Pathway::count());

        // اسم عرض الطفل كذلك.
        $parent = User::factory()->parent()->create();
        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => "طفل\u{202E}منتحل",
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
        ])->assertSessionHasErrors('display_name');
        $this->assertSame(0, Child::count());

        // عربية ومسافات عادية تمر كما كانت.
        $this->actingAs($admin)->post(route('admin.pathways.store'), [
            'age_group' => '7-9', 'title' => 'مسار البرمجة للأطفال', 'slug' => 'masar-7-9',
        ])->assertRedirect();
        $this->assertSame('مسار البرمجة للأطفال', Pathway::firstOrFail()->title);
    }

    public function test_imported_name_with_bidi_character_is_skipped(): void
    {
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent(
            'u.csv',
            "name,email,password\nأحمد\u{202E}منتحل,bidi@test.local,password123\n",
        );

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file])
            ->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => 'bidi@test.local']);
    }

    public function test_docs_license_and_lesson_image_reserve_space(): void
    {
        $logging = file_get_contents(base_path('LOGGING.md'));
        $this->assertStringContainsString('storage/logs/laravel-YYYY-MM-DD.log', $logging);
        $this->assertStringNotContainsString('storage/logs/laravel.log', $logging);

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('storage/logs/laravel-YYYY-MM-DD.log', $envExample);
        $this->assertStringNotContainsString('storage/logs/laravel.log', $envExample);

        $readme = file_get_contents(base_path('README.md'));
        $this->assertStringContainsString('Node.js ^20.19 || >=22.12', $readme);

        $license = file_get_contents(base_path('LICENSE'));
        $this->assertStringContainsString('MIT License', $license);
        $this->assertStringContainsString('Abdullah Srour', $license);

        $lesson = file_get_contents(resource_path('views/lessons/show.blade.php'));
        $this->assertStringContainsString('width="1600" height="900"', $lesson);
        $this->assertStringContainsString('aspect-ratio: 16 / 9', $lesson);
    }
}
