<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use App\Notifications\ChildCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** إصلاحات جولة الفحص المعمقة بعد تطبيق 7. */
class App7AuditRound2FixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_all_without_seen_snapshot_marks_nothing(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $child = Child::factory()->create(['parent_user_id' => $parent->id]);
        $parent->notify(new ChildCreatedNotification($child, false));
        $this->assertSame(1, $parent->unreadNotifications()->count());

        // طلب مباشر بلا فتح صفحة الإشعارات (لا لقطة جلسة).
        $this->actingAs($parent)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(1, $parent->unreadNotifications()->count());
    }

    public function test_import_at_row_limit_with_trailing_blank_lines_is_accepted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lines = ['name,email,password'];
        for ($i = 1; $i <= 1000; $i++) {
            $lines[] = "Parent {$i},parent{$i}@example.test,password123";
        }
        $csv = implode("\n", $lines)."\n\n\n\n\n";
        $file = UploadedFile::fake()->createWithContent('import.csv', $csv);

        $this->actingAs($admin)
            ->post(route('admin.users.import'), ['file' => $file])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1000, User::query()->where('role', 'parent')->count());
    }

    public function test_second_immediate_child_password_reset_does_not_change_password_again(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $child = Child::factory()->create(['parent_user_id' => $parent->id]);

        $first = $this->actingAs($parent)->post(route('parent.children.reset-password', $child));
        $first->assertRedirect();
        $temporary = session('temporary_password');
        $this->assertIsString($temporary);

        $this->actingAs($parent)->post(route('parent.children.reset-password', $child))
            ->assertRedirect()
            ->assertSessionMissing('temporary_password');

        $this->assertTrue(Hash::check($temporary, $child->user->fresh()->password));
    }
}
