<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlacementAssessmentTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('placementBoundaryProvider')]
    public function test_server_maps_correct_answer_boundaries_to_start_levels(
        int $correctCount,
        int $expectedPosition,
    ): void {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();

        $answers = $this->answersFor($placement, $correctCount);

        $this->actingAs($user)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $answers,
            ])
            ->assertRedirect(route('learn.assessments.show', $placement))
            ->assertSessionHas('assessment_result.start_level_position', $expectedPosition);

        $this->assertSame(
            $expectedPosition,
            $enrollment->fresh()->startLevel->position,
        );
    }

    public static function placementBoundaryProvider(): array
    {
        return [
            'zero answers maps to first level' => [0, 1],
            'three answers maps to first level' => [3, 1],
            'four answers maps to second level' => [4, 2],
            'six answers maps to second level' => [6, 2],
            'seven answers maps to third level' => [7, 3],
            'nine answers maps to third level' => [9, 3],
        ];
    }

    public function test_placement_stores_start_level_once_and_rejects_different_answer_for_same_key(): void
    {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();
        $answers = $this->answersFor($placement, 6);
        $requestKey = (string) Str::uuid();

        $this->actingAs($user)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => $requestKey,
                'answers' => $answers,
            ])
            ->assertRedirect();

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);

        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => $requestKey,
            'answers' => $answers,
        ])
            ->assertRedirect()
            ->assertSessionHas('assessment_result.replayed', true);

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);

        $differentAnswers = $this->answersFor($placement, 9);

        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => $requestKey,
            'answers' => $differentAnswers,
        ])
            ->assertStatus(409);

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);
    }

    /**
     * توثيق السلوك الحالي لإعادة اختبار التحديد (FR-06 لا يحدد قيدًا):
     * كل إعادة تقديم بمفتاح طلب جديد تُحفظ كمحاولة جديدة، لكن مستوى
     * البداية المثبَّت لا يتغير أبدًا — النتيجة تعاد للمستوى القديم.
     * الصفوف تتراكم بلا حد؛ أي قيد على عدد الإعادات يحتاج قرار المشرف
     * الجامعي.
     */
    public function test_placement_retakes_accumulate_attempts_without_changing_start_level(): void
    {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();
        $this->actingAs($user);

        foreach ([6, 9, 0] as $correctCount) {
            $this->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $this->answersFor($placement, $correctCount),
            ])
                ->assertRedirect()
                ->assertSessionHas('assessment_result.start_level_position', 2);
        }

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);
        $this->assertSame(
            3,
            AssessmentAttempt::where('enrollment_id', $enrollment->id)
                ->where('assessment_id', $placement->id)
                ->count(),
        );
    }

    public function test_placement_does_not_reassign_existing_start_level(): void
    {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();
        $levelOne = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail();

        $enrollment->update(['start_level_id' => $levelOne->id]);

        $this->actingAs($user)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $this->answersFor($placement, 9),
            ])
            ->assertRedirect();

        $this->assertSame($levelOne->id, $enrollment->fresh()->start_level_id);
    }

    public function test_old_progress_and_xp_are_preserved_until_placement_unlocks_lessons(): void
    {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();
        $firstLevel = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail();
        $firstLesson = $firstLevel->lessons()->firstOrFail();

        $enrollment->update(['xp_total' => 75]);
        LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $firstLesson->id,
            'completed_at' => now(),
            'xp_awarded' => true,
        ]);

        $this->actingAs($user)
            ->get(route('learn.lessons.show', $firstLesson))
            ->assertForbidden();

        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 3),
        ])
            ->assertRedirect();

        $this->assertSame(75, $enrollment->fresh()->xp_total);
        $this->assertDatabaseHas('lesson_progress', [
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $firstLesson->id,
            'xp_awarded' => true,
        ]);

        $this->get(route('learn.lessons.show', $firstLesson))->assertOk();
    }

    public function test_level_end_assessment_and_direct_lesson_access_require_completed_placement(): void
    {
        [$user, $enrollment, $placement] = $this->createPlacementScenario();
        $levelOne = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail();
        $levelTwo = $enrollment->pathVersion->levels()->where('position', 2)->firstOrFail();
        $levelOneLesson = $levelOne->lessons()->firstOrFail();
        $levelOneEnd = Assessment::create([
            'path_version_id' => $enrollment->path_version_id,
            'level_id' => $levelOne->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $this->actingAs($user)
            ->get(route('learn.lessons.show', $levelOneLesson))
            ->assertForbidden();

        $this->get(route('learn.assessments.show', $levelOneEnd))->assertForbidden();

        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 6),
        ])
            ->assertRedirect();

        $levelOneLessonAfterPlacement = $levelOne->lessons()->firstOrFail();
        $levelTwoLesson = $levelTwo->lessons()->firstOrFail();

        $this->get(route('learn.lessons.show', $levelOneLessonAfterPlacement))->assertForbidden();
        $this->get(route('learn.lessons.show', $levelTwoLesson))->assertOk();
        $this->get(route('learn.assessments.show', $levelOneEnd))->assertForbidden();
    }

    private function createPlacementScenario(): array
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل اختبار',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار الاختبار',
            'slug' => 'placement-test-'.$user->id,
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);

        $levels = [];
        foreach ([1, 2, 3] as $position) {
            $level = Level::create([
                'path_version_id' => $pathVersion->id,
                'title' => 'المستوى '.$position,
                'position' => $position,
            ]);
            Lesson::create([
                'level_id' => $level->id,
                'title' => 'درس '.$position,
                'body' => 'محتوى '.$position,
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => 1,
            ]);
            $levels[] = $level;
        }

        $placement = Assessment::create([
            'path_version_id' => $pathVersion->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
        ]);

        for ($position = 1; $position <= 9; $position++) {
            $question = Question::create([
                'assessment_id' => $placement->id,
                'prompt' => 'سؤال '.$position,
                'position' => $position,
            ]);
            Option::create([
                'question_id' => $question->id,
                'label' => 'الإجابة الصحيحة',
                'is_correct' => true,
                'position' => 1,
            ]);
            Option::create([
                'question_id' => $question->id,
                'label' => 'إجابة خاطئة',
                'is_correct' => false,
                'position' => 2,
            ]);
        }

        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => null,
            'xp_total' => 0,
        ]);

        return [$user, $enrollment, $placement];
    }

    private function answersFor(Assessment $placement, int $correctCount): array
    {
        $answers = [];

        foreach ($placement->questions()->orderBy('position')->get() as $position => $question) {
            $option = $question->options()
                ->where('is_correct', $position < $correctCount)
                ->first();

            if (! $option) {
                $option = $question->options()->where('is_correct', false)->firstOrFail();
            }

            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $option->id);
        }

        return $answers;
    }
}
