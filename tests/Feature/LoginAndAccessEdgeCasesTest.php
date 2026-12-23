<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * حالات حدية للدخول والوصول (أمان/تزامن):
 */
class LoginAndAccessEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private function childUserWithProfile(array $attrs): User
    {
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(array_merge(['email' => null], $attrs));
        Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => Child::DEFAULT_AVATAR,
        ]);

        return $childUser;
    }

    public function test_login_with_array_identity_is_validation_error_not_500(): void
    {
        $this->post('/login', ['identity' => ['x'], 'password' => 'wrong123'])
            ->assertSessionHasErrors('identity');
    }

    public function test_login_unknown_identity_still_pays_bcrypt_cost(): void
    {
        // غياب الحساب كان يرد فورًا فيُكشف وجوده من زمن الرد؛
        // التجزئة الوهمية تعادل الكلفة مع كلمة مرور خاطئة لحساب موجود.
        Hash::shouldReceive('make')->once()->andReturn('$2y$04$dummyhashdummyhashdummyhashdummyhashdummyha');

        $this->post('/login', [
            'identity' => 'nobody@kids.test',
            'password' => 'wrong123',
            'role' => 'parent',
        ])->assertSessionHasErrors('identity');
    }

    public function test_login_password_spraying_across_identities_is_rate_limited_per_ip(): void
    {
        $status = 0;
        for ($i = 0; $i < 61; $i++) {
            $status = $this->post('/login', [
                'identity' => "spray{$i}@kids.test",
                'password' => 'wrong123',
                'role' => 'parent',
            ])->getStatusCode();
        }

        $this->assertSame(429, $status);
    }

    public function test_security_headers_present_on_web_responses(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertNull($response->headers->get('X-Powered-By'));
    }

    public function test_child_create_form_token_prevents_duplicate_child_on_resubmit(): void
    {
        $parent = User::factory()->parent()->create();
        $this->actingAs($parent);

        $payload = [
            'display_name' => 'طفل واحد',
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
            'form_token' => 'deep-form-token-1',
        ];
        $this->post('/parent/children', $payload)->assertRedirect();
        $this->post('/parent/children', $payload)
            ->assertRedirect(route('parent.children.index'));

        $this->assertSame(1, Child::where('parent_user_id', $parent->id)->count());

        // نموذج جديد بتوكن جديد ينشئ طفلًا ثانيًا عاديًا.
        $payload['form_token'] = 'deep-form-token-2';
        $payload['display_name'] = 'طفل ثانٍ';
        $this->post('/parent/children', $payload)->assertRedirect();
        $this->assertSame(2, Child::where('parent_user_id', $parent->id)->count());
    }

    public function test_lesson_media_external_urls_limited_to_http_and_https(): void
    {
        foreach (['file:///etc/passwd.mp4', 'ftp://example.com/v.mp4'] as $key) {
            $media = new LessonMedia(['kind' => 'video', 'storage_key' => $key, 'duration_seconds' => 60]);
            $this->assertNull($media->playableVideoSrc(), $key);
        }
        $media = new LessonMedia(['kind' => 'video', 'storage_key' => 'https://example.com/v.mp4', 'duration_seconds' => 60]);
        $this->assertSame('https://example.com/v.mp4', $media->playableVideoSrc());

        $image = new LessonMedia(['kind' => 'image', 'storage_key' => 'file:///etc/passwd']);
        $this->assertNull($image->imageSrc());
    }

    public function test_placement_perfect_score_without_third_level_starts_at_highest_existing(): void
    {
        $pathway = Pathway::create(['age_group' => '13-15', 'title' => 'مسار', 'slug' => 'masar-13-15']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published', 'published_at' => now()]);
        Level::create(['path_version_id' => $version->id, 'title' => 'م1', 'position' => 1]);
        $level2 = Level::create(['path_version_id' => $version->id, 'title' => 'م2', 'position' => 2]);
        $placement = Assessment::create(['path_version_id' => $version->id, 'level_id' => null, 'kind' => 'placement', 'pass_percent' => null]);
        $answers = [];
        for ($i = 1; $i <= 9; $i++) {
            $question = Question::create(['assessment_id' => $placement->id, 'prompt' => 'س'.$i, 'position' => $i]);
            $correct = Option::create(['question_id' => $question->id, 'label' => 'أ', 'position' => 1, 'is_correct' => true]);
            Option::create(['question_id' => $question->id, 'label' => 'ب', 'position' => 2, 'is_correct' => false]);
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $correct->id);
        }
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create(['child_user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'display_name' => 'طفل', 'age_group' => '13-15', 'avatar' => Child::DEFAULT_AVATAR]);
        $enrollment = Enrollment::create(['child_id' => $child->id, 'path_version_id' => $version->id, 'xp_total' => 0]);

        $this->actingAs($childUser)
            ->post("/learn/assessments/{$placement->id}/attempts", ['request_key' => 'place-deep', 'answers' => $answers])
            ->assertRedirect(route('learn.assessments.show', $placement));

        $this->assertSame($level2->id, $enrollment->fresh()->start_level_id);
    }

    public function test_child_rechanging_password_requires_current_password(): void
    {
        $childUser = $this->childUserWithProfile([
            'password' => Hash::make('CurrentPass123!'),
            'must_change_password' => false,
        ]);
        $this->actingAs($childUser);

        $this->put('/password/change', [
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('current_password');

        $this->put('/password/change', [
            'current_password' => 'WrongPass123!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('current_password');

        $this->put('/password/change', [
            'current_password' => 'CurrentPass123!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPass123!', $childUser->fresh()->password));
    }

    public function test_child_temporary_password_change_still_needs_no_current_password(): void
    {
        $childUser = $this->childUserWithProfile([
            'password' => Hash::make('TempPass123!'),
            'must_change_password' => true,
        ]);

        $this->actingAs($childUser)
            ->put('/password/change', [
                'password' => 'NewPass123!',
                'password_confirmation' => 'NewPass123!',
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) $childUser->fresh()->must_change_password);
    }

    public function test_avatar_symlink_escaping_public_disk_is_not_served(): void
    {
        Storage::fake('public');
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => 'uploads/avatars/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.png',
        ]);
        $outside = tempnam(sys_get_temp_dir(), 'deep-secret');
        file_put_contents($outside, 'SECRET');
        $linkPath = Storage::disk('public')->path($child->avatar);
        @mkdir(dirname($linkPath), 0777, true);
        symlink($outside, $linkPath);

        $this->actingAs($parent)
            ->get("/children/{$child->id}/avatar")
            ->assertNotFound();

        @unlink($linkPath);
        @unlink($outside);
    }

    public function test_admin_user_search_and_export_match_username(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->child()->create(['email' => null, 'username' => 'heroDeep99', 'name' => 'بطل']);
        User::factory()->parent()->create(['name' => 'ولي آخر']);

        $this->actingAs($admin)
            ->get('/admin/users?search=heroDeep99')
            ->assertOk()
            ->assertSee('heroDeep99')
            ->assertDontSee('ولي آخر');

        $export = $this->actingAs($admin)->get('/admin/users/export?search=heroDeep99');
        $export->assertOk();
        $this->assertStringContainsString('heroDeep99', $export->streamedContent());
        $this->assertStringNotContainsString('ولي آخر', $export->streamedContent());
    }
}
