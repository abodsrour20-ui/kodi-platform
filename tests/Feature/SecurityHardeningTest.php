<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use ZipArchive;

/**
 * تصليب أمني: تسميم Host، أفاتار خاص بلا EXIF وبحد أبعاد،
 * أوراكل تعداد البريد، تجاوز /placement، حدود الاستيراد وخنقه،
 * إبطال جلسات الطفل، سقف الأطفال وخنق عمليات ولي الأمر، قفل
 * دخول يحتسب الفاشل فقط، حد bcrypt 72 بايت، ترويسات على
 * 404 و/up مع HSTS وno-store، وfavicon صالحة.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_evil_host_is_rejected_and_local_host_works(): void
    {
        $this->get('http://evil.example.com/login')->assertStatus(400);
        $this->get('http://127.0.0.1:8000/login')->assertOk();
        $this->get('http://localhost/login')->assertOk();

        // مضيف APP_URL ونطاقه الفرعي مسموحان، وغيرهما مرفوض.
        config(['app.url' => 'https://kodi.example.edu']);
        $this->get('https://kodi.example.edu/login')->assertOk();
        $this->get('https://www.kodi.example.edu/login')->assertOk();
        $this->get('https://kodi.example.edu.evil.com/login')->assertStatus(400);
        config(['app.url' => 'http://localhost']);
    }

    public function test_reset_links_use_configured_app_url_not_request_host(): void
    {
        config(['app.url' => 'https://kodi.example.edu']);
        try {
            (new AppServiceProvider($this->app))->boot();
            $this->assertStringStartsWith(
                'https://kodi.example.edu/reset-password/',
                url('/reset-password/token123'),
            );
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
            config(['app.url' => 'http://localhost']);
        }
    }

    public function test_avatar_dimensions_capped_and_exif_stripped_on_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);

        // أبعاد فوق الحد تُرفض ولو كان حجم الملف صغيرًا.
        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'كبير', 'age_group' => '10-12',
            'avatar_file' => UploadedFile::fake()->image('huge.png', 2001, 10),
        ])->assertSessionHasErrors('avatar_file');
        $this->assertSame(0, Child::count());

        // JPEG يحمل مقطع EXIF/GPS: بعد الرفع يختفي المقطع والملف
        // على القرص الخاص فقط، ويُخدم عبر المسار المحمي.
        $img = imagecreatetruecolor(40, 40);
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = (string) ob_get_clean();
        imagedestroy($img);
        $exifPayload = "Exif\0\0GPS-MARKER-SECRET";
        $segment = "\xFF\xE1".pack('n', strlen($exifPayload) + 2).$exifPayload;
        $withExif = substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
        $tmp = tempnam(sys_get_temp_dir(), 'avatar-exif').'.jpg';
        file_put_contents($tmp, $withExif);

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'بطل', 'age_group' => '10-12',
            'avatar_file' => new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true),
        ])->assertRedirect();

        $child = Child::firstOrFail();
        Storage::disk('local')->assertExists($child->avatar);
        Storage::disk('public')->assertMissing($child->avatar);
        $stored = Storage::disk('local')->get($child->avatar);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('GPS-MARKER-SECRET', $stored);
        $this->actingAs($parent)->get(route('children.avatar', $child))->assertOk();
        @unlink($tmp);
    }

    public function test_legacy_public_avatar_still_served_via_protected_route(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'قديم', 'age_group' => '7-9',
            'avatar' => 'uploads/avatars/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.png',
        ]);
        $img = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($img);
        Storage::disk('public')->put($child->avatar, (string) ob_get_clean());
        imagedestroy($img);

        $this->actingAs($parent)->get(route('children.avatar', $child))->assertOk();
        $this->assertStringContainsString('/children/'.$child->id.'/avatar', $child->avatarUrl());
    }

    public function test_password_reset_response_is_generic_even_when_throttled(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $first = $this->post(route('password.email'), ['email' => $parent->email]);
        $first->assertSessionHas('status')->assertSessionHasNoErrors();

        // الطلب الثاني داخل نافذة throttle: نفس الرسالة العامة،
        // لا خطأ خاص يكشف أن البريد مسجل.
        $second = $this->post(route('password.email'), ['email' => $parent->email]);
        $second->assertSessionHas('status', session('status'))->assertSessionHasNoErrors();

        $unknown = $this->post(route('password.email'), ['email' => 'nobody@kids.test']);
        $unknown->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertSame(
            $first->getSession()->get('status'),
            $unknown->getSession()->get('status'),
        );
    }

    public function test_placement_respects_active_and_password_change_checks(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        // طفل معطَّل: لا تجاوز ولا Enrollment.
        $disabledUser = User::factory()->child()->create([
            'email' => null, 'is_active' => false, 'must_change_password' => false,
        ]);
        Child::create([
            'child_user_id' => $disabledUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'معطل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $this->actingAs($disabledUser)->get('/placement')
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(0, Enrollment::count());

        // طفل يجب أن يغيّر كلمته المؤقتة أولًا.
        $tempUser = User::factory()->child()->create([
            'email' => null, 'is_active' => true, 'must_change_password' => true,
        ]);
        Child::create([
            'child_user_id' => $tempUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'مؤقت', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $this->actingAs($tempUser)->get('/placement')
            ->assertRedirect(route('password.change'));
        $this->assertSame(0, Enrollment::count());

        // ولي أمر معطَّل وطفله مفعَّل.
        $inactiveParent = User::factory()->parent()->create(['is_active' => false]);
        $childUser = User::factory()->child()->create([
            'email' => null, 'is_active' => true, 'must_change_password' => false,
        ]);
        Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $inactiveParent->id,
            'display_name' => 'يتيم التفعيل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $this->actingAs($childUser)->get('/placement')
            ->assertRedirect(route('login'));
        $this->assertSame(0, Enrollment::count());
    }

    public function test_import_rejects_too_many_columns_and_huge_cells(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $wide = implode(',', array_fill(0, 51, 'x'))."\n".implode(',', array_fill(0, 51, 'y'))."\n";
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('wide.csv', $wide),
        ])->assertSessionHasErrors('file');

        $hugeCell = "name,email,password\n".str_repeat('a', 1001).",a@kids.test,password123\n";
        RateLimiter::clear(md5('users-importusers-import|'.$admin->id));
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('huge.csv', $hugeCell),
        ])->assertSessionHasErrors('file');

        // XLSX بصف فيه 51 خلية.
        $cells = '';
        for ($i = 0; $i < 51; $i++) {
            $col = '';
            $n = $i;
            do {
                $col = chr(65 + $n % 26).$col;
                $n = intdiv($n, 26) - 1;
            } while ($n >= 0);
            $cells .= '<c r="'.$col.'1" t="inlineStr"><is><t>x</t></is></c>';
        }
        $sheet = '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData><row r="1">'.$cells.'</row></sheetData></worksheet>';
        $tmp = tempnam(sys_get_temp_dir(), 'import-wide').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        RateLimiter::clear(md5('users-importusers-import|'.$admin->id));
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => new UploadedFile($tmp, 'wide.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertSessionHasErrors('file');
        @unlink($tmp);
    }

    public function test_import_is_throttled(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        for ($i = 0; $i < 2; $i++) {
            $this->actingAs($admin)->post(route('admin.users.import'), [
                'file' => UploadedFile::fake()->createWithContent('x.csv', "name,email,password\n"),
            ])->assertRedirect();
        }
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('x.csv', "name,email,password\n"),
        ])->assertStatus(429);
    }

    public function test_child_password_change_invalidates_other_sessions(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'email' => null, 'is_active' => true, 'must_change_password' => true,
            'password' => Hash::make('TempPass123'),
        ]);
        Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        foreach (['other-session-1', 'other-session-2'] as $id) {
            DB::table('sessions')->insert([
                'id' => $id, 'user_id' => $childUser->id,
                'ip_address' => '127.0.0.1', 'user_agent' => 'test',
                'payload' => 'x', 'last_activity' => time(),
            ]);
        }

        $this->actingAs($childUser)->put(route('password.change.update'), [
            'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!',
        ])->assertRedirect(route('learn.dashboard'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $childUser->id)->count());
    }

    public function test_children_cap_and_parent_ops_throttle(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        Child::factory()->count(20)->create(['parent_user_id' => $parent->id]);

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'زائد', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ])->assertSessionHasErrors('display_name');
        $this->assertSame(20, $parent->children()->count());

        $child = $parent->children()->firstOrFail();
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($parent)->patch(route('parent.children.status', $child), [
                'is_active' => $i % 2 === 0 ? 0 : 1,
            ])->assertRedirect();
        }
        $this->actingAs($parent)->patch(route('parent.children.status', $child), [
            'is_active' => 1,
        ])->assertStatus(429);
    }

    public function test_login_lockout_counts_failures_only(): void
    {
        $parent = User::factory()->parent()->create([
            'is_active' => true, 'password' => Hash::make('CorrectPass123'),
        ]);

        // دخولات صحيحة متكررة لا تقفل صاحبها.
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
            ])->assertRedirect(route('parent.dashboard'));
            $this->post(route('logout'));
        }

        // خمس فاشلة تقفل حتى الصحيحة مؤقتًا.
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $parent->email, 'password' => 'WrongPass123',
            ])->assertSessionHasErrors('identity');
        }
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
        ])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_passwords_over_72_bytes_are_rejected(): void
    {
        $long = str_repeat('a', 73);
        $this->post(route('parent.register.store'), [
            'name' => 'ولي', 'email' => 'long@kids.test',
            'password' => $long, 'password_confirmation' => $long,
        ])->assertSessionHasErrors('password');

        // 40 حرفًا عربيًا = 80 بايت: الحد بالبايت لا بالحرف.
        $arabic = str_repeat('ب', 40);
        $this->post(route('parent.register.store'), [
            'name' => 'ولي', 'email' => 'arabic@kids.test',
            'password' => $arabic, 'password_confirmation' => $arabic,
        ])->assertSessionHasErrors('password');

        $exact = str_repeat('a', 71).'1'; // 72 بايت بحرف ورقم
        $this->post(route('parent.register.store'), [
            'name' => 'ولي', 'email' => 'exact@kids.test',
            'password' => $exact, 'password_confirmation' => $exact,
        ])->assertRedirect(route('parent.dashboard'));
    }

    public function test_security_headers_on_health_404_hsts_and_no_store(): void
    {
        $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/no-such-page-xyz')
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $login = $this->get('/login')->assertOk();
        $this->assertStringContainsString('no-store', (string) $login->headers->get('Cache-Control'));

        $https = $this->call('GET', 'https://localhost/login');
        $https->assertOk();
        $this->assertStringContainsString(
            'max-age=31536000',
            (string) $https->headers->get('Strict-Transport-Security'),
        );

        $parent = User::factory()->parent()->create(['is_active' => true]);
        $dashboard = $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk();
        $this->assertStringContainsString('no-store', (string) $dashboard->headers->get('Cache-Control'));
    }

    public function test_favicon_is_a_valid_icon(): void
    {
        $path = public_path('favicon.ico');
        $this->assertFileExists($path);
        $this->assertGreaterThan(0, filesize($path));
        $this->assertSame("\x00\x00\x01\x00", file_get_contents($path, false, null, 0, 4));
    }
}
