<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChildAvatarOptionalTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_create_child_without_avatar(): void
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $response = $this->actingAs($parent)->post('/parent/children', [
            'display_name' => 'طفل بلا أفاتار',
            'age_group' => '10-12',
        ]);

        $response->assertRedirect();

        $child = Child::where('display_name', 'طفل بلا أفاتار')->firstOrFail();
        $this->assertSame('avatar-1.png', $child->avatar);
        $this->assertSame($parent->id, $child->parent_user_id);
    }
}
