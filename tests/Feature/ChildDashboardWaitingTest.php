<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChildDashboardWaitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_child_without_enrollment_sees_waiting_message_instead_of_404(): void
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل بلا مسار',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($user)
            ->get(route('learn.dashboard'))
            ->assertOk()
            ->assertSee('قيد التجهيز');
    }
}
