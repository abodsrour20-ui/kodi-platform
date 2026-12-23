<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class LessonMedia extends Model
{
    use HasFactory;

    /**
     * امتدادات ملفات الفيديو التي يستطيع المتصفح تشغيلها مباشرة
     * في عنصر <video> (FR-08).
     */
    public const PLAYABLE_VIDEO_EXTENSIONS = ['mp4', 'webm', 'ogv'];

    protected $fillable = [
        'lesson_id',
        'kind',
        'storage_key',
        'duration_seconds',
        'alt_text',
        'position',
    ];

    public function lesson(): BelongsTo
    {
        // withTrashed حتى لا تنكسر سياسة الوسائط بـ TypeError عند أرشفة
        // الدرس؛ السياسة نفسها ترفض عرض وسائط درس مؤرشف.
        return $this->belongsTo(Lesson::class)->withTrashed();
    }

    /**
     * رابط خارجي http/https فعلًا. مخطط URL غير حساس لحالة
     * الأحرف، وقاعدة التحقق تقبل HTTPS؛ المقارنة الصارمة
     * بالأحرف الصغيرة كانت تحفظ الرابط ثم تكسر عرضه.
     */
    public function isExternalHttpUrl(): bool
    {
        if (! $this->storage_key || ! filter_var($this->storage_key, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = parse_url($this->storage_key, PHP_URL_SCHEME);

        return is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    /**
     * مصدر <video> القابل للتشغيل الفعلي، أو null إن لم يوجد.
     *
     * - رابط خارجي لملف فيديو مباشر (mp4/webm/ogv): يُستخدم كما هو،
     *   فالمتصفح يشغّله دون حاجة لوسيط.
     * - مسار ملف محلي: يُعرض عبر مسار media.show المحمي بالصلاحيات،
     *   بشرط وجود الملف فعلًا على القرص.
     * - أي رابط آخر (مثل يوتيوب) ليس ملف فيديو مباشرًا، فيُعرض
     *   كرابط خارجي كما كان، دون مشغّل وهمي أو تقدّم مختلَق.
     * يُشترط duration_seconds > 0 لأن خادم التتبع يرفض غير ذلك.
     */
    public function playableVideoSrc(): ?string
    {
        if ($this->kind !== 'video' || ! $this->storage_key) {
            return null;
        }

        if (($this->duration_seconds ?? 0) <= 0) {
            return null;
        }

        $extension = strtolower(pathinfo(parse_url($this->storage_key, PHP_URL_PATH) ?? $this->storage_key, PATHINFO_EXTENSION));

        if (! in_array($extension, self::PLAYABLE_VIDEO_EXTENSIONS, true)) {
            return null;
        }

        if (filter_var($this->storage_key, FILTER_VALIDATE_URL)) {
            // http/https فقط كما في media.show: روابط file/ftp لا تُعرض
            // مصدرًا للمشغّل حتى لو وصلت لقاعدة البيانات بأي طريق.
            // وعلى موقع https يحجب المتصفح فيديو http (محتوى مختلط)
            // فيستحيل إكمال الدرس؛ يُعامل كرابط خارجي بلا شرط فيديو.
            $appScheme = strtolower((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));
            $mediaScheme = strtolower((string) parse_url($this->storage_key, PHP_URL_SCHEME));
            if ($appScheme === 'https' && $mediaScheme === 'http') {
                return null;
            }

            return $this->isExternalHttpUrl() ? $this->storage_key : null;
        }

        // احتواء mediaShowUrl نفسه: symlink داخل القرص يشير
        // لخارجها لا يعرض مشغّلًا ميتًا (media.show يرفضه 404).
        return $this->mediaShowUrl();
    }

    /**
     * مصدر <img> للوسائط من نوع صورة، أو null إن لم توجد صورة فعلية.
     *
     * - رابط خارجي مباشر: يُستخدم كما هو.
     * - ملف محلي: عبر مسار media.show المحمي بالصلاحيات، بشرط وجود
     *   الملف فعلًا على القرص (المفاتيح الوهمية من الزرع لا تعرض
     *   صورة مكسورة — يبقى رابطها النصي كما كان).
     */
    public function imageSrc(): ?string
    {
        if ($this->kind !== 'image' || ! $this->storage_key) {
            return null;
        }

        if (filter_var($this->storage_key, FILTER_VALIDATE_URL)) {
            return $this->externalHttpSrc();
        }

        return $this->mediaShowUrl();
    }

    /**
     * مصدر <track kind="captions"> من وسيط الترجمة النصية، أو null.
     * رابط خارجي http/https يُستخدم كما هو (قد يمنعه CORS في المتصفح
     * عندها يتجاهله المشغّل دون كسر)، وملف محلي موجود يُعرض عبر
     * media.show المحمي — نفس شروط mediaShowUrl بالضبط.
     */
    public function captionSrc(): ?string
    {
        if ($this->kind !== 'caption' || ! $this->storage_key) {
            return null;
        }

        if (filter_var($this->storage_key, FILTER_VALIDATE_URL)) {
            return $this->externalHttpSrc();
        }

        return $this->mediaShowUrl();
    }

    /**
     * رابط خارجي قابل للعرض فعلًا: http/https فقط، وعلى موقع
     * https يُحجب http كمختلط (صورة/ترجمة) فلا يُعرض مكسورًا.
     */
    private function externalHttpSrc(): ?string
    {
        if (! $this->isExternalHttpUrl()) {
            return null;
        }
        $appScheme = strtolower((string) parse_url((string) config('app.url'), PHP_URL_SCHEME));
        $mediaScheme = strtolower((string) parse_url($this->storage_key, PHP_URL_SCHEME));

        return $appScheme === 'https' && $mediaScheme === 'http' ? null : $this->storage_key;
    }

    /**
     * رابط media.show للوسائط التي يمكن عرضها فعلًا عبره، أو null إن كان
     * سيعيد 404 (مفتاح وهمي، مسار غير آمن، أو ملف غير موجود).
     * يعكس بالضبط شروط LessonMediaController::show — فأي رابط يُعرض
     * في الواجهة مضمون ألا يكون ميتًا.
     */
    /**
     * رابط media.show ببصمة نسخة: الرابط الثابت مع كاش ساعة كان
     * يعرض الوسيط القديم بعد استبداله. البصمة من مفتاح التخزين
     * وupdated_at فتتغير عند أي استبدال/تعديل مسجَّل.
     */
    private function versionedMediaUrl(): string
    {
        return route('media.show', [
            $this,
            'v' => substr(hash(
                'sha256',
                $this->storage_key.'|'.($this->updated_at?->timestamp ?? 0),
            ), 0, 12),
        ]);
    }

    public function mediaShowUrl(): ?string
    {
        if (! $this->storage_key) {
            return null;
        }

        if (filter_var($this->storage_key, FILTER_VALIDATE_URL)) {
            return $this->isExternalHttpUrl() ? $this->versionedMediaUrl() : null;
        }

        if (str_starts_with($this->storage_key, '/')
            || preg_match('/(^|[\\\\\\/])\.\.([\\\\\\/]|$)/', $this->storage_key)) {
            return null;
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($this->storage_key));

        return $root && $path
            && str_starts_with($path, $root.DIRECTORY_SEPARATOR)
            && is_file($path)
            ? $this->versionedMediaUrl()
            : null;
    }
}
