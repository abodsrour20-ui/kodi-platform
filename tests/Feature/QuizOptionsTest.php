<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_quiz_accepts_two_options_with_one_correct(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $draft->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
            'questions' => [[
                'prompt' => 'سؤال بخيارين',
                'options' => ['الأول', 'الثاني', ''],
                'correct' => 1,
            ]],
        ])->assertRedirect();

        $quiz = Assessment::firstOrFail();
        $question = $quiz->questions()->firstOrFail();
        $this->assertCount(2, $question->options);
        $this->assertSame(1, $question->options()->where('is_correct', true)->count());
        $this->assertSame('الثاني', $question->options()->where('is_correct', true)->first()->label);
    }

    public function test_quiz_rejects_single_option_and_correct_pointing_at_empty_option(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $draft->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
            'questions' => [[
                'prompt' => 'سؤال بخيار واحد',
                'options' => ['الأول', '', ''],
                'correct' => 0,
            ]],
        ])->assertSessionHasErrors('questions');

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $draft->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
            'questions' => [[
                'prompt' => 'سؤال بإجابة فارغة',
                'options' => ['الأول', 'الثاني', ''],
                'correct' => 2,
            ]],
        ])->assertSessionHasErrors('questions');

        $this->assertSame(0, Assessment::count());
    }

    private function createVersion(string $status): array
    {
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار 10-12',
            'slug' => 'path-1012-'.uniqid(),
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => $status,
        ]);

        return [$pathway, $version];
    }
}
