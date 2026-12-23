<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Challenge extends Model
{
    use HasFactory;

    protected $fillable = [
        'lesson_id',
        'kind',
        'prompt',
        'hint',
        'config',
        'grading_key',
    ];

    protected $hidden = [
        'grading_key',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'grading_key' => 'array',
        ];
    }

    public function lesson(): BelongsTo
    {
        // withTrashed: تحدّي درس مؤرشف يجب أن يعرض درسه في لوحة المدير
        // (قائمة/عرض/تعديل/حذف) بدل null يكسر الصفحات. وصول الطفل
        // للتحدي محمي بسياسة الدرس التي ترفض الدرس المؤرشف صراحة.
        return $this->belongsTo(Lesson::class)->withTrashed();
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ChallengeAttempt::class);
    }
}
