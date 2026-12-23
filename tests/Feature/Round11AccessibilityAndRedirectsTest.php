<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * إصلاحات الجولة 11: تباين حالات التركيز/التمرير/الألعاب
 * وARIA، مخطط وسائط بأحرف كبيرة، تحويل Referer مفتوح في
 * مساري GET، وبريد log المحلي المبتلع بمستوى info.
 */
class Round11AccessibilityAndRedirectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_focus_hover_placeholder_and_game_contrast_meet_nfr04(): void
    {
        // نص صغير 4.5:1: رقم لعبة، «؟» لعبة، خروج عند التمرير،
        // placeholder بحث المدير، أزرار مصادقة، أرقام زرقاء فاتحة.
        foreach ([
            ['ffffff', '047857'], ['475569', 'e2e8f0'], ['b91c1c', 'fef2f2'],
            ['475569', 'eafbf6'], ['ffffff', '115e59'], ['115e59', 'dbeafe'],
        ] as [$foreground, $background]) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contrast($foreground, $background),
                "{$foreground} on {$background}",
            );
        }

        // مؤشر تركيز غير نصي 3:1: الخط البني على الفاتح والكحلي،
        // والحلقة الكهرمانية الخارجية على تدرجات teal/emerald.
        foreach ([
            ['b45309', 'ffffff'], ['b45309', 'eafbf6'], ['b45309', '0f2a2e'],
            ['fbbf24', '0f766e'], ['fbbf24', '047857'], ['fbbf24', '0f2a2e'],
            ['0f766e', 'ffffff'],
        ] as [$foreground, $background]) {
            $this->assertGreaterThanOrEqual(
                3.0,
                $this->contrast($foreground, $background),
                "focus {$foreground} on {$background}",
            );
        }

        $views = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views')),
        );
        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $blade = file_get_contents($file->getPathname());
            foreach ([
                'focus:border-teal-500',
                'hover:bg-brand-blue/90',
                'rgba(251, 191, 36',
                'placeholder:text-slate-500',
                'focus:ring-teal-500"',
            ] as $failing) {
                $this->assertStringNotContainsString($failing, $blade, $file->getPathname());
            }
        }

        $games = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertSame(2, substr_count($games, 'role="group" aria-label='));
        $this->assertStringContainsString('bg-emerald-700 text-[11px] text-white', $games);
        $this->assertStringContainsString('bg-slate-200 text-[11px] text-slate-600', $games);
        $this->assertStringNotContainsString('bg-emerald-500 text-[11px]', $games);
    }

    public function test_uppercase_media_scheme_is_accepted_and_displayed(): void
    {
        [, $lesson] = $this->publishedLesson();
        $video = LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => 'HTTPS://Example.COM/video.MP4',
            'duration_seconds' => 60,
            'position' => 1,
        ]);
        $image = new LessonMedia([
            'kind' => 'image',
            'storage_key' => 'HTTPS://Example.COM/image.PNG',
        ]);
        $caption = new LessonMedia([
            'kind' => 'caption',
            'storage_key' => 'HtTpS://Example.COM/captions.vtt',
        ]);

        $this->assertTrue($video->isExternalHttpUrl());
        $this->assertSame('HTTPS://Example.COM/video.MP4', $video->playableVideoSrc());
        $this->assertSame('HTTPS://Example.COM/image.PNG', $image->imageSrc());
        $this->assertSame('HtTpS://Example.COM/captions.vtt', $caption->captionSrc());
        $this->assertNotNull($video->mediaShowUrl());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get(route('media.show', $video))
            ->assertRedirect('HTTPS://Example.COM/video.MP4');
    }

    public function test_admin_422_never_redirects_to_external_or_login_referer(): void
    {
        [$admin, $lesson] = $this->publishedLesson();

        foreach (['https://evil.example/phish', route('login'), route('admin.lessons.edit', $lesson)] as $referer) {
            $this->actingAs($admin)
                ->from($referer)
                ->get(route('admin.lessons.edit', $lesson))
                ->assertRedirect(route('admin.dashboard'))
                ->assertSessionHas('error', 'لا يمكن تعديل درس تابع لإصدار منشور أو مؤرشف.');
        }

        // رجوع شرعي لنفس المضيف يبقى كما كان.
        $this->actingAs($admin)
            ->from(route('admin.lessons.index'))
            ->get(route('admin.lessons.edit', $lesson))
            ->assertRedirect(route('admin.lessons.index'))
            ->assertSessionHas('error');
    }

    public function test_invalid_text_never_redirects_to_external_referer(): void
    {
        $this->call('GET', '/?x=%FF%FE', [], [], [], [
            'HTTP_REFERER' => 'https://evil.example/phish',
        ])->assertRedirect('/')->assertSessionHasErrors('x');

        $this->call('GET', '/?x=%FF%FE', [], [], [], [
            'HTTP_REFERER' => url('/booking'),
        ])->assertRedirect('/booking')->assertSessionHasErrors('x');
    }

    public function test_local_log_mail_uses_debug_channel_despite_info_level(): void
    {
        $this->assertSame('mail', config('mail.mailers.log.channel'));
        $this->assertSame('daily', config('logging.channels.mail.driver'));
        $this->assertSame('debug', config('logging.channels.mail.level'));
    }

    /** @return array{0: User, 1: Lesson} */
    private function publishedLesson(): array
    {
        $admin = User::factory()->admin()->create();
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار الجولة 11',
            'slug' => 'round11-path',
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $version->id,
            'title' => 'مستوى الجولة 11',
            'position' => 1,
        ]);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس الجولة 11',
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);

        return [$admin, $lesson];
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
