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
 * الروابط أسفل صفحة الدخول تتكيّف مع نوع الحساب المختار:
 * ولي الأمر يحتفظ برابطي «نسيت كلمة المرور؟» و«إنشاء حساب ولي أمر»،
 * والطالب يرى سطرًا توضيحيًا فقط بلا أي رابط،
 * ومدير النظام يحتفظ برابط «نسيت كلمة المرور؟» بلا رابط تسجيل.
 */
class LoginRoleLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_defaults_to_parent_links(): void
    {
        $content = $this->normalised($this->get(route('login'))->assertOk()->getContent());

        // كتلة ولي الأمر ظاهرة، وكتلتا الطالب والمدير مخفيّتان.
        $this->assertStringContainsString('<div data-role-links="parent" >', $content);
        $this->assertStringContainsString('<div data-role-links="child" hidden >', $content);
        $this->assertStringContainsString('<div data-role-links="admin" hidden >', $content);

        $parent = $this->block($content, 'parent');
        $this->assertStringContainsString('نسيت كلمة المرور؟', $parent);
        $this->assertStringContainsString('إنشاء حساب ولي أمر', $parent);
    }

    public function test_child_role_shows_student_info_only_after_failed_child_login(): void
    {
        $childUser = $this->createChildWithActiveParent();

        // محاولة دخول فاشلة بصندوق الطالب تُعيد old('role') = child.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'child',
            'identity' => $childUser->username,
            'password' => 'wrong-password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('identity');

        $content = $this->normalised($this->get(route('login'))->assertOk()->getContent());

        // كتلة الطالب وحدها الظاهرة.
        $this->assertStringContainsString('<div data-role-links="child" >', $content);
        $this->assertStringContainsString('<div data-role-links="parent" hidden >', $content);
        $this->assertStringContainsString('<div data-role-links="admin" hidden >', $content);

        // كتلة الطالب: سطر توضيحي فقط، بلا أي رابط (لا تسجيل ولا استعادة).
        $child = $this->block($content, 'child');
        $this->assertStringContainsString('حساب الطفل ينشئه ولي الأمر من لوحته، وهو من يعيد تعيين كلمة المرور عند نسيانها.', $child);
        $this->assertStringNotContainsString('<a ', $child);
    }

    public function test_admin_role_keeps_forgot_link_without_register_after_failed_admin_login(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        // محاولة دخول فاشلة بصندوق المدير تُعيد old('role') = admin.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'admin',
            'identity' => $admin->email,
            'password' => 'wrong-password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('identity');

        $content = $this->normalised($this->get(route('login'))->assertOk()->getContent());

        // كتلة المدير وحدها الظاهرة.
        $this->assertStringContainsString('<div data-role-links="admin" >', $content);
        $this->assertStringContainsString('<div data-role-links="parent" hidden >', $content);
        $this->assertStringContainsString('<div data-role-links="child" hidden >', $content);

        // كتلة المدير: رابط استعادة كلمة المرور فقط، بلا رابط تسجيل.
        $adminBlock = $this->block($content, 'admin');
        $this->assertStringContainsString('نسيت كلمة المرور؟', $adminBlock);
        $this->assertStringContainsString('حسابات المديرين تُنشأ من النظام.', $adminBlock);
        $this->assertStringNotContainsString('إنشاء حساب', $adminBlock);
    }

    public function test_parent_email_with_child_role_returns_role_guidance_error(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'child',
            'identity' => $parent->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identity' => 'بيانات الدخول صحيحة لكن نوع الحساب المختار غير مناسب؛ اختر نوع حسابك الصحيح من الأعلى ثم حاول مجددًا.']);

        $this->assertGuest();
    }

    public function test_role_logins_render_their_dashboards(): void
    {
        [$parent, $childUser, $child] = $this->createChildAccount();

        $this->post(route('login.store'), [
            'role' => 'parent',
            'identity' => $parent->email,
            'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));

        $this->get(route('parent.dashboard'))->assertOk()->assertSee('بطلنا');

        $this->post(route('logout'));

        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->post(route('login.store'), [
            'role' => 'admin',
            'identity' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertOk();

        $this->post(route('logout'));

        // الطفل بلا تسجيل يرى صفحة الانتظار؛ أما الطفل المسجّل في مسار
        // فيرى لوحته كاملة مع قسم الألعاب «العب وتعلّم».
        [$placedChildUser] = $this->createPlacementScenario();

        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $placedChildUser->username,
            'password' => 'password',
        ])->assertRedirect(route('learn.dashboard'));

        $this->get(route('learn.dashboard'))->assertOk()->assertSee('العب وتعلّم');
    }

    public function test_child_login_renders_lesson_page_and_placement_test(): void
    {
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario();

        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $childUser->username,
            'password' => 'password',
        ])->assertRedirect(route('learn.dashboard'));

        // صفحة اختبار تحديد المستوى تعرض الأسئلة التسعة.
        $show = $this->get(route('learn.assessments.show', $placement))->assertOk();
        $this->assertSame(9, substr_count($show->getContent(), '<fieldset'));
        $show->assertSee('سؤال 1')->assertSee('سؤال 9');

        // إتمام التحديد (6 إجابات صحيحة → مستوى البداية 2) ثم فتح درس المستوى 2.
        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 6),
        ])->assertRedirect();

        $lesson = $enrollment->fresh()->startLevel->lessons()->firstOrFail();
        $this->get(route('learn.lessons.show', $lesson))->assertOk()->assertSee($lesson->title);
    }

    public function test_placement_result_has_start_lessons_button(): void
    {
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario();

        // 9 إجابات صحيحة → مستوى البداية 3.
        $this->actingAs($childUser)->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 9),
        ])
            ->assertRedirect(route('learn.assessments.show', $placement))
            ->assertSessionHas('assessment_result.start_level_position', 3);

        $startLesson = $enrollment->fresh()->startLevel->lessons()->orderBy('position')->firstOrFail();
        $expectedHref = route('learn.lessons.show', $startLesson);

        // صفحة النتيجة تعرض الزر داخل لافتة النتيجة (فوق نموذج الأسئلة)
        // برابط أول درس في مستوى البداية المحدَّد.
        $show = $this->get(route('learn.assessments.show', $placement))->assertOk();
        $show->assertSee('مستوى البداية: المستوى 3');
        $show->assertSee('ابدأ دروس المستوى 3');
        $show->assertSee('href="'.$expectedHref.'"', false);

        $content = $show->getContent();
        $this->assertTrue(
            strpos($content, 'مستوى البداية: المستوى 3') < strpos($content, 'ابدأ دروس المستوى 3')
            && strpos($content, 'ابدأ دروس المستوى 3') < strpos($content, 'إرسال الإجابات'),
            'start-lessons button must sit inside the result banner, above the questions form'
        );

        // الضغط على الرابط يفتح أول درس في مستوى البداية فعلًا.
        $this->get($expectedHref)->assertOk()->assertSee($startLesson->title);
    }

    /** توحيد المسافات البيضاء حتى لا تعتمد الفحوصات على تنسيق Blade الدقيق. */
    private function normalised(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', $html);
    }

    /** محتوى كتلة روابط دور معيّن من الصفحة. */
    private function block(string $html, string $role): string
    {
        $this->assertMatchesRegularExpression(
            '/<div data-role-links="'.$role.'"[^>]*>(.*?)<\/div>/s',
            $html,
            "role-links block '{$role}' not found"
        );
        preg_match('/<div data-role-links="'.$role.'"[^>]*>(.*?)<\/div>/s', $html, $matches);

        return $matches[1];
    }

    private function createChildWithActiveParent(string $username = 'hero10links'): User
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

    private function createChildAccount(): array
    {
        $parent = User::factory()->parent()->create([
            'email' => 'links-parent-'.fake()->unique()->numberBetween(1, 999999).'@example.test',
            'is_active' => true,
        ]);
        $childUser = User::factory()->child()->create([
            'username' => 'links-child-'.fake()->unique()->numberBetween(1, 999999),
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'بطلنا',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);

        return [$parent, $childUser, $child];
    }

    private function createPlacementScenario(): array
    {
        $parent = User::factory()->parent()->create([
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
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
            'slug' => 'links-placement-'.$user->id,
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
