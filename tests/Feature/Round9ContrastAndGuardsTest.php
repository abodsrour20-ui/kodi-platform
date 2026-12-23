<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\User;
use App\Services\ChallengeConfigurationValidator;
use App\Services\VideoProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * إصلاحات الجولة 9: تباين NFR-04 ‏(4.5) للنص الصغير على
 * brand-green وteal-600 وشارات/بطاقات التدرجات، طيّ لكنات
 * معرّف الدخول قبل تجزئة مفتاح القفل، اشتراط نصوص order في
 * ordering بمطابقة صارمة، وهامش float عند عتبة فيديو 90%.
 */
class Round9ContrastAndGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_small_text_contrast_is_at_least_4_5_on_brand_and_gradient_surfaces(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('--color-brand-green: #047857', $css);

        // أزواج (نص، خلفية) لأفتح طرف تدرج يمرّ عليه نص صغير:
        // زر «احجز» الأبيض على brand-green ورابط «تعرّف على
        // المسار» به على الأبيض وأيقونته على emerald-50، شارة/
        // فلترة teal-700، علامة ✓ emerald-700 على teal-50،
        // وصف المسار blue-50 على brand-blue/blue-600/brand-green،
        // وteal-50/violet-100/emerald-50 على أفتح تدرجاتها.
        $pairs = [
            ['ffffff', '047857'], ['047857', 'ffffff'], ['047857', 'ecfdf5'],
            ['ffffff', '0f766e'], ['0f766e', 'f0fdfa'], ['047857', 'f0fdfa'],
            ['eff6ff', '0f766e'], ['eff6ff', '2563eb'], ['eff6ff', '047857'],
            ['f0fdfa', '0f766e'], ['ede9fe', '7c3aed'], ['ecfdf5', '047857'],
        ];
        foreach ($pairs as [$foreground, $background]) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contrast($foreground, $background),
                "{$foreground} on {$background}",
            );
        }

        // شارات العمر وبطاقات التدرجات bg-black/25: أبيض وblue-50
        // فوق التركيب مع أفتح طرف لكل تدرج (emerald/teal/violet/blue).
        foreach (['047857', '0f766e', '7c3aed', '2563eb'] as $gradientEnd) {
            $badge = $this->blend('000000', $gradientEnd, 0.25);
            $this->assertGreaterThanOrEqual(4.5, $this->contrast('ffffff', $badge), "badge on {$gradientEnd}");
            $this->assertGreaterThanOrEqual(4.5, $this->contrast('eff6ff', $badge), "card label on {$gradientEnd}");
        }

        // مقدمة المسار text-white/90 فوق أفتح طرف لتدرجات
        // المسارات الثلاثة فقط (emerald-700/teal-700/violet-600).
        foreach (['047857', '0f766e', '7c3aed'] as $gradientEnd) {
            $intro = $this->blend('ffffff', $gradientEnd, 0.9);
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($intro, $gradientEnd), "white/90 on {$gradientEnd}");
        }

        // لا عودة للصيغ الفاشلة في أي قالب: شارات/بطاقات بيضاء
        // شفافة على تدرج، blue-100 على أفتح طرف، أو بداية تدرج
        // teal-600 تحت نص صغير.
        $views = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views')),
        );
        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $blade = file_get_contents($file->getPathname());
            foreach (['bg-white/25', 'bg-white/10', 'bg-white/15'] as $failing) {
                $this->assertStringNotContainsString($failing, $blade, $file->getPathname());
            }
        }
        foreach (['welcome.blade.php', 'public/how-it-works.blade.php'] as $view) {
            $this->assertStringNotContainsString(
                'text-blue-100',
                file_get_contents(resource_path('views/'.$view)),
                $view,
            );
        }
        foreach (['public/pathways.blade.php', 'public/how-it-works.blade.php'] as $view) {
            $this->assertStringNotContainsString(
                'from-teal-600',
                file_get_contents(resource_path('views/'.$view)),
                $view,
            );
        }
        $this->assertStringContainsString(
            'bg-teal-700 px-5 py-2 font-black text-white',
            file_get_contents(resource_path('views/admin/users/index.blade.php')),
        );
        $this->assertStringContainsString(
            'bg-brand-green px-5 py-2.5 text-sm font-black text-white',
            file_get_contents(resource_path('views/layouts/public.blade.php')),
        );
        $this->assertStringContainsString(
            'text-brand-green hover:underline',
            file_get_contents(resource_path('views/welcome.blade.php')),
        );
    }

    public function test_accented_email_forms_share_the_login_lock_counter(): void
    {
        $parent = User::factory()->parent()->create([
            'email' => 'accent@test.local', 'is_active' => true,
            'password' => Hash::make('CorrectPass123'),
        ]);

        // خمس صيغ يطابقها ترتيب utf8mb4_unicode_ci على الحساب
        // نفسه إنتاجيًا: لكنة جاهزة، لكنة مركّبة، كبيرة بلكنة،
        // عرض كامل، وعادية — عدّاد قفل واحد لا خمسة.
        $forms = [
            'áccent@test.local',
            "a\u{0301}ccent@test.local",
            'ÀCCENT@test.local',
            'ＡＣＣＥＮＴ＠test.local',
            'accent@test.local',
        ];
        foreach ($forms as $form) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $form, 'password' => 'WrongPass123',
            ])->assertSessionHasErrors('identity');
        }

        $loginKey = 'login-fail|'.hash('sha256', 'accent@test.local|127.0.0.1');
        $this->assertSame(5, (int) RateLimiter::attempts($loginKey));

        // حتى كلمة المرور الصحيحة بالصيغة العادية مقفلة الآن.
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
        ])->assertStatus(429);
        $this->assertGuest();

        // الطيّ لا يبتلع حسابًا آخر: دخوله السليم يعمل فورًا.
        $other = User::factory()->parent()->create(['is_active' => true]);
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $other->email, 'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertAuthenticatedAs($other);
    }

    public function test_ordering_grading_key_must_be_strings_matching_step_ids_strictly(): void
    {
        $validator = new ChallengeConfigurationValidator;
        $make = fn (array $order) => new Challenge([
            'kind' => 'ordering',
            'prompt' => 'رتّب الخطوات',
            'config' => ['steps' => [
                ['id' => '1', 'text' => 'خطوة 1'],
                ['id' => '2', 'text' => 'خطوة 2'],
            ]],
            'grading_key' => ['order' => $order],
        ]);

        // نصوص مطابقة صارمًا لمعرّفات الخطوات: صالحة بأي ترتيب.
        $this->assertSame([], $validator->errors($make(['2', '1'])));

        // رقمية/مختلطة/منطقية: كانت تمرّ بـarray_diff الرخو
        // وتُنشر ثم يستحيل تصحيح إجابة الطفل النصية بـ===.
        foreach ([[1, 2], [1, '2'], ['1', 2], [true, '2'], [null, '2']] as $order) {
            $this->assertNotEmpty($validator->errors($make($order)), json_encode($order));
        }
    }

    public function test_video_percent_at_exactly_90_survives_float_representation(): void
    {
        // 32.4 من 36 = 90% بالضبط رياضيًا لكن float يمثلها
        // 89.999999999999986 فكان floor يعطي 89 ويحرم الإكمال.
        $this->assertSame(90, VideoProgressService::watchedPercent([[0.0, 32.4]], 36));
        $this->assertSame(90, VideoProgressService::watchedPercent([[0.0, 54.0]], 60));

        // دون العتبة حقيقةً يبقى 89: الهامش لا يرفع نسبة ناقصة.
        $this->assertSame(89, VideoProgressService::watchedPercent([[0.0, 32.399999]], 36));
        $this->assertSame(89, VideoProgressService::watchedPercent([[0.0, 53.4]], 60));
    }

    private function contrast(string $foreground, string $background): float
    {
        $lighter = max($this->luminance($foreground), $this->luminance($background));
        $darker = min($this->luminance($foreground), $this->luminance($background));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(
            fn (int $offset) => hexdec(substr($hex, $offset, 2)) / 255,
            [0, 2, 4],
        );
        $linear = array_map(
            fn (float $channel) => $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    private function blend(string $foreground, string $background, float $alpha): string
    {
        $blended = '';
        foreach ([0, 2, 4] as $offset) {
            $value = (int) round(
                hexdec(substr($foreground, $offset, 2)) * $alpha
                + hexdec(substr($background, $offset, 2)) * (1 - $alpha),
            );
            $blended .= str_pad(dechex($value), 2, '0', STR_PAD_LEFT);
        }

        return $blended;
    }
}
