<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use App\Support\KodiText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 34. */
class Round34AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_grace_cannot_be_harvested_by_request_burst(): void
    {
        [$user, $lesson] = $this->videoScenario();
        $this->actingAs($user)->get(route('learn.lessons.show', $lesson))->assertOk();

        // تجميد ساعة الخادم: انفجار فوري بلا زمن منقضٍ حقيقي.
        $this->freezeTime();
        $percent = 0;
        for ($i = 0; $i < 20; $i++) {
            $percent = $this->postJson(route('learn.lessons.video-progress.update', $lesson), [
                'played_ranges' => [[$i * 0.5, ($i + 1) * 0.5]],
            ])->assertOk()->json('watched_percent');
        }
        $this->travelBack();
        // 20 طلبًا فوريًا: لا هامش متكرر، التغطية شبه صفر.
        $this->assertLessThanOrEqual(2, $percent);
    }

    public function test_level_end_quiz_edit_hides_padding_blocks(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r34-quiz']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $quiz = Assessment::create([
            'path_version_id' => $version->id, 'level_id' => $level->id,
            'kind' => 'level_end', 'pass_percent' => 80,
        ]);
        for ($i = 1; $i <= 5; $i++) {
            $question = Question::create(['assessment_id' => $quiz->id, 'prompt' => 'سؤال '.$i, 'position' => $i]);
            foreach (['أ', 'ب', 'ج'] as $j => $label) {
                Option::create(['question_id' => $question->id, 'label' => $label, 'is_correct' => $j === 0, 'position' => $j + 1]);
            }
        }

        $this->actingAs($admin)->get(route('admin.quizzes.edit', $quiz))
            ->assertOk()
            ->assertSee("Math.max(kind.value === 'placement' ? 9 : 5, 5)", false)
            ->assertDontSee('blocks.length', false);
    }

    public function test_arabic_round_hundreds_and_zero_badges_wording(): void
    {
        $this->assertSame('100 سجل', KodiText::count('records', 100));
        $this->assertSame('1000 درس', KodiText::countOblique('lessons', 1000));
        $this->assertSame('101 سجلًا', KodiText::count('records', 101));
        $this->assertSame('درس', KodiText::label('lessons', 100));
        $this->assertStringContainsString('تم استيراد 100 سجل بنجاح', KodiText::importSummary(100, 100));
        $this->assertStringContainsString('100 سجل مخالف', KodiText::importSummary(100, 100));

        $learn = file_get_contents(resource_path('views/dashboards/learn.blade.php'));
        $this->assertStringContainsString('لم تحصل على أي وسام بعد', $learn);
    }

    public function test_validation_size_string_is_arabic(): void
    {
        $this->assertNotSame('validation.size.string', trans('validation.size.string', ['attribute' => 'الإجابة', 'size' => 64]));
        $controller = file_get_contents(app_path('Http/Controllers/AssessmentAttemptController.php'));
        $this->assertStringContainsString("'answers.*.size'", $controller);
    }

    private function videoScenario(): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create(['email' => null, 'must_change_password' => false]);
        $child = Child::create([
            'child_user_id' => $user->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'r34-video']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'video',
            'storage_key' => 'https://example.test/video.mp4', 'duration_seconds' => 60, 'position' => 1,
        ]);
        Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        return [$user, $lesson];
    }
}
