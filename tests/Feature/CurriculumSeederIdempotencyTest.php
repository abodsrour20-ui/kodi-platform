<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use Database\Seeders\AccountSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurriculumSeederIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_rerunning_seeder_preserves_hero_progress_and_option_ids(): void
    {
        $this->seed(AccountSeeder::class);
        $this->seed(CurriculumSeeder::class);

        $enrollment = Enrollment::whereHas(
            'child.user',
            fn ($query) => $query->where('username', 'hero10'),
        )->firstOrFail();
        $level2 = $enrollment->pathVersion->levels()->where('position', 2)->firstOrFail();
        $enrollment->forceFill([
            'start_level_id' => $level2->id,
            'xp_total' => 50,
        ])->save();

        $optionIds = Option::orderBy('id')->pluck('id')->all();
        $counts = [
            'lessons' => Lesson::count(),
            'questions' => Question::count(),
            'options' => Option::count(),
        ];

        $this->seed(CurriculumSeeder::class);

        $fresh = $enrollment->fresh();
        $this->assertSame($level2->id, $fresh->start_level_id);
        $this->assertSame(50, $fresh->xp_total);
        $this->assertSame($optionIds, Option::orderBy('id')->pluck('id')->all());
        $this->assertSame($counts['lessons'], Lesson::count());
        $this->assertSame($counts['questions'], Question::count());
        $this->assertSame($counts['options'], Option::count());
    }

    /**
     * بعد نشر v2 وأرشفة v1، إعادة زرع المنهج يجب ألا تعيد
     * نشر v1 (قيد فريد) ولا تغيّر حالة أي نسخة.
     */
    public function test_rerunning_seeder_after_publishing_v2_keeps_v1_archived(): void
    {
        $this->seed(CurriculumSeeder::class);

        $pathway = Pathway::where('age_group', '7-9')->firstOrFail();
        $v1 = $pathway->versions()->where('version_no', 1)->firstOrFail();
        $v1->forceFill(['status' => 'archived'])->save();
        $v2 = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 2,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->seed(CurriculumSeeder::class);

        $this->assertSame('archived', $v1->fresh()->status);
        $this->assertSame('published', $v2->fresh()->status);
        $this->assertSame(1, $pathway->versions()->where('status', 'published')->count());
    }
}
