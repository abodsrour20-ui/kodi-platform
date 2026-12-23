<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Support\SafeLog;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسجّل كل طلب ويب بعد تنفيذه: نوع الطلب، الرابط، حالة الاستجابة،
 * وزمن التنفيذ بالملي ثانية. لا يُسجَّل جسم الطلب (body) أبدًا،
 * والرابط بلا query string حتى لا تتسرب أي بيانات حساسة منه.
 */
class RequestLoggerMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('kodi_request_started_at', microtime(true));

        return $next($request);
    }

    /**
     * التسجيل في terminate لا بعد $next: الاستثناءات (تحقق/403/404/
     * 419/429/500) تُرندَر خارج خط الوسائط فلا يعود التنفيذ إلى
     * handle أبدًا، وكانت طلباتها لا تُسجَّل رغم وعد «كل طلب ويب».
     * terminate يستلم الاستجابة النهائية المرندرة بحالتها الحقيقية.
     */
    public function terminate(Request $request, Response $response): void
    {
        $startedAt = $request->attributes->get('kodi_request_started_at');
        Log::info('HTTP request', [
            'method' => $request->method(),
            'url' => SafeLog::text(self::redactedUrl($request)),
            'status' => $response->getStatusCode(),
            'duration_ms' => is_float($startedAt) ? round((microtime(true) - $startedAt) * 1000, 2) : null,
            'user_id' => $request->user()?->id,
        ]);
    }

    /**
     * الرابط بلا أسرار: أي مقطع مسار يلي كلمة دالة على سر (reset-password
     * أو token أو password...) يُحجب، وأي مقطع طويل يشبه توكنًا عشوائيًا
     * يُحجب أيضًا — رابط استعادة كلمة المرور يحمل التوكن في المسار نفسه
     * فكان يُسجَّل كاملًا في السجلات.
     */
    public static function redactedUrl(Request $request): string
    {
        $segments = explode('/', trim($request->path(), '/'));
        $secretMarkers = ['reset-password', 'token', 'password', 'secret', 'verify', 'signature'];
        $redactNext = false;

        foreach ($segments as $i => $segment) {
            if ($redactNext) {
                $segments[$i] = '[redacted]';
                $redactNext = false;

                continue;
            }
            if (in_array(mb_strtolower($segment), $secretMarkers, true)) {
                $redactNext = true;

                continue;
            }
            // مقطع طويل بلا فواصل كلمات يشبه توكنًا/مفتاحًا عشوائيًا.
            if (mb_strlen($segment) >= 32 && preg_match('/^[A-Za-z0-9._~+\/-]+$/', $segment)) {
                $segments[$i] = '[redacted]';
            }
        }

        return $request->getSchemeAndHttpHost().'/'.implode('/', $segments);
    }
}
