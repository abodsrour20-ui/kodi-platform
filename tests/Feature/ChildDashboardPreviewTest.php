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
 * معاينة لوحة الطفل من لوحة ولي الأمر (GET /parent/children/{child}/preview):
 * - زر «معاينة لوحة الطفل» على كل بطاقة طفل في لوحة ولي الأمر.
 * - المعاينة للعرض فقط: شريط واضح + زر عودة، وبلا روابط دروس ولا
 *   دعوة لاختبار تحديد المستوى ولا أي نموذج يغيّر حالة الطفل.
 * - ولي الأمر صاحب الحساب فقط (403 لغيره، وللطفل؛ والزائر إلى تسجيل الدخول).
 */
class ChildDashboardPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_dashboard_shows_preview_button_on_each_child_card(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childOne = $this->createChildFor($parent, 'طفل أول');
        $childTwo = $this->createChildFor($parent, 'طفل ثانٍ');

        $response = $this->actingAs($parent)->get('/parent');

        $response->assertOk();
        $response->assertSee('معاينة لوحة الطفل');
        $response->assertSee(route('parent.children.preview', $childOne), false);
        $response->assertSee(route('parent.children.preview', $childTwo), false);
        $response->assertSee('طفل أول');
        $response->assertSee('طفل ثانٍ');
    }

    public function test_parent_can_preview_own_child_read_only(): void
    {
        [$childUser, $parent, $enrollment, $placement] = $this->createPlacementScenario();

        // قبل التحديد: المعاينة تعرض اللوحة بلا دعوة لاختبار تحديد المستوى.
        $this->actingAs($parent)->get(route('parent.children.preview', $enrollment->child))
            ->assertOk()
            ->assertSee('أنت تعاين لوحة طفلك طفل اختبار — معاينة للعرض فقط')
            ->assertSee('العودة إلى لوحتي')
            ->assertSee(route('parent.dashboard'), false)
            ->assertSee('مسار الاختبار')
            ->assertDontSee('ابدأ اختبار تحديد المستوى');

        // بعد إتمام التحديد: دروس المستوى الثاني ظاهرة كعناوين فقط، بلا روابط.
        $this->actingAs($childUser)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $this->answersFor($placement, 6),
            ])
            ->assertRedirect();

        $levelTwoLesson = $enrollment->pathVersion->levels()
            ->where('position', 2)->firstOrFail()->lessons()->firstOrFail();

        $this->actingAs($parent)->get(route('parent.children.preview', $enrollment->child))
            ->assertOk()
            ->assertSee('أنت تعاين لوحة طفلك طفل اختبار — معاينة للعرض فقط')
            ->assertSee($levelTwoLesson->title)
            ->assertSee('0 XP')
            ->assertDontSee('/learn/lessons/')
            ->assertDontSee('video-progress')
            ->assertDontSee('ابدأ الدرس')
            ->assertDontSee('راجع الدرس');
    }

    public function test_parent_cannot_preview_another_parents_child(): void
    {
        [$childUser, $parent, $enrollment, $placement] = $this->createPlacementScenario();
        $otherParent = User::factory()->parent()->create(['is_active' => true]);

        $this->actingAs($otherParent)
            ->get(route('parent.children.preview', $enrollment->child))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [$childUser, $parent, $enrollment, $placement] = $this->createPlacementScenario();

        $this->get(route('parent.children.preview', $enrollment->child))
            ->assertRedirect(route('login'));
    }

    public function test_child_cannot_preview(): void
    {
        [$childUser, $parent, $enrollment, $placement] = $this->createPlacementScenario();

        $this->actingAs($childUser)
            ->get(route('parent.children.preview', $enrollment->child))
            ->assertForbidden();
    }

    public function test_preview_of_child_without_enrollment_shows_waiting_state(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $child = $this->createChildFor($parent, 'طفل بلا مسار');

        $this->actingAs($parent)->get(route('parent.children.preview', $child))
            ->assertOk()
            ->assertSee('أنت تعاين لوحة طفلك طفل بلا مسار — معاينة للعرض فقط')
            ->assertSee('العودة إلى لوحتي')
            ->assertSee('مسارك التعليمي قيد التجهيز');
    }

    private function createChildFor(User $parent, string $displayName): Child
    {
        $childUser = User::factory()->child()->create([
            'name' => $displayName,
            'email' => null,
            'username' => 'hero-'.fake()->unique()->numberBetween(1, 999999),
            'password' => 'temporary-password',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        return Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => $displayName,
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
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
            Option::create(['question_id' => $question->id, 'label' => 'الإجابة الصحيحة', 'is_correct' => true, 'position' => 1]);
            Option::create(['question_id' => $question->id, 'label' => 'إجابة خاطئة', 'is_correct' => false, 'position' => 2]);
        }

        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => null,
            'xp_total' => 0,
        ]);

        return [$user, $parent, $enrollment, $placement];
    }

    private function answersFor(Assessment $placement, int $correctCount): array
    {
        $answers = [];

        foreach ($placement->questions()->orderBy('position')->get() as $position => $question) {
            $option = $question->options()
                ->where('is_correct', $position < $correctCount)
                ->orderBy('position')
                ->firstOrFail();
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $option->id);
        }

        return $answers;
    }
}
