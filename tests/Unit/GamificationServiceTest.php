<?php

namespace Tests\Unit;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Child;
use App\Models\ChildBadge;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Services\GamificationService;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * اختبارات وحدوية لمنطق التحفيز: XP الدروس، نجوم التحديات،
 * أوسمة الإنجاز، ومكافأة اجتياز الاختبار — بلا HTTP.
 */
class GamificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private GamificationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        (new BadgeSeeder)->run();
        $this->service = new GamificationService;
    }

    public function test_complete_lesson_awards_lesson_xp_exactly_once(): void
    {
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();

        $first = $enrollment->fresh();
        $this->service->completeLesson($first, $lesson);
        $first->save();

        $second = $enrollment->fresh();
        $this->service->completeLesson($second, $lesson);
        $second->save();

        $this->assertSame(10, $enrollment->fresh()->xp_total);
        $this->assertNotNull(LessonProgress::first()->completed_at);
        $this->assertTrue(LessonProgress::first()->xp_awarded);
    }

    public function test_complete_lesson_awards_first_lesson_badge(): void
    {
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();

        $this->service->completeLesson($enrollment, $lesson);

        $this->assertTrue($this->hasBadge($enrollment, 'first_lesson'));
    }

    public function test_completing_five_lessons_awards_five_lessons_badge(): void
    {
        [$enrollment, $firstLesson, $level] = $this->makeEnrollmentWithLesson();
        $lessons = [$firstLesson];
        for ($i = 2; $i <= 5; $i++) {
            $lessons[] = $this->lessonFor($level, $i);
        }

        foreach ($lessons as $index => $lesson) {
            $fresh = $enrollment->fresh();
            $this->service->completeLesson($fresh, $lesson);
            $fresh->save();
            $this->assertSame($index === 4, $this->hasBadge($fresh->fresh(), 'five_lessons'));
        }

        $this->assertTrue($this->hasBadge($enrollment->fresh(), 'five_lessons'));
    }

    public function test_assessment_pass_awards_30xp_only_on_first_pass(): void
    {
        [$enrollment, , $level] = $this->makeEnrollmentWithLesson();
        $assessment = Assessment::create([
            'path_version_id' => $enrollment->path_version_id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $first = $this->passedAttempt($enrollment, $assessment);
        // awardAssessmentPass يعدّل xp_total في الذاكرة فقط؛ الحفظ
        // على المتصل كما في مسارات الإنتاج (AssessmentAttemptController).
        $e = $enrollment->fresh();
        $this->service->awardAssessmentPass($e, $assessment, $first);
        $e->save();
        $this->assertSame(30, $enrollment->fresh()->xp_total);

        $second = $this->passedAttempt($enrollment, $assessment);
        $e = $enrollment->fresh();
        $this->service->awardAssessmentPass($e, $assessment, $second);
        $e->save();
        $this->assertSame(30, $enrollment->fresh()->xp_total);
    }

    public function test_failed_assessment_awards_no_xp(): void
    {
        [$enrollment, , $level] = $this->makeEnrollmentWithLesson();
        $assessment = Assessment::create([
            'path_version_id' => $enrollment->path_version_id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);
        $attempt = AssessmentAttempt::create([
            'enrollment_id' => $enrollment->id,
            'assessment_id' => $assessment->id,
            'request_key' => (string) Str::uuid(),
            'score_percent' => 40,
            'passed' => false,
        ]);

        $this->service->awardAssessmentPass($enrollment, $assessment, $attempt);

        $this->assertSame(0, $enrollment->fresh()->xp_total);
        $this->assertFalse($this->hasBadge($enrollment, 'level_passer'));
    }

    public function test_level_end_pass_awards_level_passer_badge(): void
    {
        [$enrollment, , $level] = $this->makeEnrollmentWithLesson();
        $assessment = Assessment::create([
            'path_version_id' => $enrollment->path_version_id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);
        $attempt = $this->passedAttempt($enrollment, $assessment);

        $this->service->awardAssessmentPass($enrollment, $assessment, $attempt);

        $this->assertTrue($this->hasBadge($enrollment, 'level_passer'));
    }

    public function test_five_three_star_challenges_award_bright_star_badge(): void
    {
        // تحدٍّ واحد لكل درس: challenges.lesson_id فريد.
        [$enrollment, $firstLesson, $level] = $this->makeEnrollmentWithLesson();
        $lessons = [$firstLesson];
        for ($i = 2; $i <= 5; $i++) {
            $lessons[] = $this->lessonFor($level, $i);
        }

        foreach ($lessons as $index => $lesson) {
            $challenge = Challenge::create([
                'lesson_id' => $lesson->id,
                'kind' => 'predict',
                'prompt' => 'تحدٍّ '.($index + 1),
                'config' => [],
                'grading_key' => [],
            ]);
            $attempt = ChallengeAttempt::create([
                'enrollment_id' => $enrollment->id,
                'challenge_id' => $challenge->id,
                'request_key' => (string) Str::uuid(),
                'response' => ['answer' => 'x'],
                'is_correct' => true,
                'stars' => 3,
            ]);

            $this->service->awardChallengeStars($enrollment->fresh(), $challenge, $attempt);
            $this->assertSame($index === 4, $this->hasBadge($enrollment->fresh(), 'bright_star'));
        }
    }

    public function test_correct_fix_challenge_awards_bug_hunter_badge(): void
    {
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'fix',
            'prompt' => 'أصلح الخطأ',
            'config' => [],
            'grading_key' => [],
        ]);
        $attempt = ChallengeAttempt::create([
            'enrollment_id' => $enrollment->id,
            'challenge_id' => $challenge->id,
            'request_key' => (string) Str::uuid(),
            'response' => ['answer' => 'x'],
            'is_correct' => true,
            'stars' => 3,
        ]);

        $this->service->awardChallengeStars($enrollment, $challenge, $attempt);

        $this->assertTrue($this->hasBadge($enrollment, 'bug_hunter'));
    }

    public function test_wrong_attempt_awards_no_challenge_badges(): void
    {
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'fix',
            'prompt' => 'أصلح الخطأ',
            'config' => [],
            'grading_key' => [],
        ]);
        $attempt = ChallengeAttempt::create([
            'enrollment_id' => $enrollment->id,
            'challenge_id' => $challenge->id,
            'request_key' => (string) Str::uuid(),
            'response' => ['answer' => 'x'],
            'is_correct' => false,
            'stars' => 0,
        ]);

        $this->service->awardChallengeStars($enrollment, $challenge, $attempt);

        $this->assertFalse($this->hasBadge($enrollment, 'bug_hunter'));
        $this->assertFalse($this->hasBadge($enrollment, 'bright_star'));
    }

    public function test_try_complete_lesson_completes_when_all_conditions_met(): void
    {
        // بلا أي وسائط فيديو: الدرس معفى من شرط الفيديو 90% (FR-08).
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();
        LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'read_at' => now(),
            'activity_tried_at' => now(),
            'xp_awarded' => false,
        ]);

        $progress = $this->service->tryCompleteLesson($enrollment->fresh(), $lesson);

        $this->assertNotNull($progress->completed_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
    }

    public function test_try_complete_lesson_without_read_does_not_complete(): void
    {
        [$enrollment, $lesson] = $this->makeEnrollmentWithLesson();
        LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'activity_tried_at' => now(),
            'xp_awarded' => false,
        ]);

        $progress = $this->service->tryCompleteLesson($enrollment->fresh(), $lesson);

        $this->assertNull($progress->completed_at);
        $this->assertSame(0, $enrollment->fresh()->xp_total);
    }

    public function test_rank_boundaries(): void
    {
        $cases = [
            0 => 'مستكشف',
            99 => 'مستكشف',
            100 => 'مبرمج واعد',
            249 => 'مبرمج واعد',
            250 => 'محلل',
            499 => 'محلل',
            500 => 'خبير',
            1000 => 'خبير',
        ];

        foreach ($cases as $xp => $expectedRank) {
            $this->assertSame(
                $expectedRank,
                (new Enrollment(['xp_total' => $xp]))->rank,
                "XP {$xp} يجب أن يعطي رتبة «{$expectedRank}»",
            );
        }
    }

    /**
     * @return array{0: Enrollment, 1: Lesson, 2?: Level}
     */
    private function makeEnrollmentWithLesson(): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'gamification-test-path',
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $pathVersion->id,
            'title' => 'مستوى تجريبي',
            'position' => 1,
        ]);
        $lesson = $this->lessonFor($level, 1);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        return [$enrollment, $lesson, $level];
    }

    private function lessonFor(Level $level, int $position): Lesson
    {
        return Lesson::create([
            'level_id' => $level->id,
            'title' => "درس {$position}",
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => $position,
        ]);
    }

    private function passedAttempt(Enrollment $enrollment, Assessment $assessment): AssessmentAttempt
    {
        return AssessmentAttempt::create([
            'enrollment_id' => $enrollment->id,
            'assessment_id' => $assessment->id,
            'request_key' => (string) Str::uuid(),
            'score_percent' => 90,
            'passed' => true,
        ]);
    }

    private function hasBadge(Enrollment $enrollment, string $code): bool
    {
        $badge = Badge::where('code', $code)->firstOrFail();

        return ChildBadge::where('child_id', $enrollment->child_id)
            ->where('badge_id', $badge->id)
            ->exists();
    }
}
