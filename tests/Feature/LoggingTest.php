<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * تكليف Logging: تحذير أمني عند فشل الدخول، INFO عند النجاح،
 * وسجل لكل طلب ويب عبر RequestLoggerMiddleware.
 * قاعدة أمنية صارمة: كلمة المرور المدخلة لا تُسجَّل أبدًا.
 */
class LoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_logs_warning_without_the_entered_password(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $enteredPassword = 'super-secret-wrong-password';

        $logger = Log::spy();
        Log::shouldReceive('channel')->with('audit')->andReturn($logger);

        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $parent->email,
            'password' => $enteredPassword,
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول غير صحيحة.']);

        $this->assertGuest();

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Login failed', Mockery::on(function (array $context) use ($parent, $enteredPassword) {
                return $context['identity'] === $parent->email
                    && $context['user_id'] === $parent->id
                    && ! empty($context['ip'])
                    && $context['reason'] === 'invalid_password'
                    && ! str_contains(json_encode($context), $enteredPassword);
            }));
    }

    public function test_successful_login_logs_info(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $logger = Log::spy();
        Log::shouldReceive('channel')->with('audit')->andReturn($logger);

        $this->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $parent->email,
            'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));

        $this->assertAuthenticatedAs($parent);

        Log::shouldHaveReceived('channel')->with('audit');
        Log::shouldHaveReceived('info')
            ->with('Login succeeded', Mockery::on(function (array $context) use ($parent) {
                return $context['user_id'] === $parent->id
                    && $context['role'] === 'parent'
                    && ! empty($context['ip']);
            }));
    }

    public function test_parent_registration_logs_info_without_the_password(): void
    {
        $logger = Log::spy();
        Log::shouldReceive('channel')->with('audit')->andReturn($logger);

        $this->post(route('parent.register.store'), [
            'name' => 'ولي أمر جديد',
            'email' => 'new-parent@example.com',
            'password' => 'secret-password-123',
            'password_confirmation' => 'secret-password-123',
        ])->assertRedirect(route('parent.dashboard'));

        $user = User::where('email', 'new-parent@example.com')->firstOrFail();

        Log::shouldHaveReceived('channel')->with('audit');
        Log::shouldHaveReceived('info')
            ->with('Parent account created', Mockery::on(function (array $context) use ($user) {
                return $context['user_id'] === $user->id
                    && ! str_contains(json_encode($context), 'secret-password-123');
            }));
    }

    public function test_request_logger_middleware_logs_method_url_and_duration(): void
    {
        $logger = Log::spy();
        Log::shouldReceive('channel')->with('audit')->andReturn($logger);

        $this->get(route('login').'?token=should-not-be-logged')->assertOk();

        Log::shouldHaveReceived('info')
            ->with('HTTP request', Mockery::on(function (array $context) {
                return $context['method'] === 'GET'
                    && $context['url'] === route('login')
                    && ! str_contains($context['url'], 'should-not-be-logged')
                    && $context['status'] === 200
                    && is_numeric($context['duration_ms'])
                    && $context['duration_ms'] >= 0
                    && array_key_exists('user_id', $context);
            }));
    }
}
