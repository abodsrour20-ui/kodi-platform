<?php

namespace App\Support;

/**
 * رمز معتم لخيار اختبار: معرّفات الخيارات المزروعة بترتيب إنشاء
 * حتمي كانت تكشف نمط الإجابات الصحيحة من مصدر الصفحة. النموذج
 * يعرض HMAC فقط، والخادم يعيد حسابه لاسترجاع المعرّف.
 */
class AssessmentOptionToken
{
    public static function for(int $assessmentId, int $questionId, int $optionId): string
    {
        return hash_hmac('sha256', $assessmentId.':'.$questionId.':'.$optionId, (string) config('app.key'));
    }
}
