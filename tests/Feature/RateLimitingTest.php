<?php

namespace Tests\Feature;

use App\Models\LessonMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_child_creation_is_throttled(): void
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 6; $i++) {
            $this->actingAs($parent)->post(route('parent.children.store'), [
                'display_name' => 'طفل '.$i,
                'age_group' => '10-12',
                'avatar' => 'avatar-1.png',
            ])->assertRedirect();
        }

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'طفل 7',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ])->assertStatus(429);
    }

    public function test_media_show_is_throttled(): void
    {
        $admin = User::factory()->admin()->create();
        $media = LessonMedia::factory()->create();

        for ($i = 1; $i <= 60; $i++) {
            $response = $this->actingAs($admin)->get(route('media.show', $media));
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $this->actingAs($admin)->get(route('media.show', $media))->assertStatus(429);
    }

    public function test_child_route_limiters_are_independent_per_operation_and_user(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $media = LessonMedia::factory()->create();

        // استنفاد محدد broadcast-failure (10/دقيقة) لهذا المستخدم...
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($admin)->post(route('broadcast.failure'))->assertNoContent();
        }
        $this->actingAs($admin)->post(route('broadcast.failure'))->assertStatus(429);

        // ...لا يحظر عملية أخرى لنفس المستخدم (media محدد مستقل)،
        $mediaResponse = $this->actingAs($admin)->get(route('media.show', $media));
        $this->assertNotSame(429, $mediaResponse->getStatusCode());

        // ولا يحظر نفس العملية لمستخدم آخر (المفتاح يشمل المستخدم).
        $this->actingAs($otherAdmin)->post(route('broadcast.failure'))->assertNoContent();
    }
}
