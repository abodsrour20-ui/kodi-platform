<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftDeleteParentDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_a_level_that_has_lessons(): void
    {
        $admin = User::factory()->admin()->create();
        [, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = Lesson::factory()->create(['level_id' => $level->id, 'position' => 1]);

        $this->actingAs($admin)
            ->delete(route('admin.levels.destroy', $level))
            ->assertRedirect(route('admin.levels.index'));

        $this->assertDatabaseMissing('levels', ['id' => $level->id]);
        // The lesson must be gone for real, not merely soft-deleted:
        // a soft-deleted row would still reference level_id and break the FK.
        $this->assertSame(0, Lesson::withTrashed()->where('id', $lesson->id)->count());
    }

    public function test_admin_can_delete_a_draft_path_version_that_has_lessons(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = Lesson::factory()->create(['level_id' => $level->id, 'position' => 1]);

        $this->actingAs($admin)
            ->delete(route('admin.pathways.versions.destroy', [$pathway, $draft]))
            ->assertRedirect(route('admin.pathways.show', $pathway));

        $this->assertDatabaseMissing('path_versions', ['id' => $draft->id]);
        $this->assertDatabaseMissing('levels', ['id' => $level->id]);
        $this->assertSame(0, Lesson::withTrashed()->where('id', $lesson->id)->count());
    }

    public function test_admin_can_delete_a_pathway_that_has_lessons(): void
    {
        $admin = User::factory()->admin()->create();
        [$pathway, $draft] = $this->createVersion('draft');
        $level = $this->createLevel($draft);
        $lesson = Lesson::factory()->create(['level_id' => $level->id, 'position' => 1]);

        $this->actingAs($admin)
            ->delete(route('admin.pathways.destroy', $pathway))
            ->assertRedirect(route('admin.pathways.index'));

        $this->assertDatabaseMissing('pathways', ['id' => $pathway->id]);
        $this->assertSame(0, Lesson::withTrashed()->where('id', $lesson->id)->count());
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
}
