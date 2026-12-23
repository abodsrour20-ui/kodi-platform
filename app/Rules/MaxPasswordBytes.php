<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * bcrypt يقتطع كلمة المرور عند 72 بايت بصمت، فما زاد لا يضيف
 * قوة ويُعطي إحساسًا زائفًا بالأمان (وتطابق كلمات تختلف بعد
 * البايت 72). نرفض الأطول صراحة عند تعيين كلمة مرور جديدة.
 * الحد بالبايت لا بالحرف: الحرف العربي بايتان في UTF-8.
 */
class MaxPasswordBytes implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > 72) {
            $fail('كلمة المرور أطول من الحد الآمن (72 بايت)؛ اختر كلمة أقصر.');
        }
    }
}
