<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * صناديق نوع الحساب في صفحة الدخول (ولي أمر / طفل / المدير)
 * وحفظ وجهة intended عبر تغيير كلمة المرور الإجباري حتى اختبار تحديد المستوى.
 */
class LoginRoleBoxesTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_shows_three_role_boxes(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('اختر نوع الحساب')
            ->assertSee('ولي أمر')
            ->assertSee('طفل')
            ->assertSee('المدير')
            ->assertSee('name="role"', false)
            ->assertSee('data-role-box="parent"', false)
            ->assertSee('data-role-box="child"', false)
            ->assertSee('data-role-box="admin"', false)
            ->assertSee('value="parent"', false);
    }

    public function test_parent_logs_in_via_parent_box(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $this->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $parent->email,
            'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));

        $this->assertAuthenticatedAs($parent);
    }

    public function test_admin_logs_in_via_admin_box(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->post(route('login.store'), [
            'role' => 'admin',
            'identity' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_child_logs_in_via_child_box(): void
    {
        $childUser = $this->createChildWithActiveParent();

        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $childUser->username,
            'password' => 'password',
        ])->assertRedirect(route('learn.dashboard'));

        $this->assertAuthenticatedAs($childUser);
    }

    public function test_wrong_role_login_is_rejected_with_arabic_error(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = $this->createChildWithActiveParent();

        // بريد ولي أمر مع صندوق الطفل: خطأ عربي واضح، ولا دخول.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'child',
            'identity' => $parent->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول صحيحة لكن نوع الحساب المختار غير مناسب؛ اختر نوع حسابك الصحيح من الأعلى ثم حاول مجددًا.']);

        $this->assertGuest();

        // اسم مستخدم طفل مع صندوق ولي الأمر: خطأ عربي واضح، ولا دخول.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $childUser->username,
            'password' => 'password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول صحيحة لكن نوع الحساب المختار غير مناسب؛ اختر نوع حسابك الصحيح من الأعلى ثم حاول مجددًا.']);

        $this->assertGuest();

        // بريد مدير مع صندوق ولي الأمر: خطأ عربي واضح، ولا دخول.
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $admin->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول صحيحة لكن نوع الحساب المختار غير مناسب؛ اختر نوع حسابك الصحيح من الأعلى ثم حاول مجددًا.']);

        $this->assertGuest();
    }

    public function test_wrong_password_still_rejected_with_generic_error(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $parent->email,
            'password' => 'wrong-password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول غير صحيحة.']);

        $this->assertGuest();
    }

    public function test_guest_placement_to_password_change_to_placement_test_full_flow(): void
    {
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario(mustChangePassword: true);

        // 1. زائر يطلب /placement → صفحة الدخول (وتُحفظ الوجهة في الجلسة).
        $this->get(route('placement.start'))->assertRedirect(route('login'));

        // 2. دخول الطفل بصندوق الطفل → صفحة تغيير كلمة المرور الإجبارية.
        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $childUser->username,
            'password' => 'password',
        ])->assertRedirect(route('password.change'));

        $this->get(route('password.change'))->assertOk()->assertSee('اختر كلمة مرور جديدة');

        // 3. تغيير كلمة المرور → يعود إلى وجهته الأصلية /placement (لا لوحة التعلم).
        $this->put(route('password.change.update'), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('placement.start'));

        $this->assertFalse($childUser->fresh()->must_change_password);

        // 4. /placement الآن توصله إلى صفحة الاختبار مباشرة.
        $this->get(route('placement.start'))
            ->assertRedirect(route('learn.assessments.show', $placement));

        // 5. صفحة الاختبار تعرض الأسئلة التسعة.
        $show = $this->get(route('learn.assessments.show', $placement))->assertOk();
        $this->assertSame(9, substr_count($show->getContent(), '<fieldset'));
        $show->assertSee('سؤال 1')->assertSee('سؤال 9');

        // 6. تقديم الإجابات (6 صحيحة) → صفحة النتيجة + تثبيت مستوى البداية الثاني.
        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 6),
        ])
            ->assertRedirect(route('learn.assessments.show', $placement))
            ->assertSessionHas('assessment_result.start_level_position', 2);

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);

        $this->get(route('learn.assessments.show', $placement))
            ->assertOk()
            ->assertSee('مستوى البداية: المستوى 2');

        // 7. بعد التحديد: /placement توصله إلى لوحة التعلم.
        $this->get(route('placement.start'))->assertRedirect(route('learn.dashboard'));
    }

    public function test_password_change_without_intended_destination_goes_to_learn_dashboard(): void
    {
        [$childUser] = $this->createPlacementScenario(mustChangePassword: true);

        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $childUser->username,
            'password' => 'password',
        ])->assertRedirect(route('password.change'));

        $this->put(route('password.change.update'), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('learn.dashboard'));
    }

    public function test_parent_and_admin_placement_redirect_with_message(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->actingAs($parent)->get(route('placement.start'))
            ->assertRedirect(route('parent.dashboard'))
            ->assertSessionHas('status', 'اختبار تحديد المستوى مخصّص للأطفال؛ سجّل الدخول بحساب الطفل ليظهر له الاختبار.');

        // الرسالة تظهر فعلًا في لوحة ولي الأمر.
        $this->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('اختبار تحديد المستوى مخصّص للأطفال');

        $this->actingAs($admin)->get(route('placement.start'))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('status', 'اختبار تحديد المستوى مخصّص للأطفال فقط، ولا يُعرض لمدير المنصة.');

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('اختبار تحديد المستوى مخصّص للأطفال فقط');
    }

    public function test_placed_child_placement_goes_to_learn_dashboard(): void
    {
        [$childUser, $enrollment] = $this->createPlacementScenario();
        $enrollment->update([
            'start_level_id' => $enrollment->pathVersion->levels()->where('position', 2)->firstOrFail()->id,
        ]);

        $this->actingAs($childUser)->get(route('placement.start'))
            ->assertRedirect(route('learn.dashboard'));
    }

    private function createChildWithActiveParent(string $username = 'hero10test'): User
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'username' => $username,
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'بطلنا',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        return $childUser;
    }

    private function createPlacementScenario(bool $mustChangePassword = false): array
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => $mustChangePassword,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل اختبار',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار الاختبار',
            'slug' => 'placement-test-'.$user->id,
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);

        foreach ([1, 2, 3] as $position) {
            $level = Level::create([
                'path_version_id' => $pathVersion->id,
                'title' => 'المستوى '.$position,
                'position' => $position,
            ]);
            Lesson::create([
                'level_id' => $level->id,
                'title' => 'درس '.$position,
                'body' => 'محتوى '.$position,
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => 1,
            ]);
        }

        $placement = Assessment::create([
            'path_version_id' => $pathVersion->id,
            'level_id' => null,
            'kind' => 'placement',
            'pass_percent' => null,
        ]);

        for ($position = 1; $position <= 9; $position++) {
            $question = Question::create([
                'assessment_id' => $placement->id,
                'prompt' => 'سؤال '.$position,
                'position' => $position,
            ]);
            Option::create([
                'question_id' => $question->id,
                'label' => 'الإجابة الصحيحة',
                'is_correct' => true,
                'position' => 1,
            ]);
            Option::create([
                'question_id' => $question->id,
                'label' => 'إجابة خاطئة',
                'is_correct' => false,
                'position' => 2,
            ]);
        }

        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => null,
            'xp_total' => 0,
        ]);

        return [$user, $enrollment, $placement];
    }

    private function answersFor(Assessment $placement, int $correctCount): array
    {
        $answers = [];

        foreach ($placement->questions()->orderBy('position')->get() as $position => $question) {
            $option = $question->options()
                ->where('is_correct', $position < $correctCount)
                ->first();

            if (! $option) {
                $option = $question->options()->where('is_correct', false)->firstOrFail();
            }

            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $option->id);
        }

        return $answers;
    }
}
