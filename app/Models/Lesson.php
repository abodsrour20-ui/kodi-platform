<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lesson extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'level_id',
        'title',
        'body',
        'code_language',
        'reward_xp',
        'position',
    ];

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(LessonMedia::class)->orderBy('position');
    }

    public function challenge(): HasOne
    {
        return $this->hasOne(Challenge::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /**
     * فيديو يوتيوب التعليمي المرتبط بهذا الدرس (رابط فقط، لا تضمين).
     *
     * يُحل المفتاح `slug المسار:رقم المستوى:رقم الدرس` من علاقات
     * الدرس (level ← pathVersion ← pathway) عبر config/kodi_videos.php.
     * يُرجع null إن لم يوجد فيديو مرتبط — دون أي تأثير على منطق
     * إكمال الدرس (90% فيديو + قراءة + تحدٍّ).
     */
    public function youtubeVideo(): ?array
    {
        $level = $this->level;
        $pathway = $level?->pathVersion?->pathway;

        if (! $level || ! $pathway) {
            return null;
        }

        return self::youtubeEntryFor($pathway->slug, (int) $level->position, (int) $this->position, (string) $this->title);
    }

    /**
     * فيديو موضع معين بشرط تطابق عنوان الدرس مع عنوان الإعداد
     * (بعد تجريد التشكيل): نشر منهج جديد بعناوين مختلفة في
     * المواضع نفسها كان يلصق فيديوهات المنهج الأول بدروس خاطئة.
     */
    public static function youtubeEntryFor(string $slug, int $levelPosition, int $lessonPosition, string $lessonTitle): ?array
    {
        $key = $slug.':'.$levelPosition.':'.$lessonPosition;
        $entry = config('kodi_videos.'.$key);

        if (! is_array($entry) || empty($entry['id'])
            || self::normalizeTitle((string) ($entry['lesson'] ?? '')) !== self::normalizeTitle($lessonTitle)) {
            return null;
        }

        return array_merge($entry, [
            'key' => $key,
            'url' => 'https://www.youtube.com/watch?v='.$entry['id'],
        ]);
    }

    private static function normalizeTitle(string $title): string
    {
        $title = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $title) ?? $title;

        return preg_replace('/\s+/u', ' ', trim($title)) ?? trim($title);
    }
}
