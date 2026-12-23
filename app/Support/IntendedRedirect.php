<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Throwable;

/**
 * وجهة url.intended آمنة لدور المستخدم وطريقة GET.
 *
 * زائر فتح /admin ثم دخل كولي أمر كان يُحوَّل إلى 403 بدل لوحته،
 * ووجهة محفوظة لمسار POST فقط كانت تنتهي بـ405 بعد الدخول.
 * نتحقق أن الوجهة مسار GET معروف ومسموح لدور المستخدم الحالي؛
 * غير ذلك تُحذف ونذهب إلى لوحة الدور.
 */
class IntendedRedirect
{
    public static function response(Request $request, User $user, string $fallback): RedirectResponse
    {
        $intended = $request->session()->get('url.intended');
        if (! is_string($intended) || $intended === '' || ! self::allowed($intended, $user)) {
            $request->session()->forget('url.intended');

            return redirect()->to($fallback);
        }

        // إعادة بناء الوجهة من المسار والاستعلام فقط: مضيف/مخطط
        // مخزن غريب لا يُستخدم أبدًا ولو زُرع في الجلسة.
        $request->session()->forget('url.intended');
        $path = (string) parse_url($intended, PHP_URL_PATH);
        $query = parse_url($intended, PHP_URL_QUERY);

        return redirect()->to($path.($query ? '?'.$query : ''));
    }

    private static function allowed(string $intended, User $user): bool
    {
        $path = parse_url($intended, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return false;
        }
        // وجهات الدخول/تغيير كلمة المرور لا معنى للعودة إليها بعد نجاحهما.
        if (in_array(rtrim($path, '/'), ['/login', '/password/change', '/parent/register', '/forgot-password'], true) || str_starts_with(rtrim($path, '/'), '/reset-password')) {
            return false;
        }

        try {
            $route = RouteFacade::getRoutes()->match(Request::create($path, 'GET'));
        } catch (Throwable) {
            return false;
        }
        if (! $route instanceof Route || ! in_array('GET', $route->methods(), true)) {
            return false;
        }

        $name = (string) $route->getName();
        if (str_starts_with($name, 'admin.')) {
            return $user->isAdmin();
        }
        if (str_starts_with($name, 'parent.')) {
            return $user->isParent();
        }
        if ($name === 'placement.start') {
            // المتحكم نفسه يشرح لولي الأمر/المدير أنها للأطفال فقط
            // ويحوّله للوحته؛ حجبها هنا كان يبتلع ذلك الشرح.
            return true;
        }
        if (str_starts_with($name, 'learn.')) {
            // درس التعلم مسموح للمدير معاينةً؛ لوحة التعلم والاختبارات للطفل.
            return $user->isChild() || ($user->isAdmin() && $name === 'learn.lessons.show');
        }
        if (in_array($name, ['password.request', 'password.reset'], true)) {
            return false;
        }
        if ($name === 'children.avatar') {
            return false; // صورة طفل آخر = 404 بعد الدخول
        }
        if ($name === 'media.show') {
            return $user->isChild() || $user->isAdmin();
        }

        return true;
    }
}
