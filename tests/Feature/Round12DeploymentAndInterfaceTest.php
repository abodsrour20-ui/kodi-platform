<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Models\Child;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * إصلاحات الجولة 12: إبطال جلسات الأطفال عند تعطيل الولي،
 * سباق استبدال الأفاتار، مخطط APP_URL/Reverb بأحرف كبيرة،
 * بوابة قاعدة الاختبار، placeholder وslate على خلفية الجسم،
 * وفجوات الشبكات المحسوبة مقابل gap-* المقصودة.
 */
class Round12DeploymentAndInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivating_parent_revokes_child_sessions_and_remember_token(): void
    {
        $admin = User::factory()->admin()->create();
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null, 'is_active' => true]);
        $childUser->forceFill(['remember_token' => 'old-child-token'])->save();
        Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
        ]);
        DB::table('sessions')->insert([
            'id' => 'round12-child-session',
            'user_id' => $childUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $parent), ['is_active' => 0])
            ->assertRedirect(route('admin.users.show', $parent));

        $this->assertDatabaseMissing('sessions', ['id' => 'round12-child-session']);
        $this->assertNotSame('old-child-token', $childUser->fresh()->remember_token);

        // إعادة التفعيل لا تُحيي الجلسة أو التوكن القديمين.
        $this->actingAs($admin)
            ->patch(route('admin.users.update', $parent), ['is_active' => 1])
            ->assertRedirect(route('admin.users.show', $parent));
        $this->assertDatabaseMissing('sessions', ['id' => 'round12-child-session']);
        $this->assertNotSame('old-child-token', $childUser->fresh()->remember_token);
    }

    public function test_avatar_update_deletes_actual_previous_file_after_concurrent_change(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null]);
        $oldAvatar = 'uploads/avatars/11111111-1111-1111-1111-111111111111.png';
        $concurrentAvatar = 'uploads/avatars/22222222-2222-2222-2222-222222222222.png';
        Storage::disk('local')->put($oldAvatar, 'old');
        Storage::disk('local')->put($concurrentAvatar, 'concurrent');
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => $oldAvatar,
        ]);

        // محاكاة سباق: بعد ربط المسار وقبل قفل الصف، تحديث أول
        // متزامن ثبّت صورة أخرى؛ الثاني يجب أن يحذف تلك تحديدًا.
        $mutated = false;
        Child::retrieved(function (Child $retrieved) use ($child, $oldAvatar, $concurrentAvatar, &$mutated): void {
            if (! $mutated && $retrieved->id === $child->id && $retrieved->avatar === $oldAvatar) {
                $mutated = true;
                DB::table('children')->where('id', $child->id)->update(['avatar' => $concurrentAvatar]);
            }
        });

        $this->actingAs($parent)->patch(route('parent.children.update', $child), [
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
            'avatar_file' => UploadedFile::fake()->image('new.png', 20, 20),
        ])->assertRedirect(route('parent.children.show', $child));

        $this->assertTrue($mutated);
        Storage::disk('local')->assertMissing($concurrentAvatar);
        $newAvatar = $child->fresh()->avatar;
        $this->assertNotSame($concurrentAvatar, $newAvatar);
        Storage::disk('local')->assertExists($newAvatar);
    }

    public function test_uppercase_https_scheme_is_recognized_everywhere(): void
    {
        $original = [];
        foreach (['APP_URL', 'SESSION_SECURE_COOKIE', 'REVERB_SCHEME'] as $key) {
            $original[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
        }

        try {
            foreach ([
                'APP_URL' => 'HTTPS://kodi.example.edu',
                'REVERB_SCHEME' => 'HTTPS',
            ] as $key => $value) {
                putenv($key.'='.$value);
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
            putenv('SESSION_SECURE_COOKIE');
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);

            $session = require config_path('session.php');
            $broadcasting = require config_path('broadcasting.php');
            $reverb = require config_path('reverb.php');

            $this->assertTrue($session['secure']);
            $this->assertSame('https', $broadcasting['connections']['reverb']['options']['scheme']);
            $this->assertTrue($broadcasting['connections']['reverb']['options']['useTLS']);
            $this->assertSame('https', $reverb['apps']['apps'][0]['options']['scheme']);
            $this->assertTrue($reverb['apps']['apps'][0]['options']['useTLS']);
        } finally {
            foreach ($original as $key => [$env, $server, $putenv]) {
                if ($env === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $env;
                }
                if ($server === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $server;
                }
                if ($putenv === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$putenv);
                }
            }
        }

        config(['app.url' => 'HTTPS://kodi.example.edu']);
        $response = SecurityHeadersMiddleware::apply(
            new Response('ok'),
            Request::create('http://kodi.example.edu/'),
        );
        $this->assertStringContainsString(
            'max-age=31536000',
            (string) $response->headers->get('Strict-Transport-Security'),
        );
    }

    public function test_testing_database_does_not_inherit_development_database(): void
    {
        $original = [$_ENV['DB_DATABASE'] ?? null, $_SERVER['DB_DATABASE'] ?? null, getenv('DB_DATABASE')];
        $originalTest = [$_ENV['DB_TEST_DATABASE'] ?? null, $_SERVER['DB_TEST_DATABASE'] ?? null, getenv('DB_TEST_DATABASE')];

        try {
            putenv('DB_DATABASE=kodi');
            $_ENV['DB_DATABASE'] = 'kodi';
            $_SERVER['DB_DATABASE'] = 'kodi';
            putenv('DB_TEST_DATABASE');
            unset($_ENV['DB_TEST_DATABASE'], $_SERVER['DB_TEST_DATABASE']);

            $database = require config_path('database.php');
            $this->assertSame('kodi_testing', $database['connections']['mysql_testing']['database']);
        } finally {
            foreach (['DB_DATABASE' => $original, 'DB_TEST_DATABASE' => $originalTest] as $key => [$env, $server, $putenv]) {
                if ($env === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $env;
                }
                if ($server === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $server;
                }
                if ($putenv === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$putenv);
                }
            }
        }

        $gate = file_get_contents(base_path('verify_mysql_test_gate.php'));
        $this->assertStringContainsString("'DB_TEST_DATABASE' => 'kodi_testing'", $gate);
        $this->assertStringContainsString("'DB_CONNECTION' => 'mysql_testing'", $gate);
    }

    public function test_placeholder_body_text_and_grid_gap_rules_meet_design(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString("::placeholder {\n    color: #475569;\n    opacity: 1;\n}", $css);
        $this->assertGreaterThanOrEqual(4.5, $this->contrast('475569', 'ffffff'));
        $this->assertGreaterThanOrEqual(4.5, $this->contrast('475569', 'eafbf6'));
        $this->assertStringContainsString("@layer components {\n    .grid { display: grid; gap: 1.25rem; }\n}", $css);
        $this->assertStringNotContainsString("\n.grid { display: grid; gap: 1.25rem; }", $css);

        foreach ([
            'admin/dashboard.blade.php' => 'text-slate-600">كودي / لوحة التحكم',
            'admin/reports/index.blade.php' => 'text-slate-600">تقارير مجمّعة',
            'dashboards/parent.blade.php' => 'text-slate-600">لا توجد حسابات أطفال',
        ] as $view => $expected) {
            $this->assertStringContainsString(
                $expected,
                file_get_contents(resource_path('views/'.$view)),
                $view,
            );
        }
    }

    private function contrast(string $foreground, string $background): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(
                static fn (string $channel): float => hexdec($channel) / 255,
                str_split($hex, 2),
            );
            $linear = array_map(
                static fn (float $channel): float => $channel <= 0.03928
                    ? $channel / 12.92
                    : (($channel + 0.055) / 1.055) ** 2.4,
                $channels,
            );

            return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        };

        $first = $luminance($foreground);
        $second = $luminance($background);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }
}
