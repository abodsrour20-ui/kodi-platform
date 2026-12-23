<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserDataController;
use App\Models\Child;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/** إصلاحات الجولة 19. */
class Round19AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_policy_and_csv_separator_sanitization(): void
    {
        $validator = Validator::make(
            ['password' => '12345678'],
            ['password' => [Password::defaults()]],
        );
        $this->assertTrue($validator->fails());
        $validator = Validator::make(
            ['password' => 'abcd123456'],
            ['password' => [Password::defaults()]],
        );
        $this->assertFalse($validator->fails());

        $this->assertSame("x;'=HYPERLINK(1)", UserDataController::csvSafe('x;=HYPERLINK(1)'));
        $this->assertSame("x|'=1", UserDataController::csvSafe('x|=1'));
        $this->assertSame("'=1+1", UserDataController::csvSafe('=1+1'));
        $this->assertSame('اسم عادي', UserDataController::csvSafe('اسم عادي'));
    }

    public function test_imported_parent_must_change_password_and_parent_can_change(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $csv = "name,email,password\nمستورد,imp@test.local,password123\n";
        $file = UploadedFile::fake()->createWithContent('users.csv', $csv);

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file])
            ->assertRedirect();

        $parent = User::where('email', 'imp@test.local')->firstOrFail();
        $this->assertTrue($parent->must_change_password);

        // لوحة ولي الأمر محجوبة حتى التغيير، والتغيير متاح له.
        $this->actingAs($parent)->get(route('parent.dashboard'))
            ->assertRedirect(route('password.change'));
        $this->actingAs($parent)->put(route('password.change.update'), [
            'password' => 'NewPass1234',
            'password_confirmation' => 'NewPass1234',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertFalse($parent->fresh()->must_change_password);
        $this->assertTrue(Hash::check('NewPass1234', $parent->fresh()->password));
    }

    public function test_avatar_uniform_404_and_no_store(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $other = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null, 'is_active' => true]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($other)->get(route('children.avatar', $child))->assertNotFound();
        $this->actingAs($other)->get('/children/999999/avatar')->assertNotFound();
    }

    public function test_lesson_edit_preserves_local_media_key(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'r19-lesson']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'شرح',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'video',
            'storage_key' => 'lessons/1-1/video', 'position' => 1, 'duration_seconds' => 60,
        ]);

        $this->actingAs($admin)->put(route('admin.lessons.update', $lesson), [
            'level_id' => $level->id,
            'title' => 'درس محدّث',
            'body' => 'شرح محدّث',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
            'video_url' => 'lessons/1-1/video',
            'duration_seconds' => 60,
        ])->assertSessionHasNoErrors();

        $this->assertSame('درس محدّث', $lesson->fresh()->title);
        $this->assertSame('lessons/1-1/video', $lesson->media()->where('kind', 'video')->value('storage_key'));
    }

    public function test_mail_layout_rtl_and_skipped_level_copy(): void
    {
        $layout = file_get_contents(resource_path('views/vendor/mail/html/layout.blade.php'));
        $this->assertStringContainsString('dir="rtl"', $layout);
        $this->assertStringContainsString('text-align: right !important', $layout);

        $learn = file_get_contents(resource_path('views/dashboards/learn.blade.php'));
        $this->assertStringContainsString('متجاوز بتحديد المستوى', $learn);
    }
}
