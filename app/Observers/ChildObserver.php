<?php

namespace App\Observers;

use App\Models\Child;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * التطبيق العملي 7: Model Observer لحذف الملفات التابعة تلقائيًا.
 *
 * منطق حذف ملف الأفاتار المرفوع يعيش هنا لا في الـController، فيعمل
 * عند أي حذف أو تحديث عبر أحداث الموديل (صفحة أخرى، أمر Artisan،
 * API، أو حذف مباشر من الموديل)، فلا يبقى ملف يتيم عالق على السيرفر
 * إذا نسي أي مسار جديد كتابة كود الحذف بنفسه. الحذف/التحديث
 * الجماعي عبر Query Builder يتجاوز أحداث Eloquent بطبيعته،
 * فيحتاج تنظيفًا صريحًا إن استُخدم يومًا.
 */
class ChildObserver
{
    /**
     * بعد نجاح التحديث: إذا تغيّر الأفاتار يُحذف الملف القديم.
     * اخترنا updated لا updating لأن الحذف قبل نجاح الحفظ قد يمسح
     * الملف بينما قاعدة البيانات ما زالت تشير إليه عند فشل الحفظ.
     */
    public function updated(Child $child): void
    {
        if (! $child->wasChanged('avatar')) {
            return;
        }

        $previousAvatar = $child->getOriginal('avatar');
        if (! is_string($previousAvatar) || $previousAvatar === $child->avatar) {
            return;
        }

        $this->deleteAfterCommit($child, $previousAvatar);
    }

    /**
     * بعد حذف سجل الطفل: يُحذف ملف أفاتاره المرفوع تلقائيًا.
     * اخترنا deleted لا deleting للسبب نفسه: لا نمسح الملف إلا
     * بعد أن ينجح حذف السجل فعلًا.
     */
    public function deleted(Child $child): void
    {
        // حذف ناعم (إن أُضيف مستقبلًا) لا يحذف الملف، لأن السجل
        // قابل للاسترجاع؛ الحذف النهائي وحده يمسح الملف.
        if (method_exists($child, 'isForceDeleting') && ! $child->isForceDeleting()) {
            return;
        }

        if (is_string($child->avatar)) {
            $this->deleteAfterCommit($child, $child->avatar);
        }
    }

    /** الحذف النهائي بعد حذف ناعم (إن وجد مستقبلًا) يمسح الملف. */
    public function forceDeleted(Child $child): void
    {
        if (is_string($child->avatar)) {
            $this->deleteAfterCommit($child, $child->avatar);
        }
    }

    /**
     * الحذف بعد تأكيد المعاملة إن وجدت: تحديث الطفل يتم داخل
     * معاملة، فلو تراجعت (rollback) بعد حذف الملف لبقي السجل
     * يشير لملف ممسوح. خارج المعاملة يُحذف فورًا.
     */
    private function deleteAfterCommit(Child $child, string $path): void
    {
        $connection = $child->getConnection();
        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit(fn () => self::deleteUploadedAvatarFile($path));

            return;
        }

        self::deleteUploadedAvatarFile($path);
    }

    /**
     * حذف ملف أفاتار مرفوع فقط (uploads/avatars/...) من القرص
     * الخاص، ومن العام للمسارات القديمة قبل النقل. الصور الجاهزة
     * (preset) ملفات مشتركة في public/images ولا تُمس أبدًا، وأي
     * مسار لا يطابق نمط الرفع يُرفض. لا يُحذف ملف ما زال أي سجل
     * يشير إليه وقت التنفيذ. فشل الحذف يُسجَّل تحذيرًا ولا يكسر العملية.
     */
    public static function deleteUploadedAvatarFile(?string $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        $probe = new Child(['avatar' => $path]);
        if (! $probe->hasUploadedAvatar()) {
            return;
        }

        try {
            // الفحص شاملًا الطفل نفسه: الحذف يجري بعد تأكيد المعاملة،
            // وقد يكون السجل عاد لاستخدام المسار نفسه داخلها
            // (A→B→A) أو أُعيد إنشاؤه به، فلا نمسح ملفًا حيًا.
            $stillUsed = Child::query()->where('avatar', $path)->exists();
            if ($stillUsed) {
                return;
            }

            Storage::disk('local')->delete($path);
            Storage::disk('public')->delete($path);
        } catch (Throwable $e) {
            Log::warning('Uploaded avatar file deletion failed', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
