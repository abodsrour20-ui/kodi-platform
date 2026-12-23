<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * إصلاحات الجولة 7: حدّ فشل تحقق الدخول وحجم _old_input،
 * وquestions قياسية في تعديل اختبار، ومعرّف مصفوفة في رابط
 * إنشاء تحدٍّ/درس.
 */
class Round7OldInputAndQueryGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_huge_login_validation_failure_is_not_flashed_to_session(): void
    {
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => str_repeat('a', 300000),
            'password' => 'whatever123',
            'junk' => str_repeat('b', 300000),
            'questions' => 'scalar-not-array',
        ])->assertSessionHasErrors('identity');

        $old = session()->get('_old_input', []);
        $this->assertIsArray($old);
        // القيم الضخمة وغير القياسية لا تصل مخزن الجلسة أصلًا،
        // والسليم الصغير يبقى لإعادة التعبئة.
        $this->assertArrayNotHasKey('identity', $old);
        $this->assertArrayNotHasKey('junk', $old);
        $this->assertArrayNotHasKey('questions', $old);
        $this->assertSame('parent', $old['role'] ?? null);
        $this->assertLessThanOrEqual(524288, strlen(serialize($old)));

        $this->get(route('login'))->assertOk();
    }

    public function test_huge_invalid_utf8_input_is_not_flashed_to_session(): void
    {
        // مسار رفض النص التالف يُفلِش إدخاله بنفسه؛ يجب أن يمر
        // بتنقية الحجم قبل حفظ الجلسة كأي فشل تحقق آخر.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => str_repeat('a', 300000)."\xFF",
            'password' => 'whatever123',
        ])->assertSessionHasErrors('identity');

        $old = session()->get('_old_input', []);
        $this->assertArrayNotHasKey('identity', $old);
        $this->assertLessThanOrEqual(524288, strlen(serialize($old)));
    }

    public function test_old_input_total_budget_caps_many_large_fields(): void
    {
        $fields = ['role' => 'parent'];
        foreach (range(1, 6) as $i) {
            $fields['field'.$i] = str_repeat('x', 200000);
        }
        // بلا كلمة مرور: فشل تحقق يُفلِش كل الحقول الزائدة.
        $this->from(route('login'))->post(route('login.store'), $fields)
            ->assertSessionHasErrors('password');

        $old = session()->get('_old_input', []);
        $this->assertLessThanOrEqual(524288 + 1024, strlen(serialize($old)));
    }

    public function test_legitimate_large_lesson_body_survives_old_input(): void
    {
        $admin = User::factory()->admin()->create();
        $body = str_repeat('ع', 100000);

        $this->actingAs($admin)
            ->from(route('admin.lessons.create'))
            ->post(route('admin.lessons.store'), [
                'level_id' => 1,
                'body' => $body,
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => 1,
            ])
            ->assertSessionHasErrors('title');

        // أكبر حقل شرعي (100000 حرف عربي) لا يضيع بالسقوف.
        $this->assertSame($body, session()->get('_old_input.body'));
    }

    public function test_login_validation_failures_have_separate_limit_and_do_not_lock_account(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        for ($i = 0; $i < 60; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => ['x'], 'password' => 'whatever123',
            ])->assertSessionHasErrors('identity');
        }
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => ['x'], 'password' => 'whatever123',
        ])->assertStatus(429);
        // رفض كلمة المرور فوق 72 بايت على الحدّ المنفصل نفسه.
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email,
            'password' => str_repeat('p', 73),
        ])->assertStatus(429);

        // الحدّ منفصل: قفل المحاولات الفاشلة لم يُستهلك،
        // والدخول السليم ما زال يعمل فورًا.
        $loginKey = 'login-fail|'.hash('sha256', Str::lower($parent->email).'|127.0.0.1');
        $this->assertSame(0, RateLimiter::attempts($loginKey));
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertAuthenticatedAs($parent);
    }

    public function test_quiz_edit_survives_scalar_questions_old_input(): void
    {
        $admin = User::factory()->admin()->create();
        [$version, $level] = $this->draftVersionAndLevel();
        $quiz = Assessment::create([
            'path_version_id' => $version->id, 'level_id' => $level->id,
            'kind' => 'level_end', 'pass_percent' => 80,
        ]);

        // questions قياسية كانت تكسر count() في المتحكم بـ500.
        $this->actingAs($admin)
            ->withSession(['_old_input' => ['questions' => 'x']])
            ->get(route('admin.quizzes.edit', $quiz))
            ->assertOk();

        // وبقية الحقول المصفوفية الشرعية قياسيةً تُحذف لا تنهار.
        $this->actingAs($admin)
            ->withSession(['_old_input' => [
                'questions' => 5, 'answers' => 'x', 'order' => 'x',
                'commands' => 'x', 'played_ranges' => 'x',
            ]])
            ->get(route('admin.quizzes.edit', $quiz))
            ->assertOk();
    }

    public function test_challenge_and_lesson_create_survive_array_query_id(): void
    {
        $admin = User::factory()->admin()->create();
        [, $level] = $this->draftVersionAndLevel();
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);

        // lesson_id[]=x / level_id[]=x كانا يكسرا (string) بـ500
        // متى وُجد درس/مستوى مسودة في القائمة.
        $this->actingAs($admin)
            ->get(route('admin.challenges.create').'?lesson_id[]=x')
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('admin.lessons.create').'?level_id[]=x')
            ->assertOk();

        // المعرّف القياسي السليم ما زال يُختار مسبقًا.
        $this->actingAs($admin)
            ->get(route('admin.challenges.create').'?lesson_id='.$lesson->id)
            ->assertOk()
            ->assertSee('value="'.$lesson->id.'" selected', false);
        $this->actingAs($admin)
            ->get(route('admin.lessons.create').'?level_id='.$level->id)
            ->assertOk()
            ->assertSee('value="'.$level->id.'" selected', false);
    }

    /** @return array{PathVersion, Level} */
    private function draftVersionAndLevel(): array
    {
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'الأول', 'position' => 1]);

        return [$version, $level];
    }
}
