<?php

namespace Tests\Feature;

use App\Support\KodiText;
use Tests\TestCase;

/**
 * إصلاحا الجولة 14: تباين رابط الرجوع في صفحة الدرس عند التمرير
 * كان 4.34:1 دون حد NFR-04 ‏(4.5:1)، ورسالة الاستيراد كانت
 * تقول «تم استيراد لا سجلات… 7 سجلات مخالف».
 */
class Round14ContrastAndImportTextTest extends TestCase
{
    public function test_lesson_back_hover_contrast_meets_nfr04(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString(
            '.lesson-article .lesson-back:hover { color: #115e59; background: #99f6e4; }',
            $css,
        );
        $this->assertGreaterThanOrEqual(4.5, $this->contrast('115e59', '99f6e4'));
        // الحالة العادية تبقى فوق الحد أيضًا.
        $this->assertGreaterThanOrEqual(4.5, $this->contrast('0f766e', 'ccfbf1'));
    }

    public function test_import_summary_arabic_grammar_for_zero_and_counts(): void
    {
        $this->assertSame(
            'لم يُستورد أي سجل، وتم تخطي 7 سجلات مخالفة',
            KodiText::importSummary(0, 7),
        );
        $this->assertSame(
            'لم يُستورد أي سجل من الملف، وتم تخطي 7 سجلات مخالفة',
            KodiText::importSummary(0, 7, true),
        );
        $this->assertSame(
            'تم استيراد سجل واحد بنجاح، ولم يُتخطَّ أي سجل مخالف',
            KodiText::importSummary(1, 0),
        );
        $this->assertSame(
            'تم استيراد سجلين بنجاح، وتم تخطي سجلين مخالفين',
            KodiText::importSummary(2, 2),
        );
        $this->assertSame(
            'تم استيراد 3 سجلات بنجاح، وتم تخطي سجل واحد مخالف',
            KodiText::importSummary(3, 1),
        );
        $this->assertSame(
            'تم استيراد 11 سجلًا بنجاح من الملف، وتم تخطي 11 سجلًا مخالفًا',
            KodiText::importSummary(11, 11, true),
        );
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
