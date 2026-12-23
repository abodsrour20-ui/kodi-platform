<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حقل نصي يُرسل كمصفوفة (name[]=x) يفشل التحقق ثم يعود للنموذج
 * عبر _old_input، فينهار عرضه بـ «Array to string conversion» (500)
 * في كل نموذج يعرض old() لذلك الحقل. ننقّي الإدخال القديم من
 * الجلسة قبل العرض: تُحذف المصفوفات في المستوى الأعلى عدا الحقول
 * المصفوفية الشرعية، وتُنقّى questions متداخلة (prompt/correct
 * نصيان، وoptions قائمة نصوص).
 *
 * وحجمًا أيضًا: فشل تحقق بإدخال ضخم (هوية دخول بميغابايتات أو
 * حقول زائدة ضخمة) كان يُفلَش كله إلى الجلسة ويُخزَّن فيها،
 * فينتفخ مخزن الجلسات بلا حد مع كل محاولة. التنقية تعمل قبل
 * العرض وبعد توليد الرد معًا (الوسيط داخل StartSession، فيسبق
 * حفظ الجلسة فعليًا): تُحذف القيم غير القياسية والضخمة فوق
 * سقف لكل قيمة وسقف إجمالي، فلا يصل المخزن إلا إدخال معقول.
 * السقوف فوق أكبر حقل شرعي (body درس 100000 حرف) فلا تضيع
 * إعادة تعبئة نموذج حقيقي.
 */
class SanitizeOldInputMiddleware
{
    /** حقول مصفوفية شرعية في نماذج المنصة. */
    private const ARRAY_FIELDS = ['questions', 'answers', 'order', 'commands', 'played_ranges'];

    /** سقف بايتات القيمة النصية الواحدة (256KiB). */
    private const MAX_STRING_BYTES = 262144;

    /** سقف بايتات _old_input كله (512KiB). */
    private const MAX_TOTAL_BYTES = 524288;

    /** سقف عدد العناصر في أي مستوى (أكبر قائمة شرعية 100). */
    private const MAX_ITEMS = 100;

    public function handle(Request $request, Closure $next): Response
    {
        $this->sanitizeSessionOldInput($request);

        $response = $next($request);

        // إدخال أُفلِش أثناء هذا الطلب (فشل تحقق مثلًا) يُنقّى
        // قبل أن يحفظ StartSession الجلسة، لا في الطلب التالي.
        $this->sanitizeSessionOldInput($request);

        return $response;
    }

    private function sanitizeSessionOldInput(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $old = $request->session()->get('_old_input');
        if (is_array($old)) {
            $request->session()->put('_old_input', $this->sanitize($old));
        }
    }

    private function sanitize(array $old): array
    {
        $clean = [];
        foreach ($old as $key => $value) {
            if (count($clean) >= self::MAX_ITEMS) {
                break;
            }
            if (is_string($key) && strlen($key) > 255) {
                continue;
            }
            if (in_array($key, self::ARRAY_FIELDS, true)) {
                // حقل مصفوفي شرعي أُرسل قياسيًا (questions=x):
                // إبقاؤه كان يكسر count()/foreach في العرض بـ500.
                if (! is_array($value)) {
                    continue;
                }
                $clean[$key] = $this->sanitizeArrayField($key, $value);
            } elseif ($this->isKeepableScalar($value)) {
                $clean[$key] = $value;
            }
            // غير ذلك (مصفوفة لحقل نصي، كائن، نص ضخم): يُحذف.
        }

        return $this->enforceTotalBudget($clean);
    }

    private function sanitizeArrayField(string $key, array $value): array
    {
        $value = array_slice($value, 0, self::MAX_ITEMS, true);

        if ($key === 'questions') {
            return $this->sanitizeQuestions($value);
        }

        if ($key === 'played_ranges') {
            // كل عنصر زوج أرقام؛ غير المصفوفة أو ما يحمل غير
            // قياسي/ضخم داخله يُحذف وحده.
            foreach ($value as $index => $range) {
                if (! is_array($range)) {
                    unset($value[$index]);

                    continue;
                }
                $range = array_slice($range, 0, self::MAX_ITEMS, true);
                foreach ($range as $rangeKey => $item) {
                    if (! $this->isKeepableScalar($item)) {
                        unset($range[$rangeKey]);
                    }
                }
                $value[$index] = $range;
            }

            return $value;
        }

        // قوائم قيم نصية: عنصر مصفوفي/ضخم داخلها يكسر
        // (string) old(...) في العرض، فيُحذف العنصر وحده.
        return array_filter($value, fn ($item) => $this->isKeepableScalar($item));
    }

    private function sanitizeQuestions(array $questions): array
    {
        foreach ($questions as $index => $question) {
            if (! is_array($question)) {
                unset($questions[$index]);

                continue;
            }
            foreach (['prompt', 'correct'] as $scalarField) {
                if (isset($question[$scalarField])
                    && ! $this->isKeepableScalar($question[$scalarField])) {
                    unset($question[$scalarField]);
                }
            }
            if (isset($question['options'])) {
                $question['options'] = is_array($question['options'])
                    ? array_filter(
                        array_slice($question['options'], 0, self::MAX_ITEMS, true),
                        fn ($option) => $this->isKeepableScalar($option),
                    )
                    : [];
            }
            // مفاتيح زائدة داخل السؤال لا يعرضها النموذج؛ ما كان
            // مصفوفيًا/ضخمًا منها يُحذف حتى لا ينتفخ التخزين به.
            foreach ($question as $field => $fieldValue) {
                if (! in_array($field, ['prompt', 'correct', 'options'], true)
                    && ! $this->isKeepableScalar($fieldValue)) {
                    unset($question[$field]);
                }
            }
            $questions[$index] = $question;
        }

        return $questions;
    }

    /** قياسي (أو null) ضمن سقف الحجم؛ غير ذلك لا يُخزَّن. */
    private function isKeepableScalar(mixed $value): bool
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return true;
        }

        return is_string($value) && strlen($value) <= self::MAX_STRING_BYTES;
    }

    /** يحذف الحقول التي تتجاوز بالإجمالي سقف التخزين. */
    private function enforceTotalBudget(array $old): array
    {
        $total = 0;
        foreach ($old as $key => $value) {
            $size = strlen((string) $key) + $this->valueSize($value);
            if ($total + $size > self::MAX_TOTAL_BYTES) {
                unset($old[$key]);

                continue;
            }
            $total += $size;
        }

        return $old;
    }

    private function valueSize(mixed $value): int
    {
        if (is_string($value)) {
            return strlen($value);
        }
        if (! is_array($value)) {
            return 16;
        }
        $size = 16;
        foreach ($value as $key => $item) {
            $size += strlen((string) $key) + $this->valueSize($item);
            if ($size > self::MAX_TOTAL_BYTES) {
                return $size;
            }
        }

        return $size;
    }
}
