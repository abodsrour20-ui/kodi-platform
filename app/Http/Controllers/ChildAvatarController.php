<?php

namespace App\Http\Controllers;

use App\Models\Child;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * عرض الصورة الرمزية المرفوعة للطفل عبر مسار محمي (لا يعتمد على
 * storage:link): ولي الأمر صاحب الحساب، أو الطفل نفسه، أو المدير فقط.
 */
class ChildAvatarController extends Controller
{
    public function show(Request $request, Child $child): BinaryFileResponse
    {
        $user = $request->user();
        // بوابة تغيير كلمة المرور: لا صور قبل التغيير، إلا صورة
        // الطفل نفسه في صفحته (لا تسريب لبيانات غيره).
        abort_if($user->must_change_password && $child->child_user_id !== $user->id, 404);
        abort_unless(
            $user->isAdmin()
                || $child->parent_user_id === $user->id
                || $child->child_user_id === $user->id,
            404,
        );
        abort_unless($child->hasUploadedAvatar(), 404);

        // القرص الخاص أولًا. صورة قديمة على العام تُنقل للخاص عند
        // أول عرض محمي فلا تبقى مكشوفة عبر storage:link؛ رابط
        // رمزي لا يُنقل (فحص الاحتواء أدناه يرفضه).
        if (! Storage::disk('local')->exists($child->avatar)
            && Storage::disk('public')->exists($child->avatar)
            && ! is_link(Storage::disk('public')->path($child->avatar))) {
            $target = Storage::disk('local')->path($child->avatar);
            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0775, true) && ! is_dir(dirname($target))) {
                Log::warning('Legacy avatar migration directory creation failed', ['child_id' => $child->id]);
            }
            if (! @rename(Storage::disk('public')->path($child->avatar), $target)) {
                Log::warning('Legacy avatar migration to private disk failed', ['child_id' => $child->id]);
            }
        }
        $disk = Storage::disk('local')->exists($child->avatar)
            ? Storage::disk('local')
            : Storage::disk('public');
        abort_unless($disk->exists($child->avatar), 404);

        // احتواء فعلي كما في وسائط الدروس: رابط رمزي داخل مجلد الصور
        // يشير لخارج القرص لا يُخدم.
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($child->avatar));
        abort_unless(
            $root && $path
                && str_starts_with($path, $root.DIRECTORY_SEPARATOR)
                && is_file($path),
            404,
        );

        // كاش خاص بالمتصفح فقط (setPrivate لا ترويسة خام، انظر
        // LessonMediaController). الرابط مبصوم بمسار الصورة
        // (Child::avatarUrl) فتغييرها يغيّر الرابط فورًا، وETag
        // من وقت/حجم الملف يجعل إعادة التحقق بعد الساعة 304
        // رخيصة بدل إعادة تنزيل الصورة.
        $response = response()->file($path, [
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setMaxAge(0);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->setEtag(dechex((int) filemtime($path)).'-'.dechex((int) filesize($path)));
        $response->isNotModified($request);

        return $response;
    }
}
