<?php

namespace App\Http\Middleware;

use BadMethodCallException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * إبطال الجلسة عند تغيير كلمة المرور، بأي محرك جلسات (قاعدة
 * بيانات/ملف/كوكي/Redis): نخزّن بصمة هاش كلمة المرور داخل
 * الجلسة نفسها ونقارنها في كل طلب؛ اختلافها يعني أن كلمة
 * المرور تغيّرت من جلسة أخرى أو بإعادة تعيين، فتُغلق هذه الجلسة.
 *
 * نفس منطق وسيط Laravel `auth.session` مع فرق واحد مقصود:
 * مفتاح البصمة لكل مستخدم لا مفتاح واحد للجلسة كلها، حتى لا
 * تُطرد جلسة حساب آخر لمجرد مشاركته بيانات جلسة متصفح واحد
 * (تبديل حسابات على جهاز عائلي مثلًا) — الإبطال يخص صاحب
 * كلمة المرور المتغيرة وحده. تغيير كلمة المرور داخل الطلب
 * نفسه (صفحة الكلمة المؤقتة) يحدّث البصمة فلا يُطرد صاحبه.
 */
class AuthenticateSessionMiddleware
{
    public function __construct(private AuthFactory $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $request->hasSession() || ! $user || ! $user->getAuthPassword()) {
            return $next($request);
        }

        $guard = $this->auth->guard();

        if (method_exists($guard, 'viaRemember') && $guard->viaRemember()) {
            $passwordHashFromCookie = explode(
                '|',
                (string) $request->cookies->get($guard->getRecallerName()),
            )[2] ?? null;

            if (! $passwordHashFromCookie
                || ! $this->validatePasswordHash($user->getAuthPassword(), $passwordHashFromCookie)) {
                $this->logout($request);
            }
        }

        $key = 'password_hash_'.$this->auth->getDefaultDriver().'_'.$user->getAuthIdentifier();

        if (! $request->session()->has($key)) {
            $this->storePasswordHashInSession($request, $key);
        }

        $sessionPasswordHash = $request->session()->get($key);
        if (! is_string($sessionPasswordHash)
            || ! $this->validatePasswordHash($user->getAuthPassword(), $sessionPasswordHash)) {
            $this->logout($request);
        }

        return tap($next($request), function () use ($request, $key) {
            if ($request->user()) {
                $this->storePasswordHashInSession($request, $key);
            }
        });
    }

    /**
     * بصمة فورية عند تسجيل الدخول/إنشاء الحساب: دونها كانت أول
     * زيارة محمية تتبنى هاشًا تغيّر بعد الدخول من جلسة أخرى.
     */
    public static function storeFingerprint(Request $request): void
    {
        $user = $request->user();
        if (! $request->hasSession() || ! $user || ! $user->getAuthPassword()) {
            return;
        }
        $key = 'password_hash_'.app('auth')->getDefaultDriver().'_'.$user->getAuthIdentifier();
        (new self(app('auth')))->storePasswordHashInSession($request, $key);
    }

    private function storePasswordHashInSession(Request $request, string $key): void
    {
        $passwordHash = $request->user()?->getAuthPassword();
        if (! $passwordHash) {
            return;
        }

        try {
            $passwordHash = $this->auth->guard()->hashPasswordForCookie($passwordHash);
        } catch (BadMethodCallException) {
            // حارس بلا بصمة كوكي: يُخزَّن الهاش نفسه كما في Laravel.
        }

        $request->session()->put($key, $passwordHash);
    }

    private function validatePasswordHash(string $passwordHash, string $storedValue): bool
    {
        try {
            return hash_equals(
                $this->auth->guard()->hashPasswordForCookie($passwordHash),
                $storedValue,
            ) || hash_equals($passwordHash, $storedValue);
        } catch (BadMethodCallException) {
            return hash_equals($passwordHash, $storedValue);
        }
    }

    private function logout(Request $request): never
    {
        $guard = $this->auth->guard();
        if (method_exists($guard, 'logoutCurrentDevice')) {
            $guard->logoutCurrentDevice();
        } else {
            $guard->logout();
        }

        $request->session()->flush();

        throw new AuthenticationException(
            'Unauthenticated.',
            [$this->auth->getDefaultDriver()],
            route('login'),
        );
    }
}
