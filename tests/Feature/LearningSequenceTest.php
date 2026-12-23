<?php

namespace Tests\Feature;

use App\Models\Assessment;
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
use Tests\TestCase;

/**
 * تجاوز التسلسل التعليمي عبر URL مباشر.
 *
 * القاعدة (BR-05 / FR-12 / FR-14 / T-05): لا يُفتح الدرس قبل إكمال كل
 * الدروس السابقة له من مستوى البداية، ولا يُفتح اختبار نهاية المستوى قبل
 * إكمال كل دروسه، ولا يُفتح درس مستوى لاحق قبل اجتياز اختبار نهاية
 * المستوى السابق (3 من 5 تبقي التالي مقفلًا، و4 من 5 تفتحه).
 */
class LearningSequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_child_cannot_open_locked_lesson_or_level_end_assessment_by_direct_url(): void
    {
        [$user, $enrollment, $lessons, $assessments] = $this->createSequenceScenario();

        $this->actingAs($user);

        // بلا أي إكمال: الدرس الثاني من المستوى الأول مقفل.
        $this->get(route('learn.lessons.show', $lessons['level1_lesson2']))
            ->assertForbidden();
        // درس المستوى الثاني مقفل (دروس المستوى الأول غير مكتملة).
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))
            ->assertForbidden();
        // اختبار نهاية المستوى الأول مقفل (عرضًا وتقديمًا).
        $this->get(route('learn.assessments.show', $assessments['level1_end']))
            ->assertForbidden();
        $this->post(route('learn.assessments.attempts.store', $assessments['level1_end']), [
            'request_key' => (string) Str::uuid(),
            'answers' => [],
        ])->assertForbidden();

        // إكمال الدرس الأول يفتح الثاني فقط.
        $this->completeLesson($enrollment, $lessons['level1_lesson1']);
        $this->get(route('learn.lessons.show', $lessons['level1_lesson2']))
            ->assertOk();
        $this->get(route('learn.assessments.show', $assessments['level1_end']))
            ->assertForbidden();
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))
            ->assertForbidden();

        // إكمال الدرس الثاني يفتح اختبار نهاية المستوى فقط؛ درس المستوى
        // التالي يبقى مقفلًا حتى اجتياز الاختبار (FR-14 / T-05).
        $this->completeLesson($enrollment, $lessons['level1_lesson2']);
        $this->get(route('learn.assessments.show', $assessments['level1_end']))
            ->assertOk();
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))
            ->assertForbidden();

        // النجاح (4 من 5) يفتح درس المستوى التالي.
        $this->submitAssessment($assessments['level1_end'], 4);
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))
            ->assertOk();
    }

    public function test_level_end_assessment_stays_locked_until_all_its_level_lessons_are_done(): void
    {
        [$user, $enrollment, $lessons, $assessments] = $this->createSequenceScenario();

        $this->actingAs($user);
        $this->completeLesson($enrollment, $lessons['level1_lesson1']);
        $this->completeLesson($enrollment, $lessons['level1_lesson2']);
        $this->submitAssessment($assessments['level1_end'], 4);

        // دروس المستوى الثاني غير مكتملة: اختبار نهايته مقفل رغم فتح درسه.
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))
            ->assertOk();
        $this->get(route('learn.assessments.show', $assessments['level2_end']))
            ->assertForbidden();

        $this->completeLesson($enrollment, $lessons['level2_lesson1']);
        $this->get(route('learn.assessments.show', $assessments['level2_end']))
            ->assertOk();
    }

    private function submitAssessment(Assessment $assessment, int $correctCount): void
    {
        $answers = [];
        $questions = $assessment->questions()->with('options')->orderBy('position')->get();

        foreach ($questions as $index => $question) {
            $option = $index < $correctCount
                ? $question->options->firstWhere('is_correct', true)
                : $question->options->firstWhere('is_correct', false);
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($assessment->id, $question->id, $option->id);
        }

        $this->post(route('learn.assessments.attempts.store', $assessment), [
            'request_key' => (string) Str::uuid(),
            'answers' => $answers,
        ])->assertRedirect();
    }

    private function completeLesson(Enrollment $enrollment, Lesson $lesson): void
    {
        LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'completed_at' => now(),
            'xp_awarded' => true,
        ]);
    }

    /**
     * @return array{0: User, 1: Enrollment, 2: array<string, Lesson>, 3: array<string, Assessment>}
     */
    private function createSequenceScenario(): array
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
            'slug' => 'sequence-test-'.$user->id,
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);

        $lessons = [];
        $assessments = [];
        foreach ([1, 2, 3] as $position) {
            $level = Level::create([
                'path_version_id' => $pathVersion->id,
                'title' => 'المستوى '.$position,
                'position' => $position,
            ]);

            $lessonCount = $position === 1 ? 2 : 1;
            for ($lessonPosition = 1; $lessonPosition <= $lessonCount; $lessonPosition++) {
                $lesson = Lesson::create([
                    'level_id' => $level->id,
                    'title' => 'درس '.$position.'-'.$lessonPosition,
                    'body' => 'محتوى '.$position.'-'.$lessonPosition,
                    'code_language' => 'python',
                    'reward_xp' => 10,
                    'position' => $lessonPosition,
                ]);
                $key = $position === 1
                    ? 'level1_lesson'.$lessonPosition
                    : 'level'.$position.'_lesson1';
                $lessons[$key] = $lesson;
            }

            $assessments['level'.$position.'_end'] = Assessment::create([
                'path_version_id' => $pathVersion->id,
                'level_id' => $level->id,
                'kind' => 'level_end',
                'pass_percent' => 80,
            ]);

            for ($q = 1; $q <= 5; $q++) {
                $question = Question::create([
                    'assessment_id' => $assessments['level'.$position.'_end']->id,
                    'prompt' => 'سؤال '.$position.'-'.$q,
                    'position' => $q,
                ]);
                Option::create(['question_id' => $question->id, 'label' => 'صحيح', 'is_correct' => true, 'position' => 1]);
                Option::create(['question_id' => $question->id, 'label' => 'خاطئ أ', 'is_correct' => false, 'position' => 2]);
                Option::create(['question_id' => $question->id, 'label' => 'خاطئ ب', 'is_correct' => false, 'position' => 3]);
            }
        }

        $levelOne = Level::where('path_version_id', $pathVersion->id)
            ->where('position', 1)
            ->firstOrFail();

        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $levelOne->id,
            'xp_total' => 0,
        ]);

        return [$user, $enrollment, $lessons, $assessments];
    }
}
