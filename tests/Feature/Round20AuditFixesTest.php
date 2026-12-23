<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** إصلاحات الجولة 20. */
class Round20AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_rejects_weak_temporary_password(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $csv = "name,email,password\nضعيف,weak@test.local,12345678\nقوي,strong@test.local,password123\n";

        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $csv),
        ])->assertRedirect();

        $this->assertDatabaseMissing('users', ['email' => 'weak@test.local']);
        $this->assertDatabaseHas('users', ['email' => 'strong@test.local']);
    }

    public function test_password_ui_and_mobile_aria_current(): void
    {
        $this->get(route('parent.register'))
            ->assertOk()
            ->assertSee('10 أحرف على الأقل بحروف وأرقام')
            ->assertDontSee('8 أحرف على الأقل');

        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $this->assertStringNotContainsString('aria-current=\\"page\\"', $layout);
        $this->assertStringContainsString("routeIs('parent.*')", $layout);
    }

    public function test_must_change_user_cannot_fetch_avatar(): void
    {
        $parent = User::factory()->parent()->create([
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $childUser = User::factory()->child()->create(['email' => null, 'is_active' => true]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($parent)->get(route('children.avatar', $child))
            ->assertNotFound();
    }
}
