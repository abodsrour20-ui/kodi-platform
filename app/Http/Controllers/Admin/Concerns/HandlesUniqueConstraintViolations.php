<?php

namespace App\Http\Controllers\Admin\Concerns;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * سباق القيد الفريد: طلبان متزامنان يجتازان التحقق معًا ثم يصطدم
 * الثاني بقيد قاعدة البيانات. نحوّل الاصطدام إلى خطأ تحقق عربي
 * يعود به المدير للنموذج بدل صفحة خطأ 500.
 */
trait HandlesUniqueConstraintViolations
{
    /**
     * @param  array<string, array{0: string, 1: string}>  $messagesByIndexNeedle
     *                                                                             خريطة اختيارية: جزء من اسم المؤشر في رسالة قاعدة البيانات => [الحقل، الرسالة]
     */
    private function guardUnique(Closure $callback, string $field, string $message, array $messagesByIndexNeedle = []): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException $exception) {
            foreach ($messagesByIndexNeedle as $needle => [$needleField, $needleMessage]) {
                if (str_contains($exception->getMessage(), $needle)) {
                    throw ValidationException::withMessages([$needleField => $needleMessage]);
                }
            }

            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
