<?php

namespace App\Models;

use App\Observers\ChildObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * التطبيق العملي 7: تسجيل الـObserver على الموديل نفسه بسمة
 * ObservedBy (الطريقة القياسية في Laravel 12) حتى يبقى الربط
 * ظاهرًا بجانب الموديل ولا يضيع في مزوّد خدمة بعيد.
 */
#[ObservedBy(ChildObserver::class)]
class Child extends Model
{
    use HasFactory;

    /** الصور الرمزية الجاهزة المسموحة (ملفات موجودة في public/images). */
    public const PRESET_AVATARS = ['avatar-1.png', 'avatar-2.png', 'avatar-3.png'];

    public const DEFAULT_AVATAR = 'avatar-1.png';

    protected $fillable = [
        'child_user_id',
        'parent_user_id',
        'display_name',
        'age_group',
        'avatar',
    ];

    /**
     * رابط الصورة الرمزية للعرض: جاهزة من public/images، أو مرفوعة
     * عبر مسار محمي بالصلاحيات، أو الافتراضية الموجودة فعلًا عند أي
     * قيمة غير صالحة قديمة (مسار متسلل/رابط خارجي/ملف مفقود).
     */
    public function avatarUrl(): string
    {
        $avatar = (string) $this->avatar;

        if (in_array($avatar, self::PRESET_AVATARS, true)) {
            return asset('images/'.$avatar);
        }

        // المرفوعة على القرص الخاص، مع توافق رجعي لملفات قديمة
        // على القرص العام قبل النقل — العرض دائمًا عبر المسار المحمي.
        // بصمة المسار في الرابط: الرابط الثابت مع كاش ساعة كان
        // يعرض الصورة القديمة بعد تغييرها؛ كل رفع باسم عشوائي
        // جديد فيتغير الرابط فورًا ويبقى الكاش آمنًا.
        if (preg_match('#^uploads/avatars/[A-Za-z0-9-]+\.(jpg|jpeg|png|webp)$#', $avatar)
            && (Storage::disk('local')->exists($avatar)
                || Storage::disk('public')->exists($avatar))) {
            return route('children.avatar', [
                $this,
                'v' => substr(hash('sha256', $avatar), 0, 12),
            ]);
        }

        return asset('images/'.self::DEFAULT_AVATAR);
    }

    public function hasUploadedAvatar(): bool
    {
        return is_string($this->avatar)
            && preg_match('#^uploads/avatars/[A-Za-z0-9-]+\.(jpg|jpeg|png|webp)$#', $this->avatar) === 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'child_user_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class);
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'child_badges')->withPivot('earned_at');
    }

    public function childBadges(): HasMany
    {
        return $this->hasMany(ChildBadge::class);
    }
}
