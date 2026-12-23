<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * رحلة تعلم كاملة خطوة خطوة على بذرة نظيفة:
 * حجز ← تسجيل ولي أمر ← إنشاء طفل ← دخول مؤقت ← تغيير كلمة المرور
 * ← تحديد مستوى (9/9 = المستوى 3) ← دروس المستوى الأخير ← اختبار
 * نهاية المستوى (رسوب 3/5 ثم نجاح 4/5) ← XP والأوسمة وإكمال المسار.
 */
class FullLearningJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_learning_journey_from_booking_to_path_graduate(): void
    {
        $this->seed(BadgeSeeder::class);
        $this->seed(CurriculumSeeder::class);

        // 1) الحجز العام يرحّل الفئة العمرية إلى تسجيل ولي الأمر.
        $this->post(route('public.booking.store'), [
            'name' => 'ولي أمر الرحلة',
            'email' => 'journey-parent@example.com',
            'age_group' => '10-12',
        ])->assertRedirect(route('parent.register'));

        // 2) تسجيل ولي الأمر يدخل فورًا إلى لوحته (بلا تأكيد بريد).
        $this->post(route('parent.register.store'), [
            'name' => 'ولي أمر الرحلة',
            'email' => 'journey-parent@example.com',
            'password' => 'journey-password-1',
            'password_confirmation' => 'journey-password-1',
        ])->assertRedirect(route('parent.dashboard'));
        $parent = User::where('email', 'journey-parent@example.com')->firstOrFail();

        // 3) إنشاء الطفل: اسم دخول وكلمة مؤقتة مولّدان، وإشعار لولي الأمر.
        $this->post(route('parent.children.store'), [
            'display_name' => 'بطل الرحلة',
            'age_group' => '10-12',
            'avatar' => 'avatar-2.png',
        ])->assertRedirect();
        $username = session('temporary_username');
        $temporaryPassword = session('temporary_password');
        $this->assertNotEmpty($username);
        $this->assertNotEmpty($temporaryPassword);
        $child = Child::where('parent_user_id', $parent->id)->firstOrFail();
        $this->assertSame(1, $parent->notifications()->count());
        $enrollment = Enrollment::where('child_id', $child->id)->firstOrFail();
        $this->assertNull($enrollment->start_level_id);

        // 4) دخول الطفل بالكلمة المؤقتة يجبره على تغييرها قبل أي محتوى.
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), [
            'role' => 'child',
            'identity' => $username,
            'password' => $temporaryPassword,
        ])->assertRedirect(route('password.change'));
        $this->get(route('learn.dashboard'))->assertRedirect(route('password.change'));
        $this->put(route('password.change.update'), [
            'password' => 'child-own-password-1',
            'password_confirmation' => 'child-own-password-1',
        ])->assertRedirect(route('learn.dashboard'));

        // 5) قبل تحديد المستوى الدروس مقفلة؛ 9/9 تعني البدء من المستوى 3.
        $placement = Assessment::where('path_version_id', $enrollment->path_version_id)
            ->where('kind', 'placement')->firstOrFail();
        $firstLesson = $this->lessonAt($enrollment, 1, 1);
        $this->get(route('learn.lessons.show', $firstLesson))->assertForbidden();
        $this->get(route('placement.start'))
            ->assertRedirect(route('learn.assessments.show', $placement));
        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answers($placement, 9),
        ])->assertSessionHas('assessment_result.start_level_position', 3);
        $this->assertSame(3, $enrollment->fresh()->startLevel->position);

        // دروس المستويات المتجاوزة تبقى مقفلة وخارج حساب التقدم.
        $this->get(route('learn.lessons.show', $firstLesson))->assertForbidden();

        // 6) إكمال دروس المستوى 3 الثلاثة: قراءة + تحدٍّ صحيح من أول مرة.
        // إجابات تحديات مستوى 3 (for/while) كما زرعها المنهج:
        // إصلاح for، متاهة، توقع while.
        $correctAnswers = [
            1 => ['line_id' => 'l1', 'replacement_id' => 'r1'],
            2 => ['commands' => ['right', 'right', 'right', 'down', 'down']],
            3 => ['option_id' => 'o1'],
        ];
        foreach ([1, 2, 3] as $position) {
            $lesson = $this->lessonAt($enrollment, 3, $position);
            $this->get(route('learn.lessons.show', $lesson))->assertOk();
            $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
            $this->post(route('learn.challenges.attempts.store', $lesson->challenge), [
                'request_key' => (string) Str::uuid(),
                ...$correctAnswers[$position],
            ])->assertSessionHas('challenge_result.is_correct', true)
                ->assertSessionHas('challenge_result.stars', 3);
        }
        $enrollment->refresh();
        $this->assertSame(30, $enrollment->xp_total); // 3 دروس × 10 XP
        $this->assertNull($enrollment->completed_at); // بانتظار اختبار النهاية
        $badgeCodes = $child->badges()->pluck('code')->all();
        $this->assertContains('first_lesson', $badgeCodes);
        $this->assertContains('bug_hunter', $badgeCodes);
        $this->assertNotContains('path_graduate', $badgeCodes);

        // 7) اختبار نهاية المستوى: 3/5 رسوب بلا XP، ثم 4/5 نجاح +30 XP.
        $levelEnd = Assessment::where('path_version_id', $enrollment->path_version_id)
            ->where('kind', 'level_end')
            ->whereHas('level', fn ($q) => $q->where('position', 3))
            ->firstOrFail();
        $this->post(route('learn.assessments.attempts.store', $levelEnd), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answers($levelEnd, 3),
        ])->assertSessionHas('assessment_result.passed', false);
        $this->assertSame(30, $enrollment->fresh()->xp_total);
        $this->assertNull($enrollment->fresh()->completed_at);

        $this->post(route('learn.assessments.attempts.store', $levelEnd), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answers($levelEnd, 4),
        ])->assertSessionHas('assessment_result.passed', true);
        $enrollment->refresh();
        $this->assertSame(60, $enrollment->xp_total);
        $this->assertNotNull($enrollment->completed_at);
        $badgeCodes = $child->badges()->pluck('code')->all();
        $this->assertContains('level_passer', $badgeCodes);
        $this->assertContains('path_graduate', $badgeCodes);
        $completedAt = $enrollment->completed_at;

        // إعادة النجاح لا تضاعف XP ولا تغيّر تاريخ إكمال المسار.
        $this->post(route('learn.assessments.attempts.store', $levelEnd), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answers($levelEnd, 5),
        ])->assertSessionHas('assessment_result.passed', true);
        $enrollment->refresh();
        $this->assertSame(60, $enrollment->xp_total);
        $this->assertTrue($completedAt->equalTo($enrollment->completed_at));

        // 8) ولي الأمر يرى تقدم 100% و9 نجوم؛ ولي أمر آخر يُرفض (IDOR).
        $this->actingAs($parent)
            ->get(route('parent.children.show', $child))
            ->assertOk()
            ->assertViewHas('progressPercent', 100)
            ->assertViewHas('stars', 9);
        $otherParent = User::factory()->parent()->create(['is_active' => true]);
        $this->actingAs($otherParent)
            ->get(route('parent.children.show', $child))
            ->assertForbidden();
    }

    public function test_booking_as_admin_or_child_redirects_to_own_dashboard_with_explanation(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($admin)->post(route('public.booking.store'), [
            'name' => 'مدير',
            'email' => 'admin-booking@example.com',
            'age_group' => '7-9',
        ])->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('status');

        $childUser = User::factory()->child()->create(['is_active' => true]);
        Child::factory()->create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => User::factory()->parent()->create(['is_active' => true])->id,
        ]);
        $this->actingAs($childUser)->post(route('public.booking.store'), [
            'name' => 'طفل',
            'email' => 'child-booking@example.com',
            'age_group' => '7-9',
        ])->assertRedirect(route('learn.dashboard'))
            ->assertSessionHas('status');
    }

    public function test_placement_start_enrolls_child_created_before_pathway_was_published(): void
    {
        $this->seed(CurriculumSeeder::class);
        $childUser = User::factory()->child()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $child = Child::factory()->create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => User::factory()->parent()->create(['is_active' => true])->id,
            'age_group' => '10-12',
        ]);
        $this->assertNull($child->enrollment);

        $this->actingAs($childUser)->get(route('placement.start'))
            ->assertRedirectToRoute('learn.assessments.show', [
                'assessment' => Assessment::where('kind', 'placement')
                    ->whereHas('pathVersion.pathway', fn ($q) => $q->where('age_group', '10-12'))
                    ->firstOrFail()->id,
            ]);
        $this->assertNotNull($child->fresh()->enrollment);
    }

    public function test_env_example_keeps_info_logging_visible_for_local_development(): void
    {
        $envExample = file_get_contents(base_path('.env.example'));
        // LOG_LEVEL=warning يخفي سجلات INFO (طلبات HTTP والدخول الناجح
        // والاستيراد) من laravel.log عند التثبيت النظيف؛ الافتراضي
        // المحلي يجب أن يُظهرها، والتحذير للإنتاج يبقى في التعليق.
        $this->assertMatchesRegularExpression('/^LOG_LEVEL=info$/m', $envExample);
    }

    private function lessonAt(Enrollment $enrollment, int $levelPosition, int $lessonPosition): Lesson
    {
        return Lesson::whereHas('level', fn ($q) => $q
            ->where('path_version_id', $enrollment->path_version_id)
            ->where('position', $levelPosition))
            ->where('position', $lessonPosition)
            ->with('challenge')
            ->firstOrFail();
    }

    /** إجابات بعدد صحيح محدد: أول N أسئلة صحيحة والباقي خاطئة. */
    private function answers(Assessment $assessment, int $correctCount): array
    {
        $answers = [];
        foreach ($assessment->questions()->with('options')->orderBy('position')->get() as $index => $question) {
            $chosen = $question->options->firstWhere('is_correct', $index < $correctCount);
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($assessment->id, $question->id, $chosen->id);
        }

        return $answers;
    }
}
