<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_mass_assignment_cannot_set_role_or_account_flags(): void
    {
        $user = User::create([
            'name' => 'مهاجم',
            'email' => 'attacker@kids.test',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => false,
            'must_change_password' => true,
        ]);

        $fresh = $user->fresh();
        $this->assertSame('child', $fresh->role);
        $this->assertTrue($fresh->is_active);
        $this->assertFalse($fresh->must_change_password);
    }

    public function test_account_seeder_still_assigns_roles_explicitly(): void
    {
        $this->seed(AccountSeeder::class);

        $this->assertSame('admin', User::where('email', 'admin@kids.test')->firstOrFail()->role);
        $this->assertSame('parent', User::where('email', 'parent@kids.test')->firstOrFail()->role);
        $this->assertSame('child', User::where('username', 'hero10')->firstOrFail()->role);
        $this->assertNotNull(Child::where('display_name', 'بطل البرمجة')->first());
    }
}
