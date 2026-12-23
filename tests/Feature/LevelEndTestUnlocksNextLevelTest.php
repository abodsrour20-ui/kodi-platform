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
use App\Services\GamificationService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * تحقق FR-14 (T-05): «النجاح يفتح المستوى التالي» — 3 من 5 تبقي التالي
 * مقفلًا، و4 من 5 تفتحه. وBR-06 (T-06): «المسار مكتمل» يتطلب نجاح
 * آخر اختبار؛ اكتمال الدروس وحده (حتى 100%) يبقي المسار بانتظار الاختبار.
 * وأخيرًا FR-10: التلميح الاختياري يظهر في واجهة التحدي.
 */
class LevelEndTestUnlocksNextLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_failing_level_end_test_keeps_next_level_locked(): void
    {
        [$user, $enrollment, $lessons, $assessments] = $this->createScenario();
        $this->actingAs($user);

        $this->completeLesson($enrollment, $lessons['level1_lesson1']);
        $this->completeLesson($enrollment, $lessons['level1_lesson2']);

        // اكتمال دروس المستوى يفتح اختبار نهايته (FR-12) لكن لا يفتح المستوى التالي (FR-14).
        $this->get(route('learn.assessments.show', $assessments['level1_end']))->assertOk();
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))->assertForbidden();

        // 3 من 5 = رسوب (60% < 80%): التالي يبقى مقفلًا (T-05).
        $this->submitAssessment($assessments['level1_end'], 3)
            ->assertSessionHas('assessment_result.passed', false);
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))->assertForbidden();
    }

    public function test_passing_level_end_test_opens_next_level(): void
    {
        [$user, $enrollment, $lessons, $assessments] = $this->createScenario();
        $this->actingAs($user);

        $this->completeLesson($enrollment, $lessons['level1_lesson1']);
        $this->completeLesson($enrollment, $lessons['level1_lesson2']);

        // 4 من 5 = نجاح (80%): يفتح المستوى التالي (T-05 / FR-14).
        $this->submitAssessment($assessments['level1_end'], 4)
            ->assertSessionHas('assessment_result.passed', true);
        $this->get(route('learn.lessons.show', $lessons['level2_lesson1']))->assertOk();

        // المستوى الثالث ما زال مقفلًا حتى اجتياز اختبار المستوى الثاني.
        $this->get(route('learn.lessons.show', $lessons['level3_lesson1']))->assertForbidden();
    }

    public function test_path_completion_requires_last_level_test_pass(): void
    {
        [$user, $enrollment, $lessons, $assessments] = $this->createScenario();
        $this->actingAs($user);
        $gamification = app(GamificationService::class);

        // إكمال كل الدروس عبر الخدمة نفسها (الشروط الثلاثة محققة) مع اجتياز
        // اختباري المستويين الأول والثاني لفتح المستويات التالية.
        $this->completeLessonViaService($gamification, $enrollment, $lessons['level1_lesson1']);
        $this->completeLessonViaService($gamification, $enrollment, $lessons['level1_lesson2']);
        $this->submitAssessment($assessments['level1_end'], 5);
        $this->completeLessonViaService($gamification, $enrollment, $lessons['level2_lesson1']);
        $this->submitAssessment($assessments['level2_end'], 5);
        $this->completeLessonViaService($gamification, $enrollment, $lessons['level3_lesson1']);

        // كل الدروس مكتملة (100%) لكن المسار ما زال بانتظار الاختبار الأخير (T-06).
        $this->assertNull($enrollment->fresh()->completed_at);

        // اجتياز اختبار المستوى الأخير يكمل المسار (FR-14 / BR-06).
        $this->submitAssessment($assessments['level3_end'], 5)
            ->assertSessionHas('assessment_result.passed', true);
        $this->assertNotNull($enrollment->fresh()->completed_at);

        // إعادة اجتياز الاختبار لا تغيّر تاريخ الإكمال (يُسجَّل مرة واحدة).
        $firstCompletedAt = $enrollment->fresh()->completed_at;
        $this->submitAssessment($assessments['level3_end'], 5);
        $this->assertEquals($firstCompletedAt, $enrollment->fresh()->completed_at);
    }

    public function test_challenge_hint_renders_on_lesson_page(): void
    {
        $this->seed(AccountSeeder::class);
        $this->seed(CurriculumSeeder::class);

        $user = User::where('username', 'hero10')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        $enrollment = Enrollment::whereHas('child.user', fn ($query) => $query->where('username', 'hero10'))
            ->firstOrFail();
        $levelOne = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail();
        $enrollment->update(['start_level_id' => $levelOne->id]);
        $lesson = Lesson::where('level_id', $levelOne->id)->orderBy('position')->firstOrFail();

        $this->actingAs($user)
            ->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('عرض تلميح')
            ->assertSee('النص بين علامتي التنصيص يُطبع كما هو.');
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

    private function completeLessonViaService(GamificationService $gamification, Enrollment $enrollment, Lesson $lesson): void
    {
        LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'video_done_at' => now(),
            'read_at' => now(),
            'activity_tried_at' => now(),
            'xp_awarded' => false,
        ]);

        $progress = $gamification->tryCompleteLesson($enrollment->fresh(), $lesson);
        $this->assertNotNull($progress?->completed_at);
    }

    private function submitAssessment(Assessment $assessment, int $correctCount): TestResponse
    {
        $answers = [];
        $questions = $assessment->questions()->with('options')->orderBy('position')->get();

        foreach ($questions as $index => $question) {
            $option = $index < $correctCount
                ? $question->options->firstWhere('is_correct', true)
                : $question->options->firstWhere('is_correct', false);
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($assessment->id, $question->id, $option->id);
        }

        return $this->post(route('learn.assessments.attempts.store', $assessment), [
            'request_key' => (string) Str::uuid(),
            'answers' => $answers,
        ])->assertRedirect();
    }

    /**
     * @return array{0: User, 1: Enrollment, 2: array<string, Lesson>, 3: array<string, Assessment>}
     */
    private function createScenario(): array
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
            'slug' => 'level-end-test-'.$user->id,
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

            $assessment = Assessment::create([
                'path_version_id' => $pathVersion->id,
                'level_id' => $level->id,
                'kind' => 'level_end',
                'pass_percent' => 80,
            ]);
            $assessments['level'.$position.'_end'] = $assessment;

            for ($q = 1; $q <= 5; $q++) {
                $question = Question::create([
                    'assessment_id' => $assessment->id,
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
