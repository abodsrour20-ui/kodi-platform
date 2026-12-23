<?php

namespace App\Http\Middleware;

use App\Rules\SafeDisplayText;
use App\Support\SafeBackRedirect;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * رفض الإدخال النصي غير الصالح (UTF-8 تالف أو بايت صفري) قبل أن
 * يصل إلى قاعدة البيانات أو التحقق من كلمة المرور:
 * - نص UTF-8 تالف في أي حقل مخزَّن كان ينهار عند الحفظ في
 *   MySQL (utf8mb4) بخطأ 500 بدل رسالة تحقق عادية.
 * - بايت صفري داخل كلمة المرور كان ينهار فحص التجزئة بـ500،
 *   ويكشف وجود الحساب (الحساب غير الموجود لا يصل للفحص أصلًا).
 * الرفض هنا رسالة تحقق عادية واحدة لكل الحقول، فلا يميّز بين
 * حساب موجود وغير موجود. الملفات المرفوعة لا تُفحص محتوياتها
 * (ثنائية مشروعة)، والمصفوفات وJSON السليم يمران كما هما؛
 * يُفحص فقط كل نص (قيمة أو مفتاح أو اسم ملف) داخل الإدخال.
 * أسماء العرض والعناوين ترفض أيضًا أحرف التحكم والاتجاه الثنائي
 * (ESC وU+202E مثلًا) حتى لا تنتحل النص المعروض أو تحقن الطرفية،
 * دون مساس بالعربية والمسافات العادية في بقية الحقول.
 */
class ValidateTextInputMiddleware
{
    private const MESSAGE = 'يحتوي هذا الحقل على رموز غير صالحة؛ أعد إدخاله نصًا سليمًا.';

    /** حقول اسم/عنوان عرض تُرفض فيها أحرف التحكم والاتجاه الثنائي. */
    private const DISPLAY_FIELDS = ['name', 'display_name', 'title', 'alt_text', 'email'];

    /**
     * سقف مفاتيح حقيبة الأخطاء: آلاف الحقول التالفة كانت تبني
     * حقيبة عملاقة تُفلَش للجلسة وتُعرض كلها. الرفض يبقى رفضًا
     * بأول أخطاء؛ ما فوق السقف لا يضيف معلومة للمستخدم.
     */
    private const MAX_ERROR_KEYS = 50;

    /** أقصى طول لمفتاح الخطأ كله (بايتات)؛ مقطع أطول يُطوى للأب. */
    private const MAX_ERROR_KEY_BYTES = 255;

    public function handle(Request $request, Closure $next): Response
    {
        $errors = [];

        // جسم JSON تالف الترميز لا يصل إلى input() أصلًا (فكّه يفشل
        // فيصير فارغًا)؛ نفحص الخام حتى لا يمر صامتًا ثم ينهار لاحقًا.
        if ($request->isJson()) {
            $raw = (string) $request->getContent();
            if ($raw !== '' && ! $this->isValidText($raw)) {
                $errors['input'] = [self::MESSAGE];
            }
        }

        if ($errors === []) {
            $this->collectErrors($request->input(), '', $errors);
            $this->collectFileNameErrors($request->allFiles(), '', $errors);
        }

        if ($errors === []) {
            return $next($request);
        }

        // رفض الوسيط يسبق متحكم الدخول، فكان ممرًا بلا حد حول
        // حدّ فشل تحقق الدخول (60/دقيقة للـIP): نص تالف متكرر
        // لا يُحتسب أبدًا. نفس مفتاح المتحكم وحدّه بالضبط
        // (AuthenticatedSessionController::hitValidationFailureLimit)
        // فيشترك المساران في عدّاد واحد منفصل عن قفل الفاشلات.
        if ($request->routeIs('login.store')) {
            $key = 'login-validation-fail-ip|'.$request->ip();
            if (RateLimiter::hit($key, 60) > 60) {
                if ((int) RateLimiter::attempts($key) > 0) {
                    RateLimiter::decrement($key, 60, 1);
                }
                abort(429);
            }
        }

        if ($request->expectsJson() || $request->isJson()) {
            return response()->json([
                'message' => self::MESSAGE,
                'errors' => $errors,
            ], 422);
        }

        // إدخال قديم آمن فقط: بلا الحقول التالفة (عرضها كان سينهار
        // هو نفسه) وبلا كلمات مرور أو توكن، كما في التحقق العادي.
        // رجوع آمن لنفس المضيف فقط: Referer خارجي كان يحوّل
        // الضيف لصفحة مهاجم من رابط رسمي.
        return SafeBackRedirect::response($request, '/')
            ->withErrors($errors)
            ->withInput($this->safeOldInput($request->input()));
    }

