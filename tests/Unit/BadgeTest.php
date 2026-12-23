<?php

namespace Tests\Unit;

use App\Models\Badge;
use Tests\TestCase;

/**
 * نص شرط كل وسام من الأوسمة الستة المزروعة (Badge::conditionText)،
 * والرمز غير المعروف يعطي نصًا فارغًا.
 */
class BadgeTest extends TestCase
{
    public function test_condition_text_for_all_seeded_badges(): void
    {
        $cases = [
            'first_lesson' => 'أكمل أول درس في مسارك',
            'five_lessons' => 'أكمل 5 دروس',
            'bug_hunter' => 'أصلح خطأً في تحدٍّ من نوع «إصلاح الأخطاء»',
            'bright_star' => 'احصل على 3 نجوم في 5 تحديات مختلفة',
            'level_passer' => 'اجتز اختبار نهاية مستوى (80% فأعلى)',
            'path_graduate' => 'أكمل كل دروس مسارك من مستوى البداية واجتز اختبار نهاية المستوى الأخير',
        ];

        foreach ($cases as $code => $expected) {
            $this->assertSame(
                $expected,
                (new Badge(['code' => $code]))->conditionText(),
                "شرط الوسام «{$code}» غير مطابق",
            );
        }
    }

    public function test_unknown_badge_code_has_empty_condition_text(): void
    {
        $this->assertSame('', (new Badge(['code' => 'no_such_badge']))->conditionText());
    }
}
