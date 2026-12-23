<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * إصلاح الجولة 10: زر يوتيوب في صفحة الدرس كان أحمر صافيًا
 * ‏(#FF0000) بنص أبيض وتباين 4.00:1، دون حد NFR-04 ‏(4.5:1)،
 * ولونه المضمّن كان يمنع تغيّر الخلفية عند التمرير.
 */
class Round10YouTubeContrastTest extends TestCase
{
    public function test_youtube_button_contrast_meets_nfr04_in_normal_and_hover_states(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $blade = file_get_contents(resource_path('views/lessons/show.blade.php'));

        $this->assertStringContainsString('class="button youtube-button"', $blade);
        $this->assertStringNotContainsString('#FF0000', $blade);
        $this->assertStringContainsString('.button.youtube-button { background: #dc2626; }', $css);
        $this->assertStringContainsString('.button.youtube-button:hover:not(:disabled) { background: #b91c1c; }', $css);

        foreach (['dc2626', 'b91c1c'] as $background) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contrast('ffffff', $background),
                "white on {$background}",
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
