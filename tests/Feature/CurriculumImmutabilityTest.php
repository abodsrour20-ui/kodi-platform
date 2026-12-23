<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurriculumImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_content_in_an_unenrolled_draft(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');

        $this->actingAs($admin)->post(route('admin.levels.store'), [
            'path_version_id' => $draft->id,
            'title' => 'مستوى جديد',
            'position' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('levels', [
            'path_version_id' => $draft->id,
            'title' => 'مستوى جديد',
        ]);
    }

    public function test_direct_requests_cannot_update_published_or_archived_content(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $published] = $this->createVersion('published');
        $archived = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 2,
            'status' => 'archived',
        ]);
        $publishedLevel = $this->createLevel($published);
        $archivedLevel = $this->createLevel($archived);

        $this->actingAs($admin)
            ->put(route('admin.levels.update', $publishedLevel), [
                'path_version_id' => $published->id,
                'title' => 'تغيير ممنوع',
                'position' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->put(route('admin.levels.update', $archivedLevel), [
            'path_version_id' => $archived->id,
            'title' => 'تغيير ممنوع',
            'position' => 1,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseHas('levels', ['id' => $publishedLevel->id, 'title' => $publishedLevel->title]);
        $this->assertDatabaseHas('levels', ['id' => $archivedLevel->id, 'title' => $archivedLevel->title]);
    }

    public function test_content_cannot_be_moved_to_a_draft_with_an_enrollment(): void
    {
        $admin = User::factory()->admin()->create();
        [, $sourceVersion] = $this->createVersion('draft');
        [, $targetVersion] = $this->createVersion('draft', '13-15');
        $level = $this->createLevel($sourceVersion);
        $this->createEnrollment($targetVersion);

        $this->actingAs($admin)
            ->put(route('admin.levels.update', $level), [
                'path_version_id' => $targetVersion->id,
                'title' => 'نقل ممنوع',
                'position' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('levels', [
            'id' => $level->id,
            'path_version_id' => $sourceVersion->id,
        ]);
    }

    public function test_non_admin_cannot_reach_content_write_routes(): void
    {
        $parent = User::factory()->parent()->create();

        $this->actingAs($parent)
            ->get(route('admin.levels.index'))
            ->assertForbidden();
    }

    public function test_child_age_change_does_not_move_enrollment_or_rewrite_learning_history(): void
    {
        $parent = User::factory()->parent()->create(['email_verified_at' => now()]);
        $child = Child::factory()->create([
            'parent_user_id' => $parent->id,
            'age_group' => '10-12',
        ]);
        [, $oldVersion] = $this->createVersion('published', '10-12');
        [, $newAgeVersion] = $this->createVersion('published', '13-15');
        $level = $this->createLevel($oldVersion);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس محفوظ',
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'predict',
            'prompt' => 'ما الناتج؟',
            'config' => ['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'o1', 'text' => '1'],
                ['id' => 'o2', 'text' => '2'],
            ]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $oldVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 75,
        ]);
        $progress = LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'completed_at' => now(),
            'xp_awarded' => true,
        ]);
        $attempt = ChallengeAttempt::create([
            'enrollment_id' => $enrollment->id,
            'challenge_id' => $challenge->id,
            'request_key' => 'history-preservation',
            'response' => ['option_id' => 'o1'],
            'is_correct' => true,
            'stars' => 3,
        ]);
        $assessment = Assessment::create([
            'path_version_id' => $oldVersion->id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);
        $question = Question::create([
            'assessment_id' => $assessment->id,
            'prompt' => 'سؤال تاريخي',
            'position' => 1,
        ]);
        foreach (['أ', 'ب', 'ج'] as $position => $label) {
            Option::create([
                'question_id' => $question->id,
                'label' => $label,
                'position' => $position + 1,
                'is_correct' => $position === 0,
            ]);
        }

        $this->actingAs($parent)
            ->get(route('parent.children.edit', $child))
            ->assertOk();

        $this->actingAs($parent)
            ->put(route('parent.children.update', $child), [
                'display_name' => 'طفل محدث',
                'age_group' => '13-15',
                'avatar' => 'avatar-2.png',
            ])
            ->assertRedirect(route('parent.children.show', $child))
            ->assertSessionHas('status');

        $this->assertSame('13-15', $child->fresh()->age_group);
        $this->assertSame($oldVersion->id, $enrollment->fresh()->path_version_id);
        $this->assertSame($level->id, $enrollment->fresh()->start_level_id);
        $this->assertSame(75, $enrollment->fresh()->xp_total);
        $this->assertNotNull($progress->fresh()->completed_at);
        $this->assertSame(3, $attempt->fresh()->stars);
        $this->assertNotSame($oldVersion->id, $newAgeVersion->id);

        $this->actingAs($child->user)
            ->get(route('learn.assessments.show', $assessment))
            ->assertOk();

        $this->actingAs($child->user)
            ->post(route('learn.challenges.attempts.store', $challenge), [
                'request_key' => 'after-age-change',
                'option_id' => 'o1',
            ])
            ->assertRedirect(route('learn.lessons.show', $lesson))
            ->assertSessionHas('challenge_result.is_correct', true);
    }

    public function test_admin_cannot_save_an_unreachable_maze_challenge(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس المتاهة',
            'body' => 'محتوى',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.challenges.store'), [
                'lesson_id' => $lesson->id,
                'kind' => 'maze',
                'prompt' => 'صل إلى الهدف',
                'config' => json_encode([
                    'grid' => [[0, 1, 0], [1, 1, 0], [0, 0, 0]],
                    'start' => [0, 0],
                    'goal' => [2, 2],
                    'commands' => ['up', 'down', 'left', 'right'],
                ]),
                'grading_key' => json_encode(['max_steps' => 12]),
            ])
            ->assertSessionHasErrors('config');

        $this->assertDatabaseCount('challenges', 0);
    }

    public function test_incomplete_curriculum_cannot_be_published(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $draft] = $this->createVersion('draft');

        $this->actingAs($admin)
            ->post(route('admin.pathways.versions.publish', [$pathway, $draft]))
            ->assertSessionHasErrors('publish');

        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_unreachable_challenge_prevents_curriculum_publication(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $draft] = $this->createVersion('draft');
        $this->makePublishable($draft);
        $challenge = Challenge::query()
            ->whereHas('lesson.level', fn ($query) => $query->where('path_version_id', $draft->id))
            ->firstOrFail();
        $challenge->update([
            'kind' => 'maze',
            'config' => [
                'grid' => [[0, 1, 0], [1, 1, 0], [0, 0, 0]],
                'start' => [0, 0],
                'goal' => [2, 2],
                'commands' => ['up', 'down', 'left', 'right'],
            ],
            'grading_key' => ['max_steps' => 12],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.pathways.versions.publish', [$pathway, $draft]))
            ->assertSessionHasErrors('publish');

        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_publishing_new_version_archives_previous_without_moving_child_history(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $previousVersion] = $this->createVersion('published');
        $draft = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 2,
            'status' => 'draft',
        ]);
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $previousLevel = $this->createLevel($previousVersion);
        $previousLesson = Lesson::create([
            'level_id' => $previousLevel->id,
            'title' => 'درس تاريخي',
            'body' => 'محتوى محفوظ',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $previousVersion->id,
            'start_level_id' => $previousLevel->id,
            'xp_total' => 20,
        ]);
        $progress = LessonProgress::create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $previousLesson->id,
            'completed_at' => now(),
            'xp_awarded' => true,
        ]);
        $this->makePublishable($draft);

        $this->actingAs($admin)
            ->post(route('admin.pathways.versions.publish', [$pathway, $draft]))
            ->assertRedirect(route('admin.pathways.versions.show', [$pathway, $draft]))
            ->assertSessionHas('status');

        $this->assertSame('archived', $previousVersion->fresh()->status);
        $this->assertSame('published', $draft->fresh()->status);
        $this->assertSame($previousVersion->id, $enrollment->fresh()->path_version_id);
        $this->assertSame($previousLevel->id, $enrollment->fresh()->start_level_id);
        $this->assertNotNull($progress->fresh()->completed_at);
        $this->assertSame(20, $enrollment->fresh()->xp_total);
    }

    public function test_ordering_steps_are_shuffled_for_children_without_changing_the_answer_key(): void
    {
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        [, $version] = $this->createVersion('published');
        $level = $this->createLevel($version);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس الترتيب',
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'ordering',
            'prompt' => 'رتب الخطوات',
            'config' => ['steps' => [
                ['id' => 's1', 'text' => 'الأولى'],
                ['id' => 's2', 'text' => 'الثانية'],
                ['id' => 's3', 'text' => 'الثالثة'],
            ]],
            'grading_key' => ['order' => ['s1', 's2', 's3']],
        ]);
        Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $version->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        $this->actingAs($childUser)
            ->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertDontSee('grading_key')
            ->assertViewHas('lesson', function (Lesson $viewLesson) use ($challenge) {
                return array_column($viewLesson->challenge->config['steps'], 'id')
                    !== $challenge->grading_key['order'];
            });
    }

    private function createVersion(string $status, string $ageGroup = '10-12'): array
    {
        $pathway = Pathway::create([
            'age_group' => $ageGroup,
            'title' => 'مسار '.$ageGroup,
            'slug' => 'path-'.str_replace('-', '', $ageGroup).'-'.uniqid(),
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => $status,
        ]);

        return [$pathway, $version];
    }

    private function createLevel(PathVersion $version, int $position = 1): Level
    {
        return Level::create([
            'path_version_id' => $version->id,
            'title' => 'مستوى '.$version->id,
            'position' => $position,
        ]);
    }

    private function createEnrollment(PathVersion $version): Enrollment
    {
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => $version->pathway->age_group,
            'avatar' => 'avatar-1.png',
        ]);

        return Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $version->id,
            'xp_total' => 0,
        ]);
    }

    private function makePublishable(PathVersion $version): void
    {
        $levels = [];
        for ($position = 1; $position <= 3; $position++) {
            $level = $this->createLevel($version, $position);
            $levels[] = $level;

            $lesson = Lesson::create([
                'level_id' => $level->id,
                'title' => 'درس '.$position,
                'body' => 'محتوى تعليمي',
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => 1,
            ]);
            foreach (['video', 'caption', 'image'] as $mediaPosition => $kind) {
                LessonMedia::create([
                    'lesson_id' => $lesson->id,
                    'kind' => $kind,
                    'storage_key' => $kind.'-'.$position.'.mp4',
                    'duration_seconds' => $kind === 'video' ? 60 : null,
                    'alt_text' => 'مادة '.$kind,
                    'position' => $mediaPosition + 1,
                ]);
            }
            Challenge::create([
                'lesson_id' => $lesson->id,
                'kind' => 'predict',
                'prompt' => 'ما الناتج؟',
                'config' => [
                    'code' => 'print(1)',
                    'language' => 'python',
                    'options' => [
                        ['id' => 'o1', 'text' => '1'],
                        ['id' => 'o2', 'text' => '2'],
                    ],
                ],
                'grading_key' => ['option_id' => 'o1'],
            ]);
        }

        $placement = Assessment::create([
            'path_version_id' => $version->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
        ]);
        $this->addQuestions($placement, 9);

        foreach ($levels as $level) {
            $assessment = Assessment::create([
                'path_version_id' => $version->id,
                'level_id' => $level->id,
                'kind' => 'level_end',
                'pass_percent' => 80,
            ]);
            $this->addQuestions($assessment, 5);
        }
    }

    private function addQuestions(Assessment $assessment, int $count): void
    {
        for ($position = 1; $position <= $count; $position++) {
            $question = Question::create([
                'assessment_id' => $assessment->id,
                'prompt' => 'سؤال '.$position,
                'position' => $position,
            ]);
            for ($optionPosition = 1; $optionPosition <= 3; $optionPosition++) {
                Option::create([
                    'question_id' => $question->id,
                    'label' => 'خيار '.$optionPosition,
                    'position' => $optionPosition,
                    'is_correct' => $optionPosition === 1,
                ]);
            }
        }
    }
}
