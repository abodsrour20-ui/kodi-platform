<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LessonBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 29. */
class Round29AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_failure_does_not_enumerate_registered_email(): void
    {
        $user = User::factory()->create(['role' => 'parent', 'is_active' => true]);
        $payload = ['token' => 'invalid-token', 'password' => 'NewPass1234', 'password_confirmation' => 'NewPass1234'];

        $registered = $this->post(route('password.store'), $payload + ['email' => $user->email]);
        $registered->assertSessionHasErrors('email');
        $registeredMessage = session('errors')->first('email');

        $unknown = $this->post(route('password.store'), $payload + ['email' => 'nobody-r29@example.com']);
        $unknown->assertSessionHasErrors('email');
        $this->assertSame($registeredMessage, session('errors')->first('email'));
    }

    public function test_booking_age_saved_before_must_change_redirect(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'is_active' => true, 'must_change_password' => true]);
        $this->actingAs($parent)->post(route('public.booking.store'), [
            'name' => $parent->name, 'email' => $parent->email, 'age_group' => '10-12',
        ])->assertRedirect(route('password.change'));
        $this->assertSame('10-12', session('booking_age_group'));
    }

    public function test_lesson_body_code_block_preserves_indentation_ltr(): void
    {
        $html = LessonBody::render("شرح\nمثال:\nif age >= 10:\n    print('x')\nنهاية");
        $this->assertStringContainsString('<pre dir="ltr" lang="en"><code>if age &gt;= 10:'."\n".'    print(', $html);
        $this->assertStringContainsString('<p>شرح</p>', $html);
    }

    public function test_round29_ui_guards(): void
    {
        $assessment = file_get_contents(resource_path('views/learn/assessments/show.blade.php'));
        $this->assertStringContainsString("session('assessment_result.passed') ? 'status' : 'error'", $assessment);
        $admin = file_get_contents(resource_path('views/layouts/admin.blade.php'));
        $this->assertStringContainsString('إغلاق قائمة لوحة المدير', $admin);
        $this->assertStringContainsString("event.submitter.hasAttribute('data-no-transition')", $admin);
        $edit = file_get_contents(resource_path('views/parent/children/edit.blade.php'));
        $this->assertStringContainsString('type="radio" name="avatar"', $edit);
        $booking = file_get_contents(resource_path('views/public/booking.blade.php'));
        $this->assertStringContainsString('readonly', $booking);
    }
}
