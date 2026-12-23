<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 28 (حراس ثابتة). */
class Round28AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pattern_shape_follows_shuffle_and_login_radio_keeps_focus(): void
    {
        $games = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringContainsString('copy.order = order;', $games);
        $this->assertStringContainsString('PATTERN_OPTIONS[g.idx][r.order ? r.order[i] : i]', $games);

        $login = file_get_contents(resource_path('views/auth/login.blade.php'));
        $this->assertStringNotContainsString('identity.focus()', $login);

        $logging = file_get_contents(base_path('LOGGING.md'));
        $this->assertStringContainsString('مسجَّل عالميًا', $logging);

        $child = file_get_contents(app_path('Http/Controllers/Parent/ChildController.php'));
        $this->assertStringContainsString("if (! Storage::disk('local')->put(\$path, \$bytes))", $child);
    }
    public function test_body_limit_uses_real_method_not_spoofed_get(): void
    {
        $content = json_encode(['name' => str_repeat('a', 3 * 1024 * 1024 + 10)]);
        $this->call('POST', route('public.booking.store'), ['_method' => 'GET'], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'text/html',
        ], $content)->assertStatus(413);
    }
}
