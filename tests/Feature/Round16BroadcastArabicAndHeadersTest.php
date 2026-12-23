<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserDataController;
use App\Models\Child;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * إصلاحات الجولة 16: بث افتراضي صامت لا يكتب اسم الطفل في
 * السجل، رسائل تحقق عربية سليمة عدديًا، ملخص أخطاء بلا تكرار،
 * وحجز بلا كاش وإشعارات خلف تغيير كلمة المرور المؤقتة.
 */
class Round16BroadcastArabicAndHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_broadcast_is_silent_null_not_log(): void
    {
        $this->assertStringContainsString(
            'BROADCAST_CONNECTION=null',
            file_get_contents(base_path('.env.example')),
        );
        $this->assertStringContainsString(
            "env('BROADCAST_CONNECTION', 'null')",
            file_get_contents(config_path('broadcasting.php')),
        );
    }

    public function test_validation_messages_arabic_number_agreement(): void
    {
        $v = Validator::make(
            ['password' => str_repeat('a', 80), 'answers' => [], 'pair' => [1], 'many' => range(1, 51)],
            [
                'password' => 'string|max:72',
                'answers' => 'array|min:1',
                'pair' => 'array|size:2',
                'many' => 'array|max:50',
            ],
        );
        $messages = $v->errors()->all();

        $this->assertContains('يجب ألا يتجاوز طول كلمة المرور 72 من الأحرف.', $messages);
        $this->assertContains('عدد عناصر الإجابات لا يقل عن 1.', $messages);
        $this->assertContains('عدد عناصر pair يجب أن يكون 2 بالضبط.', $messages);
        $this->assertContains('عدد عناصر many لا يتجاوز 50.', $messages);
    }

    public function test_error_summary_dedupes_repeated_messages(): void
    {
        foreach (['layouts/app.blade.php', 'layouts/admin.blade.php'] as $layout) {
            $this->assertStringContainsString(
                'array_unique($errors->all())',
                file_get_contents(resource_path('views/'.$layout)),
            );
        }
    }

    public function test_booking_page_is_no_store_and_csv_safe_unicode_prefix(): void
    {
        $this->get(route('public.booking'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame("'\u{FEFF}=2+5", UserDataController::csvSafe("\u{FEFF}=2+5"));
        $this->assertSame("'\u{00A0}@SUM(A1)", UserDataController::csvSafe("\u{00A0}@SUM(A1)"));
        $this->assertSame('اسم عادي', UserDataController::csvSafe('اسم عادي'));
    }

    public function test_child_must_change_password_before_notifications(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $child = User::factory()->child()->create([
            'is_active' => true,
            'must_change_password' => true,
        ]);
        Child::create([
            'child_user_id' => $child->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($child)
            ->get(route('notifications.index'))
            ->assertRedirect(route('password.change'));
    }
}
