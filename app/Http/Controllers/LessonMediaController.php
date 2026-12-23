<?php

namespace App\Http\Controllers;

use App\Models\LessonMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LessonMediaController extends Controller
{
    public function show(Request $request, LessonMedia $media): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('view', $media);

        if (filter_var($media->storage_key, FILTER_VALIDATE_URL)) {
            abort_unless($media->isExternalHttpUrl(), 404);

            return redirect()->away($media->storage_key);
        }

        abort_if(
            ! $media->storage_key
                || str_starts_with($media->storage_key, '/')
                || preg_match('/(^|[\\\\\\/])\.\.([\\\\\\/]|$)/', $media->storage_key),
            404,
        );

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($media->storage_key));

        abort_unless(
            $root && $path
                && str_starts_with($path, $root.DIRECTORY_SEPARATOR)
                && is_file($path),
            404,
        );

        // وسيط محمي بالصلاحيات: كاش خاص بالمتصفح فقط، لا وسيط مشترك.
        // setPrivate/setMaxAge لا ترويسة خام: Symfony يعيد كتابة
        // 'private, max-age' الخام إلى public فيسقط الخصوصية.
        // الرابط مبصوم بنسخة الوسيط (LessonMedia::mediaShowUrl)
        // فالاستبدال يغيّر الرابط فورًا، وETag من وقت/حجم الملف
        // يجعل إعادة التحقق في كل طلب 304 رخيصة — فإلغاء
        // الصلاحية (أرشفة/تعطيل/خروج) يسري فورًا لا بعد ساعة.
        $response = response()->file($path, [
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setMaxAge(0);
        $response->setEtag(dechex((int) filemtime($path)).'-'.dechex((int) filesize($path)));
        $response->isNotModified($request);

        return $response;
    }
}
