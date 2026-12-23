<?php

namespace Tests\Feature;

use App\Http\Middleware\ValidateHostMiddleware;
use App\Models\User;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** إصلاحات الجولة 6: TrustHosts إنتاجي، مفتاح قفل دخول طويل، توكن مصفوفة، صور داخلية. */
class Round6SecurityPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_trusted_hosts_evil_and_malformed_400_trailing_dot_200(): void
    {
        // أنماط TrustHosts لا تُقرأ من env() في bootstrap قبل تحميل
        // .env؛ تُحسب مؤجلًا من الإعدادات عند الطلب.
        $bootstrap = (string) file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringNotContainsString("env('APP_URL'", $bootstrap);
        $this->assertStringNotContainsString("env('APP_ENV'", $bootstrap);
        $this->assertStringContainsString('trustHosts(at: function', $bootstrap);
        $this->assertStringContainsString('subdomains: false', $bootstrap);

        // محاكاة إنتاج: Symfony يفرض الأنماط الموثوقة فعلًا (في
        // الاختبارات TrustHosts معطَّل افتراضيًا فنضبطها يدويًا).
        config(['app.env' => 'production', 'app.url' => 'https://kodi.example.edu']);
        Request::setTrustedHosts(
            ValidateHostMiddleware::trustedPatterns('kodi.example.edu', false),
        );
        try {
            $this->get('https://kodi.example.edu/login')->assertOk();
            // نقطة أخيرة شرعية (FQDN بجذر DNS) لا تنكسر.
            $this->get('https://kodi.example.edu./login')->assertOk();
            $this->get('https://www.kodi.example.edu./login')->assertOk();
            // مضيف شرير: SuspiciousOperationException تتحول 400 لا 500.
            $this->get('https://evil.example.com/login')->assertStatus(400);
            $this->get('http://localhost/login')->assertStatus(400);
            // مضيف مشوَّه الصيغة: 400 أيضًا لا 500. عميل الاختبار
            // يرفض بناء URI بمضيف مشوَّه أصلًا، فنمرره للوسيط
            // مباشرة كما يصل من ترويسة Host الخام في الخادم الحقيقي.
            $malformed = Request::create('https://kodi.example.edu/login');
            $malformed->headers->set('HOST', 'kodi!.example.edu');
            try {
                (new ValidateHostMiddleware)->handle(
                    $malformed,
                    fn () => response('ok'),
                );
                $this->fail('Malformed host was not rejected.');
            } catch (HttpException $e) {
                $this->assertSame(400, $e->getStatusCode());
            }
        } finally {
            Request::setTrustedHosts([]);
            config(['app.env' => 'testing', 'app.url' => 'http://localhost']);
        }
    }

    public function test_long_identity_login_lock_uses_hashed_key_with_database_cache(): void
    {
        // مخزن database هو الافتراضي إنتاجيًا وعمود cache.key
        // ‏varchar(255): هوية 254 حرفًا كانت تفيض بالمفتاح الخام.
        config(['cache.default' => 'database', 'cache.limiter' => 'database']);
        $this->app->forgetInstance('cache');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(CacheRateLimiter::class);
        Cache::clearResolvedInstances();
        RateLimiter::clearResolvedInstances();

        $identity = str_repeat('a', 241).'@example.test';
        $this->assertSame(254, strlen($identity));

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $identity, 'password' => 'WrongPass123',
            ])->assertSessionHasErrors('identity');
        }
        // القفل يعمل فعلًا رغم طول الهوية.
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $identity, 'password' => 'WrongPass123',
        ])->assertStatus(429);

        // هوية تختلف في الذيل فقط لا تتصادم معها بعد اقتطاع قديم.
        $otherIdentity = str_repeat('a', 240).'b@example.test';
        $this->assertSame(254, strlen($otherIdentity));
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $otherIdentity, 'password' => 'WrongPass123',
        ])->assertSessionHasErrors('identity');

        $keys = DB::table('cache')->pluck('key')->all();
        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertLessThanOrEqual(255, strlen((string) $key));
            $this->assertStringNotContainsString(str_repeat('a', 50), (string) $key);
        }
        $expectedKey = 'login-fail|'.hash('sha256', $identity.'|127.0.0.1');
        $this->assertSame(75, strlen($expectedKey));
        $this->assertTrue(collect($keys)->contains(
            fn ($key) => str_ends_with((string) $key, $expectedKey),
        ));
    }

    public function test_reset_token_as_array_is_validation_error_and_pending_record_survives(): void
    {
        $parent = User::factory()->parent()->create([
            'email' => 'pending-reset@example.test',
            'password' => Hash::make('OldPassword123'),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $parent->email,
            'token' => Hash::make('pending-plain-token'),
            'created_at' => now(),
        ]);

        // توكن كمصفوفة كان ينهار 500 داخل Password::reset.
        $this->from('/reset-password/pending-plain-token')
            ->post('/reset-password', [
                'token' => ['pending-plain-token'],
                'email' => $parent->email,
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])->assertRedirect('/reset-password/pending-plain-token')
            ->assertSessionHasErrors('token');

        // توكن أطول من الحد يُرفض تحققًا أيضًا.
        $this->from('/reset-password/x')
            ->post('/reset-password', [
                'token' => str_repeat('t', 101),
                'email' => $parent->email,
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])->assertSessionHasErrors('token');

        // السجل المعلق وكلمة المرور القديمة لم يُمسّا.
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $parent->email]);
        $this->assertTrue(Hash::check('OldPassword123', $parent->fresh()->password));
        $this->assertFalse(Hash::check('NewPassword123', $parent->fresh()->password));
    }

    public function test_internal_images_have_320_640_webp_variants_and_srcset(): void
    {
        $images = [
            'parent-child' => ['resources/views/dashboards/parent.blade.php', '(max-width: 640px) 144px, 168px'],
            'locked-treasure' => ['resources/views/learn/lessons/locked.blade.php', '216px'],
            'child-celebrate' => ['resources/views/dashboards/learn.blade.php', '168px'],
            'lesson-teacher' => ['resources/views/lessons/show.blade.php', '(max-width: 640px) 92vw, 448px'],
            'password-lock' => ['resources/views/auth/change-password.blade.php', '(max-width: 640px) 92vw, 320px'],
            'placement-robot' => ['resources/views/learn/assessments/show.blade.php', '192px'],
            'robot-pathways' => ['resources/views/public/pathways.blade.php', '160px'],
        ];

        foreach ($images as $name => [$blade, $sizes]) {
            $originalSize = filesize(public_path("images/{$name}.webp"));
            foreach ([320, 640] as $width) {
                $path = public_path("images/{$name}-{$width}.webp");
                $this->assertFileExists($path);
                $size = getimagesize($path);
                $this->assertNotFalse($size);
                $this->assertSame($width, $size[0]);
                $this->assertSame('image/webp', $size['mime']);
                $this->assertLessThan($originalSize, filesize($path));
            }

            $view = (string) file_get_contents(base_path($blade));
            $this->assertStringContainsString("images/{$name}-320.webp') }} 320w", $view);
            $this->assertStringContainsString("images/{$name}-640.webp') }} 640w", $view);
            $this->assertStringContainsString("images/{$name}.webp') }} 1920w", $view);
            $this->assertStringContainsString('sizes="'.$sizes.'"', $view);
        }
    }
}
