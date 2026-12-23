<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonProgress extends Model
{
    use HasFactory;

    // microseconds لمرساة مشاهدة الفيديو: بلا كسور الثانية كان
    // اقتطاع المرساة يمنح زمنًا وهميًا مع كل طلب متتالٍ.
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'enrollment_id',
        'lesson_id',
        'played_ranges',
        'video_watch_anchor_at',
        'video_done_at',
        'read_at',
        'activity_tried_at',
        'completed_at',
        'xp_awarded',
    ];

    protected function casts(): array
    {
        return [
            'played_ranges' => 'array',
            'video_watch_anchor_at' => 'datetime',
            'video_done_at' => 'datetime',
            'read_at' => 'datetime',
            'activity_tried_at' => 'datetime',
            'completed_at' => 'datetime',
            'xp_awarded' => 'boolean',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class)->withTrashed();
    }
}
