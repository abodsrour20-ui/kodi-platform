<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Option;
use App\Models\Pathway;
use App\Models\Question;
use Database\Seeders\AccountSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تغطية منهج المسارات الثلاثة (SRS §2 — المنهج التعليمي، و§8 مبدأ العمل:
 * المساران الآخران كبيانات دون كود جديد).
 *
 * كل مسار: نسخة منشورة واحدة، 3 مستويات، 9 دروس، اختبار تحديد مستوى
 * (9 أسئلة) + اختبار نهاية لكل مستوى (5 أسئلة، النجاح 80%).
 */
class CurriculumSeederCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_three_pathways_have_full_published_curriculum(): void
    {
        $this->seed(AccountSeeder::class);
        $this->seed(CurriculumSeeder::class);

        $this->assertSame(3, Pathway::count());
        $this->assertSame(27, Lesson::count());

        $expectedLevels = [
            '7-9' => ['التسلسل', 'التكرار والعدّ', 'الشرط وتتبُّع الناتج'],
            '10-12' => ['print والمتغيرات', 'if / else', 'for / while'],
            '13-15' => ['قوائم ودوال', 'خوارزميات صغيرة', 'Java: البنية والأنواع'],
        ];

        foreach ($expectedLevels as $ageGroup => $titles) {
            $pathway = Pathway::where('age_group', $ageGroup)->firstOrFail();
            $version = $pathway->publishedVersion()->firstOrFail();
            $this->assertSame(1, $version->version_no);

            $levels = $version->levels()->orderBy('position')->get();
            $this->assertSame($titles, $levels->pluck('title')->all());

            foreach ($levels as $level) {
                $this->assertSame(3, $level->lessons()->count());
                $this->assertSame(3, $level->lessons()->whereHas('challenge')->count());
            }

            $placement = Assessment::where('path_version_id', $version->id)
                ->where('kind', 'placement')->firstOrFail();
            $this->assertSame(9, $placement->questions()->count());

            foreach ($levels as $level) {
                $assessment = Assessment::where('path_version_id', $version->id)
                    ->where('level_id', $level->id)
                    ->where('kind', 'level_end')->firstOrFail();
                $this->assertSame(5, $assessment->questions()->count());
                $this->assertSame(80, $assessment->pass_percent);
            }
        }

        // 3 مسارات × (9 أسئلة تحديد + 3 اختبارات × 5 أسئلة) = 72 سؤالًا، و3 خيارات لكل سؤال.
        $this->assertSame(72, Question::count());
        $this->assertSame(216, Option::count());
        $this->assertSame(27, Challenge::count());
    }

    public function test_code_language_matches_srs_curriculum_table(): void
    {
        $this->seed(CurriculumSeeder::class);

        $lessonsFor = fn (string $ageGroup, ?int $position = null) => Lesson::query()
            ->whereHas('level.pathVersion.pathway', fn ($query) => $query->where('age_group', $ageGroup))
            ->when($position !== null, fn ($query) => $query->whereHas('level', fn ($q) => $q->where('position', $position)))
            ->pluck('code_language')
            ->all();

        // 7–9 بلا لغة (بصرية).
        $this->assertNotEmpty($lessonsFor('7-9'));
        $this->assertSame(['none'], array_values(array_unique($lessonsFor('7-9'))));

        // 10–12 Python كاملًا.
        $this->assertSame(['python'], array_values(array_unique($lessonsFor('10-12'))));

        // 13–15: المستويان الأول والثاني Python، والثالث Java.
        $this->assertSame(['python'], array_values(array_unique($lessonsFor('13-15', 1))));
        $this->assertSame(['python'], array_values(array_unique($lessonsFor('13-15', 2))));
        $this->assertSame(['java'], array_values(array_unique($lessonsFor('13-15', 3))));
    }

    public function test_rerunning_seeder_keeps_all_three_pathways_stable(): void
    {
        $this->seed(CurriculumSeeder::class);

        $counts = [
            'pathways' => Pathway::count(),
            'levels' => Level::count(),
            'lessons' => Lesson::count(),
            'assessments' => Assessment::count(),
            'questions' => Question::count(),
            'options' => Option::count(),
            'challenges' => Challenge::count(),
        ];

        $this->seed(CurriculumSeeder::class);

        $this->assertSame($counts['pathways'], Pathway::count());
        $this->assertSame($counts['levels'], Level::count());
        $this->assertSame($counts['lessons'], Lesson::count());
        $this->assertSame($counts['assessments'], Assessment::count());
        $this->assertSame($counts['questions'], Question::count());
        $this->assertSame($counts['options'], Option::count());
        $this->assertSame($counts['challenges'], Challenge::count());
    }
}
