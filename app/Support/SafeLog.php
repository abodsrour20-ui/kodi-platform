<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * سياق سجل آمن للاستثناءات: رسالة QueryException في Laravel تحمل
 * قيم الربط حرفيًا (اسم طفل، بريد، تجزئة كلمة مرور، remember_token)
 * ورسائل SMTP قد تردد عنوان المستلم، فلا تُسجَّل الرسالة أبدًا —
 * الصنف والكود وSQLSTATE فقط، وهي كافية للتشخيص الأولي.
 */
class SafeLog
{
    /**
     * قيمة نصية آمنة للسجل: أحرف الاتجاه/التحكم في معرّف أو بريد
     * مستهدف كانت تعيد ترتيب سطر السجل بصريًا (انتحال عرض).
     */
    public static function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return preg_replace('/[\x00-\x1F\x7F-\x9F\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{206A}-\x{206F}\x{FEFF}]/u', '', $value);
    }

    /** @return array{exception: string, code: int|string} */
    public static function context(Throwable $e): array
    {
        $context = [
            'exception' => $e::class,
            'code' => $e->getCode(),
        ];

        if ($e instanceof QueryException) {
            $context['sqlstate'] = (string) ($e->errorInfo[0] ?? $e->getCode());
            $context['connection'] = $e->getConnectionName();
        }

        return $context;
    }
}
