<?php

namespace Tests\Feature;

use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 30. */
class Round30AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_preview_home_and_quiz_create_preselect(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $this->actingAs($admin)->get(route('home'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get(route('home', ['preview' => 1]))->assertOk();

        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r30-'.uniqid()]);
        $v1 = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $v2 = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 2, 'status' => 'draft']);
        $this->actingAs($admin)->get(route('admin.quizzes.create', ['path_version_id' => $v1->id]))
            ->assertOk()->assertSee('value="'.$v1->id.'" selected', false);
    }

    public function test_quiz_duplicate_options_rejected(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r30q-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $version->id, 'kind' => 'placement',
            'questions' => [['prompt' => '؟', 'options' => ['5', ' 5 ', '6'], 'correct' => 0]],
        ])->assertSessionHasErrors('questions');
    }

    public function test_get_json_oversized_body_rejected_and_bidi_email_rejected(): void
    {
        $content = json_encode(['name' => str_repeat('a', 3 * 1024 * 1024 + 10)]);
        $this->call('GET', route('login'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'text/html',
        ], $content)->assertStatus(413);

        $this->post(route('parent.register.store'), [
            'name' => 'ولي', 'email' => "user@\u{202E}moc.elpmaxe",
            'password' => 'ParentPass123', 'password_confirmation' => 'ParentPass123',
        ])->assertSessionHasErrors();
        $this->assertDatabaseMissing('users', ['name' => 'ولي']);
    }
}
