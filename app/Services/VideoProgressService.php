<?php

namespace App\Services;

/**
 * حسابات تقدّم مشاهدة الفيديو (FR-08): دمج فترات المشاهدة وحساب
 * التغطية الفريدة من مدة الفيديو. منطق خالص بلا اعتماد على HTTP
 * أو قاعدة بيانات، ليُختبر وحدويًا مباشرة.
 */
class VideoProgressService
{
    /**
     * دمج الفترات وتقليمها إلى [0، المدة] حتى لا تُحسب الثواني
     * المكررة مرتين. الفترات المتداخلة أو المتجاورة تُدمج في فترة
     * واحدة، والفترات خارج المدة أو الفارغة تُسقط.
     *
     * @param  array<int, array{0: float, 1: float}>  $ranges
     * @return array<int, array{0: float, 1: float}>
     */
    public static function mergeRanges(array $ranges, float $duration): array
    {
        $clamped = [];
        foreach ($ranges as $range) {
            // تقريب للداخل لأعشار الثانية: فترات إبسيلون منفصلة
            // بلا نهاية كانت تُخزَّن كلها فينمو JSON ويبطؤ الدمج.
            // التقريب للداخل لا يضخّم المشاهدة أبدًا.
            $start = ceil(max(0.0, (float) $range[0]) * 10) / 10;
            $end = floor(min($duration, (float) $range[1]) * 10) / 10;
            if ($end > $start) {
                $clamped[] = [$start, $end];
            }
        }

        usort($clamped, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($clamped as $range) {
            if ($merged === []) {
                $merged[] = $range;

                continue;
            }

            $last = &$merged[count($merged) - 1];
            if ($range[0] <= $last[1]) {
                $last[1] = max($last[1], $range[1]);
            } else {
                $merged[] = $range;
            }
            unset($last);
        }

        // سقف صلب لعدد الفترات المخزنة: تُحذف الأقصر أولًا
        // (الإبسيلون) دون دمج فجوات، فلا تتضخم نسبة المشاهدة.
        if (count($merged) > 1000) {
            usort($merged, fn (array $a, array $b) => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));
            $merged = array_slice($merged, 0, 1000);
            usort($merged, fn (array $a, array $b) => $a[0] <=> $b[0]);
        }

        return $merged;
    }

    /**
     * تقييد التغطية الجديدة بالزمن الحقيقي المنقضي: العميل كان
     * يستطيع إرسال [0، 54] فورًا فيحصل على 90% دون مشاهدة.
     * تُقبل من الفترات الجديدة فقط بمقدار allowanceSeconds
     * (زمن منقضٍ × أقصى سرعة معتمدة + هامش)، بترتيبها الزمني،
     * وتُقلم آخر فترة مقبولة عند الحد. التغطية القديمة لا تُمس.
     *
     * @param  array<int, array{0: float, 1: float}>  $existingRanges
     * @param  array<int, array{0: float, 1: float}>  $candidateRanges
     * @return array<int, array{0: float, 1: float}>
     */
    public static function limitNewCoverage(array $existingRanges, array $candidateRanges, float $allowanceSeconds): array
    {
        $existing = self::mergeRanges($existingRanges, PHP_FLOAT_MAX);
        $candidate = self::mergeRanges($candidateRanges, PHP_FLOAT_MAX);

        // الفترات الجديدة = المرشحة ناقص الموجودة أصلًا.
        $newSegments = [];
        foreach ($candidate as [$start, $end]) {
            $cursor = $start;
            foreach ($existing as [$existingStart, $existingEnd]) {
                if ($existingEnd <= $cursor) {
                    continue;
                }
                if ($existingStart >= $end) {
                    break;
                }
                if ($existingStart > $cursor) {
                    $newSegments[] = [$cursor, min($existingStart, $end)];
                }
                $cursor = max($cursor, $existingEnd);
                if ($cursor >= $end) {
                    break;
                }
            }
            if ($cursor < $end) {
                $newSegments[] = [$cursor, $end];
            }
        }

        $remaining = max(0.0, $allowanceSeconds);
        $accepted = $existing;
        foreach ($newSegments as [$start, $end]) {
            if ($remaining <= 0) {
                break;
            }
            $acceptedEnd = min($end, $start + $remaining);
            // تقليم للداخل لأعشار الثانية كي لا يتجاوز المقبول الحد.
            $acceptedEnd = floor($acceptedEnd * 10) / 10;
            if ($acceptedEnd > $start) {
                $accepted[] = [$start, $acceptedEnd];
                $remaining -= $acceptedEnd - $start;
            }
        }

        return self::mergeRanges($accepted, PHP_FLOAT_MAX);
    }

    /**
     * نسبة المشاهدة الفريدة (0–100) من فترات مدمجة ومدة الفيديو.
     * تُق floor كما في LessonProgressController: 53.4 من 60 ثانية = 89%
     * (أقل من عتبة 90%)، و54 من 60 = 90%. هامش 1e-9 قبل floor
     * يمتصّ خطأ float عند العتبة بالضبط (90% حقيقية قد تُمثَّل
     * 89.999999999 فتُحتسب 89 وتُحرم الإكمال) دون رفع أي نسبة
     * حقيقية دون العتبة.
     */
    public static function watchedPercent(array $mergedRanges, float $duration): int
    {
        if ($duration <= 0) {
            return 0;
        }

        $watched = array_sum(array_map(
            fn (array $range) => $range[1] - $range[0],
            $mergedRanges,
        ));

        return (int) floor(($watched / $duration) * 100 + 1e-9);
    }
}
