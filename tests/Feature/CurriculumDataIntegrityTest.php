<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * سلامة بيانات المنهج: نقل مستوى بين إصدارين، حذف إصدار/مسار مع
 * اختبارات يتيمة الارتباط، إعادة تشغيل هجرة القيود الفريدة،
 * استكمال بذرة المنهج لمسودة معدّلة، وسباق القيد الفريد في
 * عمليات المدير.
 */
class CurriculumDataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function draftVersion(string $ageGroup = '10-12', string $slug = 'masar-10-12', int $versionNo = 1): PathVersion
    {
        $pathway = Pathway::firstOrCreate(
            ['age_group' => $ageGroup],
            ['title' => 'مسار', 'slug' => $slug],
        );

        return PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => $versionNo,
            'status' => 'draft',
        ]);
    }

    public function test_moving_level_to_another_draft_version_moves_its_assessment(): void
    {
        $source = $this->draftVersion(versionNo: 1);
        $target = $this->draftVersion(versionNo: 2);
        $level = Level::create(['path_version_id' => $source->id, 'title' => 'الأول', 'position' => 1]);
        $assessment = Assessment::create([
            'path_version_id' => $source->id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $this->actingAs($this->admin())
            ->put(route('admin.levels.update', $level), [
                'path_version_id' => $target->id,
                'title' => 'الأول',
                'position' => 1,
            ])
            ->assertRedirect(route('admin.levels.show', $level));

        $this->assertSame($target->id, $level->fresh()->path_version_id);
        $this->assertSame($target->id, $assessment->fresh()->path_version_id);

        // حذف الإصدار المصدر بعد النقل لا ينكسر بمفتاح FK.
        $this->actingAs($this->admin())
            ->delete(route('admin.pathways.versions.destroy', [$source->pathway, $source]))
            ->assertRedirect(route('admin.pathways.show', $source->pathway));
        $this->assertDatabaseMissing('path_versions', ['id' => $source->id]);
        $this->assertDatabaseHas('assessments', ['id' => $assessment->id]);
    }

    public function test_deleting_draft_version_removes_assessment_orphaned_on_its_levels(): void
    {
        $version = $this->draftVersion(versionNo: 1);
        $other = $this->draftVersion(versionNo: 2);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);
        // حالة يتيمة: الاختبار يشير لإصدار آخر لكن مستواه هنا.
        $assessment = Assessment::create([
            'path_version_id' => $other->id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('admin.pathways.versions.destroy', [$version->pathway, $version]))
            ->assertRedirect(route('admin.pathways.show', $version->pathway));

        $this->assertDatabaseMissing('path_versions', ['id' => $version->id]);
        $this->assertDatabaseMissing('levels', ['id' => $level->id]);
        $this->assertDatabaseMissing('assessments', ['id' => $assessment->id]);
    }

    public function test_deleting_pathway_removes_assessment_orphaned_on_its_levels(): void
    {
        $version = $this->draftVersion();
        $otherVersion = $this->draftVersion('7-9', 'masar-7-9');
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);
        $assessment = Assessment::create([
            'path_version_id' => $otherVersion->id,
            'level_id' => $level->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('admin.pathways.destroy', $version->pathway))
            ->assertRedirect(route('admin.pathways.index'));

        $this->assertDatabaseMissing('pathways', ['id' => $version->pathway_id]);
        $this->assertDatabaseMissing('assessments', ['id' => $assessment->id]);
    }

    public function test_unique_constraints_migration_is_rerunnable(): void
    {
        $migration = require database_path('migrations/2026_11_25_182000_add_missing_unique_constraints.php');

        // إعادة up على مخطط مطبق أصلًا لا تنهار.
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasIndex('lesson_media', ['lesson_id', 'kind']));
        $this->assertTrue(Schema::hasIndex('options', ['question_id', 'position']));
        $this->assertTrue(Schema::hasColumn('assessments', 'placement_path_version_id'));
        $this->assertTrue(Schema::hasColumn('assessments', 'level_end_level_id'));
        $this->assertTrue(Schema::hasColumn('path_versions', 'published_pathway_id'));

        // وdown مرتين بأمان، ثم up يعيد كل شيء لبقية الاختبارات.
        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('assessments', 'placement_path_version_id'));
        $this->assertFalse(Schema::hasColumn('path_versions', 'published_pathway_id'));

        $migration->up();
        $this->assertTrue(Schema::hasIndex('assessments', ['placement_path_version_id']));
        $this->assertTrue(Schema::hasIndex('path_versions', ['published_pathway_id']));
    }

    public function test_seeder_completes_existing_draft_without_overwriting_admin_edits(): void
    {
        $version = $this->draftVersion();
        $this->seed(CurriculumSeeder::class);

        $level = $version->levels()->where('position', 1)->firstOrFail();
        $level->update(['title' => 'عنوان المدير']);
        $lesson = $level->lessons()->where('position', 1)->firstOrFail();
        $lesson->update(['title' => 'درس المدير', 'body' => 'محتوى المدير']);
        $video = $lesson->media()->where('kind', 'video')->firstOrFail();
        $video->update(['storage_key' => 'https://example.com/custom-video', 'position' => 9]);
        $lesson->challenge->update(['prompt' => 'تحدي المدير']);
        $assessment = Assessment::where('level_id', $level->id)->firstOrFail();
        $question = $assessment->questions()->where('position', 1)->firstOrFail();
        $question->update(['prompt' => 'سؤال المدير']);
        $question->options()->where('position', 1)->firstOrFail()->update(['label' => 'خيار المدير']);

        // درس مؤرشف ووسيط محذوف: الأول يبقى مؤرشفًا والثاني يُستكمل.
        $trashed = $level->lessons()->where('position', 2)->firstOrFail();
        $trashed->delete();
        $thirdLesson = $level->lessons()->where('position', 3)->firstOrFail();
        $thirdLesson->media()->where('kind', 'caption')->delete();
        $lessonCount = Lesson::withTrashed()->count();

        $this->seed(CurriculumSeeder::class);

        $this->assertSame('عنوان المدير', $level->fresh()->title);
        $this->assertSame('درس المدير', $lesson->fresh()->title);
        $this->assertSame('محتوى المدير', $lesson->fresh()->body);
        $this->assertSame('https://example.com/custom-video', $video->fresh()->storage_key);
        $this->assertSame(9, $video->fresh()->position);
        $this->assertSame('تحدي المدير', $lesson->challenge->fresh()->prompt);
        $this->assertSame('سؤال المدير', $question->fresh()->prompt);
        $this->assertSame('خيار المدير', $question->options()->where('position', 1)->firstOrFail()->label);
        $this->assertTrue($trashed->fresh()->trashed());
        $this->assertSame($lessonCount, Lesson::withTrashed()->count());
        $this->assertTrue($thirdLesson->media()->where('kind', 'caption')->exists());
        $this->assertSame(
            3,
            LessonMedia::where('lesson_id', $lesson->id)->count(),
        );
    }

    /**
     * يحاكي طلبًا متزامنًا أدرج الصف المتصادم بين التحقق والإدراج.
     */
    private function raceOnce(string $modelClass, callable $insert): void
    {
        $done = false;
        $modelClass::creating(function () use (&$done, $insert) {
            if ($done) {
                return;
            }
            $done = true;
            $insert();
        });
    }

    public function test_pathway_store_unique_race_becomes_validation_error(): void
    {
        $this->raceOnce(Pathway::class, fn () => Pathway::create([
            'age_group' => '10-12', 'title' => 'متزامن', 'slug' => 'race-path',
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.pathways.create'))
            ->post(route('admin.pathways.store'), [
                'age_group' => '7-9', 'title' => 'مسار', 'slug' => 'race-path',
            ])
            ->assertRedirect(route('admin.pathways.create'))
            ->assertSessionHasErrors('slug');
    }

    public function test_path_version_store_unique_race_becomes_validation_error(): void
    {
        $version = $this->draftVersion();
        $this->raceOnce(PathVersion::class, fn () => PathVersion::create([
            'pathway_id' => $version->pathway_id, 'version_no' => 2, 'status' => 'draft',
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.pathways.versions.create', $version->pathway))
            ->post(route('admin.pathways.versions.store', $version->pathway), ['version_no' => 2])
            ->assertSessionHasErrors('version_no');
    }

    public function test_level_store_unique_race_becomes_validation_error(): void
    {
        $version = $this->draftVersion();
        $this->raceOnce(Level::class, fn () => Level::create([
            'path_version_id' => $version->id, 'title' => 'متزامن', 'position' => 1,
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.levels.create'))
            ->post(route('admin.levels.store'), [
                'path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1,
            ])
            ->assertSessionHasErrors('position');
    }

    public function test_lesson_store_unique_race_becomes_validation_error(): void
    {
        $version = $this->draftVersion();
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);
        $this->raceOnce(Lesson::class, fn () => Lesson::create([
            'level_id' => $level->id, 'title' => 'متزامن', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.lessons.create'))
            ->post(route('admin.lessons.store'), [
                'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص',
                'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
            ])
            ->assertSessionHasErrors('position');
    }

    public function test_challenge_store_unique_race_becomes_validation_error(): void
    {
        $version = $this->draftVersion();
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        $config = [
            'code' => 'print(2 + 3)', 'language' => 'python',
            'options' => [['id' => 'o1', 'text' => '5'], ['id' => 'o2', 'text' => '23']],
        ];
        $this->raceOnce(Challenge::class, fn () => Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'متزامن',
            'config' => $config, 'grading_key' => ['option_id' => 'o1'],
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.challenges.create'))
            ->post(route('admin.challenges.store'), [
                'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'توقع',
                'config' => json_encode($config), 'grading_key' => json_encode(['option_id' => 'o1']),
            ])
            ->assertSessionHasErrors('lesson_id');
    }

    public function test_quiz_store_unique_race_becomes_validation_error(): void
    {
        $version = $this->draftVersion();
        $this->raceOnce(Assessment::class, fn () => Assessment::create([
            'path_version_id' => $version->id, 'level_id' => null,
            'kind' => 'placement', 'pass_percent' => null,
        ]));

        $this->actingAs($this->admin())
            ->from(route('admin.quizzes.create'))
            ->post(route('admin.quizzes.store'), [
                'path_version_id' => $version->id, 'level_id' => null,
                'kind' => 'placement', 'pass_percent' => null,
                'questions' => [[
                    'prompt' => 'سؤال؟', 'options' => ['أ', 'ب'], 'correct' => 0,
                ]],
            ])
            ->assertSessionHasErrors('kind');
    }
}
