<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * ترويسات أمان لكل الردود (ويب و/up وصفحات الأخطاء): منع التضمين
 * في إطارات خارجية (clickjacking)، منع تخمين نوع المحتوى، وتقييد
 * مصادر السكربتات والأنماط بما تستخدمه المنصة فعلًا (ملفاتها
 * المحلية، خطوط Google، ومكتبتا البث من jsDelivr) مع السماح
 * بالصور والفيديو الخارجيين اللذين يختارهما المدير لوسائط الدروس.
 * HSTS عند HTTPS فقط (إرساله عبر HTTP يُتجاهل وقد يقفل localhost)،
 * وno-store لردود المسجّلين وصفحات كلمات المرور حتى لا تُخزَّن
 * صفحات حساسة في كاش المتصفح/الوسطاء.
 */
class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::apply($next($request), $request);
    }

    public static function apply(Response $response, Request $request): Response
    {
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // لا نستبدل CSP أشد ضبطها مصدر الملف (ServeFile يضع sandbox)؛
        // وملف HTML/SVG يُخدَم inline يُعزل بـ sandbox حتى لا ينفذ سكربت.
        $contentType = strtolower((string) $response->headers->get('Content-Type'));
        if ($response instanceof BinaryFileResponse
            && (str_starts_with($contentType, 'text/html') || str_starts_with($contentType, 'image/svg+xml'))) {
            $response->headers->set('Content-Security-Policy', 'sandbox');
        } elseif (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "font-src 'self' data: https://fonts.gstatic.com",
                "img-src 'self' data: http: https:",
                "media-src 'self' http: https:",
                "connect-src 'self' ws: wss:",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
            ]));
        }

        // HSTS فقط عندما يصل الطلب عبر HTTPS فعلًا أو APP_URL https،
        // حتى لا يُقفل التشغيل المحلي http://127.0.0.1:8000/XAMPP.
        if ($request->secure() || strtolower((string) parse_url((string) config('app.url'), PHP_URL_SCHEME)) === 'https') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // صفحات المسجّلين وكلمات المرور لا تُخزَّن في أي كاش.
        // استثناء: ملفات الوسائط/الأفاتار المحمية التي ضبطت بنفسها
        // Cache-Control: private تبقى قابلة لكاش متصفح صاحبها فقط
        // (لا وسيط مشترك) حتى لا تُعاد تنزيلها مع كل صفحة.
        $isPrivateFile = $response instanceof BinaryFileResponse
            && str_contains((string) $response->headers->get('Cache-Control'), 'private');
        if (! $isPrivateFile && ($request->user() !== null
            || $request->is('login', 'booking', 'forgot-password', 'reset-password', 'reset-password/*', 'password/*', 'parent/register'))) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        // لا نعلن إصدار PHP في الترويسات.
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
