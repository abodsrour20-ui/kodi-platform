<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * أسماء العرض والعناوين لا تقبل أحرف تحكم (ESC وغيره) ولا أحرف
 * اتجاه ثنائي (bidi overrides/isolates مثل U+202E)؛ هذه تُستخدم
 * لانتحال النص المعروض أو حقن تسلسلات طرفية في السجلات والتصدير.
 * العربية والمسافات العادية وأحرف الوصل (ZWNJ/ZWJ) تبقى مسموحة.
 */
class SafeDisplayText implements ValidationRule
{
    private const UNSAFE = '/[\x00-\x1F\x7F-\x9F\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{206A}-\x{206F}\x{FEFF}]/u';

    public static function containsUnsafe(string $value): bool
    {
        return preg_match(self::UNSAFE, $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::containsUnsafe($value)) {
            $fail('يحتوي هذا الحقل على رموز غير صالحة؛ أعد إدخاله نصًا سليمًا.');
        }
    }
}