    private function isValidText(string $value): bool
    {
        return ! str_contains($value, "\0")
            && mb_check_encoding($value, 'UTF-8');
    }

    /** @param array<string, string[]> $errors */
    private function addError(array &$errors, string $path): void
    {
        $key = $path !== '' ? $path : 'input';
        if (isset($errors[$key]) || count($errors) < self::MAX_ERROR_KEYS) {
            $errors[$key] = [self::MESSAGE];
        }
    }

    /** @param array<string, string[]> $errors */
    private function collectErrors(mixed $value, string $path, array &$errors, ?string $field = null): void
    {
        if (count($errors) >= self::MAX_ERROR_KEYS) {
            return;
        }

        if (is_string($value)) {
            if (! $this->isValidText($value)
                || ($field !== null && in_array($field, self::DISPLAY_FIELDS, true)
                    && SafeDisplayText::containsUnsafe($value))) {
                $this->addError($errors, $path);
            }

            return;
        }

        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            if (count($errors) >= self::MAX_ERROR_KEYS) {
                return;
            }
            if (is_string($key) && ! $this->isValidText($key)) {
                // مفتاح تالف نفسه: لا نضعه في رسالة الخطأ حتى لا
                // ينهار ترميز الرد، بل على الحقل الأب أو input.
                $this->addError($errors, $path);

                continue;
            }
            // مقطع مسار أطول من 255 بايتًا (أو مسار متراكم يتجاوزها
            // بمقاطع قصيرة متداخلة): مفتاح خطأ ضخم كان يُفلَش
            // للجلسة كما هو. نطوي المقطع إلى الأب (أو input)
            // ونكمل فحص ما تحته بذلك المسار، فلا يضيع رفض النص
            // التالف ولا يتضخم مفتاح الخطأ.
            $candidate = $path === '' ? (string) $key : $path.'.'.$key;
            $keyPath = strlen($candidate) > self::MAX_ERROR_KEY_BYTES
                ? $path
                : $candidate;
            $this->collectErrors($item, $keyPath, $errors, is_string($key) ? $key : null);
        }
    }

    /** @param array<string, string[]> $errors */
    private function collectFileNameErrors(mixed $files, string $path, array &$errors): void
    {
        if (count($errors) >= self::MAX_ERROR_KEYS) {
            return;
        }

        if ($files instanceof UploadedFile) {
            if (! $this->isValidText($files->getClientOriginalName())) {
                $this->addError($errors, $path);
            }

            return;
        }

        if (! is_array($files)) {
            return;
        }

        foreach ($files as $key => $file) {
            if (count($errors) >= self::MAX_ERROR_KEYS) {
                return;
            }
            if (is_string($key) && ! $this->isValidText($key)) {
                // مفتاح حقل ملف تالف: الخطأ على الأب أو input، لا
                // على المفتاح نفسه حتى لا ينهار ترميز JSON للرد.
                $this->addError($errors, $path);

                continue;
            }
            // طيّ المقطع الضخم إلى الأب كما في حقول النص تمامًا.
            $candidate = $path === '' ? (string) $key : $path.'.'.$key;
            $this->collectFileNameErrors(
                $file,
                strlen($candidate) > self::MAX_ERROR_KEY_BYTES ? $path : $candidate,
                $errors,
            );
        }
    }

    /** نسخة من الإدخال بلا أي نص تالف وبلا كلمات مرور/توكن. */
    private function safeOldInput(array $input): array
    {
        foreach ($input as $key => $value) {
            if ((is_string($key) && (! $this->isValidText($key)
                || strlen($key) > self::MAX_ERROR_KEY_BYTES
                || $key === '_token'
                || str_contains(strtolower($key), 'password')))) {
                unset($input[$key]);

                continue;
            }
            if (is_string($value) && (! $this->isValidText($value)
                || (is_string($key) && in_array($key, self::DISPLAY_FIELDS, true)
                    && SafeDisplayText::containsUnsafe($value)))) {
                unset($input[$key]);
            } elseif (is_array($value)) {
                $input[$key] = $this->safeOldInput($value);
            }
        }

        return $input;
    }
}
