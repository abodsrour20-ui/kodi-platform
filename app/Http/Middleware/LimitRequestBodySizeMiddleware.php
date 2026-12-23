<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * سقف حجم جسم الطلب على مستوى التطبيق (3MB: يكفي استيراد 2MB
 * وصورة 2MB مع هامش) قبل فحص النصوص التكراري، حتى لا يعتمد
 * الرفض على إعدادات PHP وحدها. القرار بالطريقة الحقيقية لا
 * المنتحلة (_method=GET كان يتجاوز السقف كله)، ولا نكتفي
 * بترويسة Content-Length: طلب chunked بلا ترويسة يُقاس فعليًا
 * بقراءة مسقوفة، ومجموع الملفات (بأي تداخل) والحقول في multipart.
 */
class LimitRequestBodySizeMiddleware
{
    private const MAX_BYTES = 3 * 1024 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $declared = $request->headers->get('Content-Length');
        if ((is_numeric($declared) && (int) $declared > self::MAX_BYTES)
            || ((in_array($request->getRealMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) || $request->isJson())
                && $this->bodySize($request) > self::MAX_BYTES)) {
            abort(413, 'حجم الطلب أكبر من المسموح.');
        }

        return $next($request);
    }

    private function bodySize(Request $request): int
    {
        $length = $request->headers->get('Content-Length');
        if (is_numeric($length)) {
            return (int) $length;
        }

        if ($request->getRealMethod() !== 'POST'
            || ! str_contains((string) $request->headers->get('Content-Type'), 'multipart/form-data')) {
            // قراءة مسقوفة بـMAX+1 فقط: getContent() الكامل كان
            // يحمّل الجسم كله في الذاكرة قبل تطبيق السقف.
            $stream = $request->getContent(true);
            if (! is_resource($stream)) {
                return strlen((string) $request->getContent());
            }
            $size = 0;
            while (! feof($stream) && $size <= self::MAX_BYTES) {
                $chunk = fread($stream, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $size += strlen($chunk);
            }

            return $size;
        }

        $size = $this->filesSize($request->allFiles());
        if ($size > self::MAX_BYTES) {
            return $size;
        }
        $encoded = json_encode($request->except(array_keys($request->allFiles())));

        return $size + strlen((string) $encoded);
    }

    /** مجموع أحجام الملفات بأي عمق تداخل (file[][] كان ينهار بـ500). */
    private function filesSize(array $files): int
    {
        $size = 0;
        foreach ($files as $file) {
            if (is_array($file)) {
                $size += $this->filesSize($file);
            } elseif ($file instanceof UploadedFile) {
                $size += (int) ($file->getSize() ?? 0);
            }
            if ($size > self::MAX_BYTES) {
                return $size;
            }
        }

        return $size;
    }
}
