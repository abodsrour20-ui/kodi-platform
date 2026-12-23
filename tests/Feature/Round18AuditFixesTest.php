<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * إصلاحات الجولة 18: لا إجابات تحديات في الصفحات العامة،
 * حماية من تشويش الأنواع، وتصحيحات إرشاد/محتوى.
 */
class Round18AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pathways_page_reveals_no_challenge_answers(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/pathways');

        $response->assertOk();
        $response->assertDontSee('الإجابة الصحيحة');
        $response->assertDontSee('نفتح الماء، نفرك بالصابون');
        $response->assertDontSee('في 12 خطوة كحد أقصى');
    }

    public function test_reset_password_page_survives_array_email(): void
    {
        $this->get('/reset-password/anything?email[]=x')->assertOk();
    }

    public function test_current_password_array_is_validation_error_not_500(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $child = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        Child::create([
            'child_user_id' => $child->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($child)
            ->put('/password/change', [
                'current_password' => ['x'],
                'password' => 'NewPass123!',
                'password_confirmation' => 'NewPass123!',
            ])
            ->assertSessionHasErrors('current_password');
    }

    public function test_seeder_enrolls_demo_child_into_published_version_not_draft_v1(): void
    {
        // مسار 10-12 موجود: v1 مسودة وv2 منشور، والطفل التجريبي بلا تسجيل.
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار موجود',
            'slug' => 'masar-10-12',
        ]);
        PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $v2 = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 2,
            'status' => 'published',
            'published_at' => now(),
        ]);
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'username' => 'hero10',
            'email' => null,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'بطل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        $this->seed(CurriculumSeeder::class);

        $enrollment = Enrollment::where('child_id', $child->id)->first();
        $this->assertNotNull($enrollment);
        $this->assertSame($v2->id, $enrollment->path_version_id);
    }

    public function test_quiz_edit_renders_nine_blocks_and_kind_script(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'quiz-edit-18']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $quiz = Assessment::create([
            'path_version_id' => $version->id,
            'kind' => 'level_end',
            'pass_percent' => 80,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.quizzes.edit', $quiz));

        $response->assertOk();
        $this->assertSame(9, substr_count($response->getContent(), 'data-question-index='));
        $response->assertSee("kind.value === 'placement' ? 9 : 5", false);
    }

    public function test_mail_translations_and_booking_autocomplete(): void
    {
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true);
        $this->assertSame('مرحبًا!', $ar['Hello!']);
        $this->assertSame('جميع الحقوق محفوظة.', $ar['All rights reserved.']);
        $this->assertArrayNotHasKey('Verify Email Address', $ar);

        $booking = file_get_contents(resource_path('views/public/booking.blade.php'));
        $this->assertStringContainsString('autocomplete="name"', $booking);
        $this->assertStringContainsString('autocomplete="email"', $booking);

        $learn = file_get_contents(resource_path('views/dashboards/learn.blade.php'));
        $this->assertStringContainsString('$enrollment->pathVersion->pathway->age_group', $learn);

        $lessonShow = file_get_contents(resource_path('views/lessons/show.blade.php'));
        $this->assertStringContainsString("addEventListener('seeking'", $lessonShow);
    }
}
