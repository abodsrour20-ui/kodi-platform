<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LessonArchiveRestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_destroy_keeps_media_and_challenge_and_restore_brings_them_back(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = $this->createLesson($level, 1);

        $this->actingAs($admin)
            ->delete(route('admin.lessons.destroy', $lesson))
            ->assertRedirect(route('admin.lessons.index'));

        $this->assertSoftDeleted('lessons', ['id' => $lesson->id]);
        $this->assertDatabaseHas('lesson_media', ['lesson_id' => $lesson->id, 'kind' => 'video']);
        $this->assertDatabaseHas('challenges', ['lesson_id' => $lesson->id]);

        $this->actingAs($admin)
            ->post(route('admin.lessons.restore', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'));

        $restored = Lesson::find($lesson->id);
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
        $this->assertSame(1, $restored->position);
        $this->assertDatabaseHas('lesson_media', ['lesson_id' => $lesson->id, 'kind' => 'video']);
        $this->assertDatabaseHas('challenges', ['lesson_id' => $lesson->id]);
    }

    public function test_restore_is_rejected_for_published_version(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = $this->createLesson($level, 1);

        $this->actingAs($admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();
        $this->assertSoftDeleted('lessons', ['id' => $lesson->id]);

        // نُشر الإصدار بعد الأرشفة: الاستعادة يجب أن تُرفض لا أن تنجح بصمت.
        $draft->update(['status' => 'published']);

        $this->actingAs($admin)
            ->post(route('admin.lessons.restore', $lesson->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSoftDeleted('lessons', ['id' => $lesson->id]);
    }

    public function test_deleting_published_lesson_redirects_with_clear_error_instead_of_error_page(): void
    {
        $admin = User::factory()->admin()->create();
        [, $published] = $this->createVersion('published');
        $level = $this->createLevel($published);
        $lesson = $this->createLesson($level, 1);

        $this->actingAs($admin)
            ->from(route('admin.lessons.index'))
            ->delete(route('admin.lessons.destroy', $lesson))
            ->assertRedirect(route('admin.lessons.index'))
            ->assertSessionHas('error', 'لا يمكن حذف درس تابع لإصدار منشور أو مؤرشف، حمايةً لتقدم الأطفال ونتائجهم.');

        $this->assertNotSoftDeleted('lessons', ['id' => $lesson->id]);
    }

    public function test_force_delete_removes_lesson_media_and_challenge_permanently(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = $this->createLesson($level, 1);

        $this->actingAs($admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();

        $this->actingAs($admin)
            ->delete(route('admin.lessons.forceDelete', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'));

        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
        $this->assertDatabaseMissing('lesson_media', ['lesson_id' => $lesson->id]);
        $this->assertDatabaseMissing('challenges', ['lesson_id' => $lesson->id]);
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

    private function createLevel(PathVersion $version, int $position = 1): Level
    {
        return Level::create([
            'path_version_id' => $version->id,
            'title' => 'مستوى '.$version->id,
            'position' => $position,
        ]);
    }

    private function createLesson(Level $level, int $position): Lesson
    {
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس '.$position,
            'body' => 'محتوى '.$position,
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => $position,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => 'https://example.test/video.mp4',
            'duration_seconds' => 60,
            'alt_text' => 'درس '.$position,
            'position' => 1,
        ]);
        Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'predict',
            'prompt' => 'ما الناتج؟',
            'config' => ['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'o1', 'text' => '1'],
                ['id' => 'o2', 'text' => '2'],
            ]],
            'grading_key' => ['option_id' => 'o1'],
        ]);

        return $lesson;
    }
}
