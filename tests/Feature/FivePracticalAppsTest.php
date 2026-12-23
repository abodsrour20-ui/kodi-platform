<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use App\Notifications\ChildCreatedNotification;
use App\Notifications\LoginNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FivePracticalAppsTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_upload_child_avatar_securely_and_gets_notification(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'براء', 'age_group' => '10-12',
            'avatar_file' => UploadedFile::fake()->image('photo.jpg', 100, 100),
        ])->assertRedirect();
        $child = Child::firstOrFail();
        $this->assertStringStartsWith('uploads/avatars/', $child->avatar);
        $this->assertStringNotContainsString('photo', $child->avatar);
        Storage::disk('local')->assertExists($child->avatar);
        Storage::disk('public')->assertMissing($child->avatar);
        $this->assertSame(1, $parent->fresh()->notifications()->count());
    }

    public function test_malicious_upload_is_rejected(): void
    {
        Storage::fake('public');
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'طفل', 'age_group' => '7-9',
            'avatar_file' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('avatar_file');
        $this->assertSame(0, Child::count());
    }

    public function test_login_sends_mail_notification(): void
    {
        Notification::fake();
        $parent = User::factory()->parent()->create(['is_active' => true, 'password' => 'password123']);
        $this->post(route('login.store'), ['role' => 'parent', 'identity' => $parent->email, 'password' => 'password123']);
        Notification::assertSentTo($parent, LoginNotification::class);
    }

    public function test_notification_can_be_marked_read_and_broadcast_channel_is_configured(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->create();
        $child = Child::create(['child_user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png']);
        $parent->notify(new ChildCreatedNotification($child));
        $notification = $parent->fresh()->notifications()->firstOrFail();
        $this->actingAs($parent)->post(route('notifications.read', $notification->id))->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertContains('broadcast', (new ChildCreatedNotification($child))->via($parent));
    }

    public function test_notifications_page_opens_with_unread_and_mark_all_works(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->create();
        $child = Child::create(['child_user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png']);
        $parent->notify(new ChildCreatedNotification($child));
        $this->actingAs($parent)->get(route('notifications.index'))->assertOk()->assertSee('تحديد الكل كمقروء');
        $this->actingAs($parent)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $parent->fresh()->unreadNotifications()->count());
    }
}
