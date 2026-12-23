<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * رجوع آمن بدل redirect()->back() في المسارات القابلة للطلب
 * بـGET: back() يثق بترويسة Referer حرفيًا، فرابط رسمي مع
 * Referer خارجي كان يحوّل لصفحة مهاجم، وReferer صفحة الدخول
 * بعد تسجيل الدخول كان يبتلع رسالة الرفض في سلسلة تحويلات.
 *
 * نقبل الرجوع فقط إن كان نفس المضيف والمنفذ، ونعيد بناءه من
 * المسار والاستعلام فقط (بلا بيانات اعتماد أو جزء #)، وإلا
 * نرجع للبديل المعطى مع بقاء رسائل الجلسة كما هي.
 */
class SafeBackRedirect
{
    /** صفحات ضيف لا معنى للرجوع إليها بعد عملية مسجّلة. */
    private const GUEST_PATHS = ['/login', '/register', '/parent/register', '/forgot-password', '/reset-password'];

    public static function response(
        Request $request,
        string $fallback,
        bool $rejectGuestPages = false,
        bool $rejectCurrentPath = false,
    ): RedirectResponse {
        return redirect()->to(
            self::url($request, $fallback, $rejectGuestPages, $rejectCurrentPath),
        );
    }

    public static function url(
        Request $request,
        string $fallback,
        bool $rejectGuestPages = false,
        bool $rejectCurrentPath = false,
    ): string {
        $candidate = $request->headers->get('referer');

        if (! is_string($candidate) || trim($candidate) === '') {
            $candidate = $request->hasSession()
                ? $request->session()->get('_previous.url')
                : null;
        }

        if (! is_string($candidate) || trim($candidate) === '') {
            return $fallback;
        }

        $parts = parse_url(trim($candidate));

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return $fallback;
        }

        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : null;
        if ($scheme !== null && ! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        if (isset($parts['host'])) {
            $host = rtrim(strtolower((string) $parts['host']), '.');
            $requestHost = rtrim(strtolower($request->getHost()), '.');

            if ($host !== $requestHost) {
                return $fallback;
            }

            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            if ((int) $port !== $request->getPort()) {
                return $fallback;
            }
        }

        $path = (string) ($parts['path'] ?? '/');
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')
            || str_contains($path, '\\')) {
            return $fallback;
        }

        $normalizedPath = '/'.trim($path, '/');

        if ($rejectCurrentPath && $normalizedPath === '/'.trim($request->path(), '/')) {
            return $fallback;
        }

        if ($rejectGuestPages) {
            foreach (self::GUEST_PATHS as $guestPath) {
                if ($normalizedPath === $guestPath
                    || str_starts_with($normalizedPath, $guestPath.'/')) {
                    return $fallback;
                }
            }
        }

        $query = isset($parts['query']) && $parts['query'] !== ''
            ? '?'.$parts['query']
            : '';

        return $path.$query;
    }
}
