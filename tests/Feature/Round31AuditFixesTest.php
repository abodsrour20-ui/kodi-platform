<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 31. */
class Round31AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_error_never_redirects_to_external_referer(): void
    {
        $this->withHeaders(['Referer' => 'https://evil.example/phish'])
            ->post(route('public.booking.store'), ['name' => '', 'email' => 'bad', 'age_group' => 'x'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors();
    }

    public function test_round31_guards(): void
    {
        $this->assertStringContainsString("throttle:avatar", file_get_contents(base_path('routes/web.php')));
        $this->assertStringContainsString('LessonBody::render', file_get_contents(resource_path('views/admin/lessons/show.blade.php')));
        $this->assertStringContainsString('لا عناصر في هذه الصفحة', file_get_contents(resource_path('views/admin/lessons/archive.blade.php')));
        $seeder = file_get_contents(database_path('seeders/CurriculumSeeder.php'));
        $this->assertStringContainsString('آخذ المظلة إن مطرت وأتركها إن لم تمطر', $seeder);
    }
}
