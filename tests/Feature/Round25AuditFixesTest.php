<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Child;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 25. */
class Round25AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create(['is_active' => true, 'must_change_password' => false]);
    }

    private function draftLesson(int $position = 1): Lesson
    {
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'r25-'.uniqid()]);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);

        return Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'none', 'reward_xp' => 10, 'position' => $position,
        ]);
    }

    public function test_out_of_range_pagination_does_not_claim_nothing_exists(): void
    {
        $this->draftLesson();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.lessons.index', ['page' => 99]))
            ->assertOk()
            ->assertSee('لا عناصر في هذه الصفحة')
            ->assertDontSee('لا توجد دروس بعد');

        $this->actingAs($admin)->get(route('admin.pathways.index', ['page' => 99]))
            ->assertOk()
            ->assertSee('لا مسارات في هذه الصفحة');
    }

    public function test_admin_child_activation_warns_when_parent_inactive_and_show_displays_parent(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => false, 'must_change_password' => false]);
        $childUser = User::factory()->child()->create(['is_active' => false, 'must_change_password' => false]);
        Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '7-9',
            'avatar' => Child::DEFAULT_AVATAR,
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.users.show', $childUser))
            ->assertOk()
            ->assertSee('ولي الأمر')
            ->assertSee($parent->name)
            ->assertSee('لا يستطيع الطفل تسجيل الدخول حتى يُفعَّل حساب ولي أمره أيضًا');

        $this->actingAs($admin)->put(route('admin.users.update', $childUser), ['is_active' => true])
            ->assertRedirect(route('admin.users.show', $childUser))
            ->assertSessionHas('status', 'تم تفعيل حساب الطفل، لكنه لن يستطيع الدخول حتى يُفعَّل حساب ولي أمره المعطّل أيضًا.');
    }

    public function test_draft_version_links_and_level_preselect(): void
    {
        $lesson = $this->draftLesson();
        $version = $lesson->level->pathVersion;
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.pathways.versions.show', [$version->pathway, $version]))
            ->assertOk()
            ->assertSee('إضافة مستوى')
            ->assertSee('إضافة اختبار');

        $this->actingAs($admin)->get(route('admin.levels.create', ['path_version_id' => $version->id]))
            ->assertOk()
            ->assertSee('value="'.$version->id.'" selected', false);

        $this->actingAs($admin)->get(route('admin.levels.create', ['path_version_id' => [$version->id]]))
            ->assertOk();
    }

    public function test_lesson_restore_reports_position_and_archive_has_context(): void
    {
        $lesson = $this->draftLesson();
        $lesson->delete();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.lessons.archive'))
            ->assertOk()
            ->assertSee('المسار / الإصدار / المستوى')
            ->assertSee('إصدار 1');

        $this->actingAs($admin)->post(route('admin.lessons.restore', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'))
            ->assertSessionHas('success', 'تمت استعادة الدرس بنجاح في موضعه الأصلي (الترتيب 1).');
        $this->assertSame(1, $lesson->fresh()->position);
    }

    public function test_must_change_parent_booking_and_placement_get_explanatory_redirect(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true, 'must_change_password' => true]);

        $this->actingAs($parent)->get(route('placement.start'))
            ->assertRedirect(route('password.change'))
            ->assertSessionHas('status', 'غيّر كلمة مرورك المؤقتة أولًا، ثم تابع من لوحتك.');

        $this->actingAs($parent)->post(route('public.booking.store'), [
            'name' => 'ولي أمر', 'email' => $parent->email, 'age_group' => '7-9',
        ])->assertRedirect(route('password.change'))
            ->assertSessionHas('status', 'غيّر كلمة مرورك المؤقتة أولًا، ثم تابع من لوحتك.');
    }

    public function test_challenge_create_alerts_when_all_draft_lessons_occupied_and_admin_has_password_link(): void
    {
        $lesson = $this->draftLesson();
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'س؟',
            'config' => ['options' => [['id' => 'o1', 'text' => '1']]],
            'grading_key' => ['option_id' => 'o1'],
        ]);

        $this->actingAs($this->admin())->get(route('admin.challenges.create'))
            ->assertOk()
            ->assertSee('كل دروس الإصدارات المسودة لها تحدٍّ أصلًا')
            ->assertSee('تغيير كلمة المرور');
    }

    public function test_oversized_body_gets_arabic_413(): void
    {
        $this->withHeaders(['Content-Length' => (string) (3 * 1024 * 1024 + 1)])
            ->post(route('public.booking.store'), [
                'name' => 'ولي أمر', 'email' => 'parent@example.test', 'age_group' => '7-9',
            ])
            ->assertStatus(413)
            ->assertSee('الطلب كبير جدًا');
    }

    public function test_round25_copy_and_css_guards(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('طفل')->assertSee('المدير');

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('min-height: 2.75rem', $css);
        $notifications = file_get_contents(resource_path('views/notifications/index.blade.php'));
        $this->assertStringContainsString('كمقروءة', $notifications);
        $this->assertStringNotContainsString('كمقروء<', $notifications);
        $validation = file_get_contents(lang_path('ar/validation.php'));
        $this->assertStringContainsString('بين :min و:max من الأحرف', $validation);
    }
}
