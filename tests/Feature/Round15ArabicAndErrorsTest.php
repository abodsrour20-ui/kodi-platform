<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use App\Support\KodiText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * إصلاحات الجولة 15: مثنى منصوب/مجرور بعد حروف الجر والمصادر،
 * صيغ عدد لوحة المدير، صفحة 405 عربية، وخطأ واحد واضح عند رفع
 * صورة غير صالحة بدل ثلاثة منها واحد مضلّل.
 */
class Round15ArabicAndErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dual_oblique_forms_after_prepositions(): void
    {
        $this->assertSame('نجمتين', KodiText::countOblique('stars', 2));
        $this->assertSame('وسامين', KodiText::countOblique('badges', 2));
        $this->assertSame('سجلين', KodiText::countOblique('records', 2));
        $this->assertSame('خطوتين', KodiText::countOblique('steps', 2));
        $this->assertSame('مستويين', KodiText::countOblique('levels', 2));
        $this->assertSame('درسين', KodiText::countOblique('lessons', 2));
        // بقية الصيغ لا تتغير بين الرفع والنصب/الجر.
        $this->assertSame('وسام واحد', KodiText::countOblique('badges', 1));
        $this->assertSame('4 أوسمة', KodiText::countOblique('badges', 4));
        $this->assertSame('11 وسامًا', KodiText::countOblique('badges', 11));
        $this->assertSame(
            'تم استيراد سجلين بنجاح، وتم تخطي سجلين مخالفين',
            KodiText::importSummary(2, 2),
        );
    }

    public function test_published_pathways_and_seconds_agreement(): void
    {
        $this->assertSame('لا مسارات منشورة', KodiText::publishedPathways(0));
        $this->assertSame('مسار واحد منشور', KodiText::publishedPathways(1));
        $this->assertSame('مساران منشوران', KodiText::publishedPathways(2));
        $this->assertSame('3 مسارات منشورة', KodiText::publishedPathways(3));
        $this->assertSame('11 مسارًا منشورًا', KodiText::publishedPathways(11));
        $this->assertSame('ثانية واحدة', KodiText::count('seconds', 1));
        $this->assertSame('5 ثوانٍ', KodiText::count('seconds', 5));
        $this->assertSame('60 ثانية', KodiText::count('seconds', 60));
    }

    public function test_parent_registration_creates_parent_role_atomically(): void
    {
        $this->post(route('parent.register.store'), [
            'name' => 'ولي جديد', 'email' => 'new-parent@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('parent.dashboard'));

        $user = User::where('email', 'new-parent@example.com')->firstOrFail();
        $this->assertSame('parent', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);
        $this->assertSame(['*'], config('reverb.apps.apps.0.allowed_origins'));
    }

    public function test_method_not_allowed_page_is_arabic(): void
    {
        $this->call('PUT', '/login')
            ->assertStatus(405)
            ->assertSee('طريقة الطلب غير مسموحة')
            ->assertDontSee('Method Not Allowed');
    }

    public function test_invalid_avatar_upload_shows_single_clear_error(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $response = $this->actingAs($parent)
            ->from(route('parent.children.create'))
            ->post(route('parent.children.store'), [
                'display_name' => 'طفل', 'age_group' => '7-9',
                'avatar_file' => UploadedFile::fake()->createWithContent('fake.svg', '<svg><script>alert(1)</script></svg>'),
            ]);

        $response->assertSessionHasErrors('avatar_file');
        $errors = session('errors')->get('avatar_file');
        $this->assertCount(1, $errors);
        $this->assertStringNotContainsString('أبعاد', $errors[0]);
        $this->assertSame(0, Child::count());
    }
}
