<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Badge extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'icon',
        'rule_type',
        'rule_value',
    ];

    /**
     * شرط الحصول على الوسام بلغة واضحة للطفل وولي أمره. تُحفظ في الـ Seeder
     * قيمة رقمية فقط (rule_value: عتبة)، فتُشتق الصياغة هنا من الرمز —
     * مصدر واحد لعرض الشرط في كل مكان (لوحة الطفل خاصة).
     */
    public function conditionText(): string
    {
        return match ($this->code) {
            'first_lesson' => 'أكمل أول درس في مسارك',
            'five_lessons' => 'أكمل 5 دروس',
            'bug_hunter' => 'أصلح خطأً في تحدٍّ من نوع «إصلاح الأخطاء»',
            'bright_star' => 'احصل على 3 نجوم في 5 تحديات مختلفة',
            'level_passer' => 'اجتز اختبار نهاية مستوى (80% فأعلى)',
            'path_graduate' => 'أكمل كل دروس مسارك من مستوى البداية واجتز اختبار نهاية المستوى الأخير',
            default => '',
        };
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Child::class, 'child_badges')->withPivot('earned_at');
    }

    public function childBadges(): HasMany
    {
        return $this->hasMany(ChildBadge::class);
    }
}
