<?php

namespace Tests\Feature;

use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Support\LessonBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 32. */
class Round32AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_placement_quiz_pass_percent_forced_null(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r32-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $version->id, 'kind' => 'placement', 'pass_percent' => 80,
            'questions' => [['prompt' => '؟', 'options' => ['أ', 'ب', 'ج'], 'correct' => 0]],
        ])->assertRedirect();
        $this->assertDatabaseHas('assessments', ['path_version_id' => $version->id, 'kind' => 'placement', 'pass_percent' => null]);
    }

    public function test_lesson_body_method_call_is_code(): void
    {
        $html = LessonBody::render("مثال:\nfruits = [1]\nfruits.append(2)\nشرح");
        $this->assertStringContainsString("fruits.append(2)</code></pre>", $html);
    }
}
