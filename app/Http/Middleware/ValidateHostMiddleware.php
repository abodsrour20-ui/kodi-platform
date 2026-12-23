<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * منع تسميم ترويسة Host: روابط استعادة كلمة المرور والروابط
 * المطلقة تُبنى من مضيف الطلب، فطلب بمضيف غريب (evil.example)
 * كان يجعل رابط الاستعادة يشير لنطاق المهاجم. وسيط Laravel
 * TrustHosts معطَّل في بيئة local والاختبارات، لذا نتحقق هنا
 * دائمًا: مضيف APP_URL فقط.
 *
 * مضيفات التطوير المحلي (localhost و127.0.0.1 و*.test/*.local
 * وعناوين الشبكة الخاصة) مسموحة في بيئات التطوير/الاختبار فقط؛
 * في الإنتاج (وأي بيئة غير محلية) لا تُقبل أبدًا — حتى لو كان
 * APP_URL نفسه مضبوطًا عليها بالخطأ، فعندها يُرفض الطلب بـ400
 * حتى يُضبط APP_URL على النطاق الحقيقي، بدل تشغيل إنتاجي
 * بروابط استعادة على مضيف محلي قابل للانتحال.
 */
class ValidateHostMiddleware
{
    /** بيئات يُسمح فيها بمضيفات التطوير المحلي. */
    private const LOCAL_ENVIRONMENTS = ['local', 'testing', 'development', 'dev'];

    public static function allowsLocalHosts(?string $environment): bool
    {
        return in_array(strtolower((string) $environment), self::LOCAL_ENVIRONMENTS, true);
    }

    /** هل المضيف محلي/تطويري (localhost أو *.test/*.local أو IP خاص/محجوز)؟ */
    public static function isLocalHost(string $host): bool
    {
        // النقاط الأخيرة (FQDN بجذر DNS) لا تغيّر طبيعة المضيف المحلي.
        $host = strtolower(rtrim(trim($host, '[]'), '.'));

        if ($host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.test') || str_ends_with($host, '.local')) {
            return true;
        }

        // IP عام صالح فقط ليس محليًا؛ الخاص والمحجوز وloopback محلي.
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** @return string[] أنماط regex للمضيفات الموثوقة */
    public static function trustedPatterns(?string $appHost, bool $allowLocalHosts = true): array
    {
        $patterns = [];

        if ($allowLocalHosts) {
            // نقطة أخيرة واحدة اختيارية في كل نمط (FQDN صالح).
            $patterns = [
                '^localhost\\.?$',
                '^127\\.0\\.0\\.1\\.?$',
                '^(\\[::1\\]|::1)$',
                '^.+\\.(test|local|localhost)\\.?$',
                // عناوين شبكة محلية خاصة (عرض على شبكة الجامعة/البيت).
                '^10\\.\\d{1,3}\\.\\d{1,3}\\.\\d{1,3}\\.?$',
                '^192\\.168\\.\\d{1,3}\\.\\d{1,3}\\.?$',
                '^172\\.(1[6-9]|2\\d|3[01])\\.\\d{1,3}\\.\\d{1,3}\\.?$',
            ];
        }

        // تطبيع نقطة أخيرة واحدة في مضيف APP_URL نفسه أيضًا.
        $appHost = is_string($appHost) ? preg_replace('/\\.$/', '', $appHost) : null;
        if (is_string($appHost) && $appHost !== ''
            && ($allowLocalHosts || ! self::isLocalHost($appHost))) {
            // مضيف APP_URL نفسه وwww فقط،
            // بنقطة أخيرة واحدة اختيارية (kodi.example.edu.): نطاق فرعي أقل ثقة كان يستطيع زرع كوكيز/إرسال POST بكوكي الجلسة.
            $patterns[] = '^(www\\.)?'.preg_quote($appHost, '/').'\\.?$';
        }

        return $patterns;
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $rawHost = $request->getHost();
        } catch (SuspiciousOperationException) {
            // مضيف مشوَّه أو غير موثوق عند Symfony (TrustHosts في
            // الإنتاج): رفض عميل 400 لا خطأ خادم 500.
            abort(400);
        }

        // تطبيع نقطة أخيرة واحدة قبل المطابقة (FQDN بجذر DNS).
        $host = preg_replace('/\\.$/', '', $rawHost) ?? $rawHost;
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $allowLocalHosts = self::allowsLocalHosts(
            is_string(config('app.env')) ? config('app.env') : null,
        );

        foreach (self::trustedPatterns(is_string($appHost) ? $appHost : null, $allowLocalHosts) as $pattern) {
            if (preg_match('/'.$pattern.'/i', $host) === 1) {
                return $next($request);
            }
        }

        abort(400);
    }
}
