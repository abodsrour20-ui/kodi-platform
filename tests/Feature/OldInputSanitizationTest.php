<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * حقل نصي يُرسل كمصفوفة (name[]=x) يفشل التحقق ويعود للنموذج؛
 * عرض الإدخال القديم يجب ألا ينهار بـ 500 في أي نموذج.
 */
class OldInputSanitizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_form_survives_array_text_field(): void
    {
        $this->from(route('public.booking'))
            ->post(route('public.booking.store'), [
                'name' => ['x'],
                'email' => 'parent@example.com',
                'age_group' => '10-12',
            ])
            ->assertSessionHasErrors('name');

        $this->get(route('public.booking'))->assertOk();
    }

    public function test_parent_register_form_survives_array_text_field(): void
    {
        $this->from(route('parent.register'))
            ->post(route('parent.register.store'), [
                'name' => ['x'],
                'email' => 'parent@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('name');

        $this->get(route('parent.register'))->assertOk();
    }

    public function test_admin_lesson_form_survives_array_text_field(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.lessons.create'))
            ->post(route('admin.lessons.store'), [
                'level_id' => 1,
                'title' => ['x'],
                'body' => 'نص',
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => 1,
            ])
            ->assertSessionHasErrors('title');

        $this->actingAs($admin)->get(route('admin.lessons.create'))->assertOk();
    }

    public function test_quiz_edit_survives_nested_array_question_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);
        $quiz = Assessment::create([
            'path_version_id' => $version->id, 'level_id' => $level->id,
            'kind' => 'level_end', 'pass_percent' => 80,
        ]);

        $this->actingAs($admin)
            ->withSession(['_old_input' => [
                'kind' => ['level_end'],
                'questions' => [[
                    'prompt' => ['x'],
                    'options' => [['y'], 'خيار سليم'],
                    'correct' => ['0'],
                ]],
            ]])
            ->get(route('admin.quizzes.edit', $quiz))
            ->assertOk();
    }
}
