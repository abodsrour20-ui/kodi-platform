<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use App\Notifications\ChildCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * إصلاحات الجولة 13: بث إشعارات متزامن بلا وظائف Queue
 * متراكمة، وثائق Windows/XAMPP وانحراف FR-08 ومتغير قاعدة
 * الاختبار وعناوين يوتيوب، وتصدير CSV لا يخفي الصفحة،
 * وزر مقفل ونجوم ألعاب وكلاس كود ورابط دخول الحجز.
 */
class Round13DocsBroadcastAndInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_notification_is_sync_and_creates_no_queue_job(): void
    {
        config([
            'queue.default' => 'database',
            'broadcasting.default' => 'null',
        ]);
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل البث',
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
        ]);

        $parent->notify(new ChildCreatedNotification($child));

        $this->assertSame(1, $parent->notifications()->count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_windows_docs_fr08_deviation_and_test_database_variable(): void
    {
        $readme = file_get_contents(base_path('README.md'));
        $envExample = file_get_contents(base_path('.env.example'));

        foreach ([
            'copy .env.example .env',
            'Copy-Item .env.example .env',
            'DocumentRoot) مجلد `public/`',
            'لإعادة بناء أصول الواجهة فقط',
            'أربع نقاط مقصودة',
            'فيديو الدرس المزروع رابط يوتيوب (FR-08/FR-11)',
            'تُطبع مرة واحدة فقط عند إنشاء الحسابات',
            '$env:DB_USERNAME=',
            'set DB_USERNAME=kodi_test',
        ] as $expected) {
            $this->assertStringContainsString($expected, $readme);
        }
        $this->assertStringContainsString('# DB_TEST_DATABASE=kodi_testing', $envExample);
        $this->assertStringNotContainsString('# DB_DATABASE=kodi_testing', $envExample);
    }

    public function test_youtube_document_titles_match_config_exactly(): void
    {
        $config = config('kodi_videos');
        $document = file_get_contents(base_path('YOUTUBE_VIDEOS.md'));
        $seen = 0;

        foreach (explode("\n", $document) as $line) {
            if (! preg_match('/^\| (masar-[^ |]+) \|/', $line, $matches)) {
                continue;
            }
            $key = $matches[1];
            $cells = preg_split('/(?<!\\\\)\|/', $line);
            $this->assertArrayHasKey($key, $config);
            $this->assertSame($config[$key]['lesson'], trim($cells[2]), $key);
            $this->assertSame('`'.$config[$key]['id'].'`', trim($cells[3]), $key);
            $this->assertSame(
                $config[$key]['video_title'],
                str_replace('\\|', '|', trim($cells[4])),
                $key,
            );
            $this->assertSame($config[$key]['channel'], trim($cells[5]), $key);
            $seen++;
        }

        $this->assertSame(27, $seen);
        $this->assertCount(27, $config);
    }

    public function test_export_motion_disabled_button_games_and_booking_login_link(): void
    {
        $users = file_get_contents(resource_path('views/admin/users/index.blade.php'));
        $this->assertStringContainsString('formaction', $users);
        $this->assertStringContainsString('data-no-transition', $users);

        $motion = file_get_contents(public_path('js/kodi-motion.js'));
        $this->assertStringContainsString("window.addEventListener('pageshow'", $motion);
        $this->assertStringContainsString("main.classList.remove('page-hidden')", $motion);

        foreach (['public', 'app', 'admin'] as $layout) {
            $blade = file_get_contents(resource_path('views/layouts/'.$layout.'.blade.php'));
            $this->assertStringContainsString("window.addEventListener('pageshow'", $blade, $layout);
            $this->assertStringContainsString('delete form.dataset.submitted', $blade, $layout);
            $this->assertStringContainsString('btn.disabled = false', $blade, $layout);
        }

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.button:hover:not(:disabled)', $css);
        $this->assertStringContainsString('.button:disabled { cursor: not-allowed; }', $css);

        $games = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringContainsString('text-4xl tracking-widest text-amber-700', $games);
        $this->assertStringContainsString('font-mono text-left', $games);
        $this->assertStringNotContainsString('code-font', $games);
        $this->assertGreaterThanOrEqual(3.0, $this->contrast('b45309', 'ffffff'));

        $this->get(route('public.booking'))->assertOk()->assertSee('تسجيل الدخول');
        $parent = User::factory()->parent()->create();
        $this->actingAs($parent)
            ->get(route('public.booking'))
            ->assertOk()
            ->assertDontSee('لديك حساب بالفعل؟');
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
