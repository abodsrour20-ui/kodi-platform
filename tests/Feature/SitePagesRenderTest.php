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
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * عرض صفحات الموقع واللوحات:
 * 1) صفحات ولي الأمر/الطفل كانت بلا تنسيقات (صيغ بلا أي كلاس).
 * 2) اختبار تحديد المستوى لم يكن قابلًا للاكتشاف (لا رابط عام).
 * 3) عنوان الهيرو كان يلتف إلى 3 أسطر بدل سطرين.
 * 4) اللوحات حسب الدور + فحص صفحات الموقع + خطافات الحركة.
 */
class SitePagesRenderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Release-3: سكربت Tailwind CDN أُزيل من القوالب الثلاثة — كل الأنماط
     * من بناء Vite المحلي فقط (أثبت فحص الحظر تطابق التصيير)، فلا طلبات
     * خارجية فاشلة بلا إنترنت. الصفحات يجب أن تحمل رابط بناء Vite
     * وألا تحمل أي إشارة إلى CDN.
     */
    public function test_app_layout_pages_use_local_vite_stylesheet_without_cdn(): void
    {
        [$parent, $childUser, $child] = $this->createChildAccount();
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->actingAs($parent)->get('/parent')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($parent)->get('/parent/children')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($parent)->get('/parent/children/create')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($parent)->get("/parent/children/{$child->id}")->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
    }

    public function test_parent_children_pages_render_styled(): void
    {
        [$parent, $childUser, $child] = $this->createChildAccount();

        $this->actingAs($parent)->get('/parent/children/create')->assertOk()
            ->assertSee('class="card', false)
            ->assertSee('kody-input', false)
            ->assertSee('class="button"', false);

        $this->actingAs($parent)->get("/parent/children/{$child->id}")->assertOk()
            ->assertSee('class="card', false)
            ->assertSee('class="button"', false);

        $this->actingAs($parent)->get("/parent/children/{$child->id}/edit")->assertOk()
            ->assertSee('kody-input', false)
            ->assertSee('class="button"', false);

        $this->actingAs($parent)->get('/parent/children')->assertOk()
            ->assertSee('class="card', false);
    }

    public function test_hero_headline_is_exactly_two_block_lines(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<span class="block">حوّل شغف طفلك بالشاشات</span>', false);
        $response->assertSee('<span class="block">إلى <span class="text-brand-blue">إبداع برمجي</span> حقيقي</span>', false);
        $response->assertDontSee('حوّل شغف طفلك بالشاشات<br>', false);
        // خطافات العدّ التصاعدي على الأرقام الحقيقية (قاعدة فارغة → 0).
        $response->assertSee('data-count-up', false);
        $response->assertSee('data-target="0"', false);
    }

    public function test_hero_count_up_targets_match_real_stats_after_seeding(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('data-target="3"', false);
        $response->assertSee('data-target="9"', false);
        $response->assertSee('data-target="27"', false);
    }

    public function test_placement_entry_points(): void
    {
        // الزائر: يوجَّه لتسجيل الدخول، والرابط ظاهر في الصفحة الرئيسية.
        $this->get('/placement')->assertRedirect(route('login'));
        $this->get('/')->assertOk()->assertSee(route('placement.start'), false);
        $this->get('/how-it-works')->assertOk()->assertSee(route('placement.start'), false);

        // ولي الأمر والمدير: إلى لوحتيهما.
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($parent)->get('/placement')->assertRedirect(route('parent.dashboard'));
        $this->actingAs($admin)->get('/placement')->assertRedirect(route('admin.dashboard'));

        // طفل بلا نتيجة تحديد: إلى صفحة الاختبار مباشرة.
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario();
        $this->actingAs($childUser)->get('/placement')
            ->assertRedirect(route('learn.assessments.show', $placement));

        // طفل أتمّ التحديد: إلى لوحة التعلم.
        $enrollment->update(['start_level_id' => $enrollment->pathVersion->levels()->where('position', 2)->firstOrFail()->id]);
        $this->actingAs($childUser)->get('/placement')->assertRedirect(route('learn.dashboard'));
    }

    public function test_placement_flow_completes_end_to_end(): void
    {
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario();

        $this->actingAs($childUser)->get(route('learn.assessments.show', $placement))
            ->assertOk()
            ->assertSee('سؤال 1')
            ->assertSee('سؤال 9');

        $this->actingAs($childUser)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $this->answersFor($placement, 6),
            ])
            ->assertRedirect(route('learn.assessments.show', $placement))
            ->assertSessionHas('assessment_result.start_level_position', 2);

        $this->assertSame(2, $enrollment->fresh()->startLevel->position);

        // بعد التحديد: لوحة التعلم تعرض الدروس دون مطالبة بالاختبار.
        $this->actingAs($childUser)->get('/learn')->assertOk()
            ->assertDontSee('ابدأ اختبار تحديد المستوى');
    }

    public function test_dashboards_render_per_role_and_guests_are_redirected(): void
    {
        // الضيوف أولًا (قبل أي actingAs — فهو يبقى مسجّلًا حتى نهاية الاختبار).
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/parent')->assertRedirect(route('login'));
        $this->get('/learn')->assertRedirect(route('login'));

        $admin = User::factory()->admin()->create(['is_active' => true]);
        $parent = User::factory()->parent()->create(['is_active' => true]);
        [$childUser, $enrollment, $placement] = $this->createPlacementScenario();

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($parent)->get('/parent')->assertOk()
            ->assertSee('/build/assets/', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->actingAs($childUser)->get('/learn')->assertOk()
            ->assertSee('ابدأ اختبار تحديد المستوى');
    }

    public function test_motion_hooks_present_and_no_cursor_follower(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('data-count-up', false);
        $response->assertSee('float-slow', false);
        // الحركة ملفات عادية تُحمَّل مباشرة دون بناء Vite (2026-11-27).
        $response->assertSee('css/kodi-motion.css', false);
        $response->assertSee('js/kodi-motion.js', false);

        $js = file_get_contents(public_path('js/kodi-motion.js'));
        $css = file_get_contents(public_path('css/kodi-motion.css'));

        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString('page-hidden', $js);
        $this->assertStringContainsString('requestAnimationFrame', $js);
        $this->assertStringContainsString('@keyframes float-slow', $css);
        $this->assertStringContainsString('.reveal', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
        $this->assertStringNotContainsString('mousemove', $js);
        $this->assertStringNotContainsString('mousemove', $css);
    }

    public function test_full_site_pages_have_no_server_errors(): void
    {
        // بلا زرع للمنهج هنا: سيناريو التحديد ينشئ مسار 10-12، وزرع المنهج
        // سيصطدم به (age_group فريد) — المسار المنشأ يكفي للفحص.
        $admin = User::factory()->admin()->create(['is_active' => true]);
        [$parent, $childUser, $child] = $this->createChildAccount();
        [$placedChildUser, $enrollment, $placement] = $this->createPlacementScenario();
        $levelTwo = $enrollment->pathVersion->levels()->where('position', 2)->firstOrFail();
        $levelTwoLesson = $levelTwo->lessons()->firstOrFail();
        $levelOneLesson = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail()->lessons()->firstOrFail();
        $pathway = Pathway::firstOrFail();

        // الحجز (كزائر، قبل أي actingAs) يحوّل إلى تسجيل ولي الأمر دون تخزين.
        $this->post('/booking', [
            'name' => 'ولي أمر',
            'email' => 'parent@example.test',
            'age_group' => '10-12',
        ])->assertRedirect(route('parent.register'));

        // [المسار، المستخدم، الحالة المتوقعة]
        $rows = [
            ['/', null, 200],
            ['/pathways', null, 200],
            ['/how-it-works', null, 200],
            ['/booking', null, 200],
            ['/login', null, 200],
            ['/parent/register', null, 200],
            ['/forgot-password', null, 200],
            ['/placement', null, 302],
            ['/admin', $admin, 200],
            ['/admin/reports', $admin, 200],
            ['/admin/users', $admin, 200],
            // عرض مستخدم مدير يرجع 404 قصدًا (العرض لولي الأمر/الطفل فقط).
            ['/admin/users/'.$parent->id, $admin, 200],
            ['/admin/pathways', $admin, 200],
            ['/admin/pathways/'.$pathway->id.'/versions', $admin, 200],
            ['/admin/levels', $admin, 200],
            ['/admin/lessons', $admin, 200],
            ['/admin/challenges', $admin, 200],
            ['/admin/quizzes', $admin, 200],
            ['/parent', $parent, 200],
            ['/parent/children', $parent, 200],
            ['/parent/children/create', $parent, 200],
            ["/parent/children/{$child->id}", $parent, 200],
            ["/parent/children/{$child->id}/edit", $parent, 200],
            ['/learn', $placedChildUser, 200],
            [route('learn.assessments.show', $placement), $placedChildUser, 200],
            [route('learn.lessons.show', $levelOneLesson), $placedChildUser, 403],
            ['/password/change', $childUser, 200],
        ];

        foreach ($rows as [$uri, $user, $expected]) {
            $request = $user ? $this->actingAs($user) : $this;
            $status = $request->get($uri)->status();
            $this->assertSame($expected, $status, "GET {$uri} as ".($user ? $user->role : 'guest')." expected {$expected}, got {$status}");
            $this->assertNotEquals(500, $status, "GET {$uri} returned 500");
        }

        // بعد إتمام التحديد: درس المستوى الثاني يفتح.
        $this->actingAs($placedChildUser)
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => $this->answersFor($placement, 6),
            ])
            ->assertRedirect();
        $this->actingAs($placedChildUser)->get(route('learn.lessons.show', $levelTwoLesson))->assertOk();
    }

    private function createChildAccount(): array
    {
        $parent = User::factory()->parent()->create([
            'email' => 'parent-'.fake()->unique()->numberBetween(1, 999999).'@example.test',
            'is_active' => true,
        ]);
        $childUser = User::factory()->child()->create([
            'name' => 'طفل تجريبي',
            'email' => null,
            'username' => 'hero-'.fake()->unique()->numberBetween(1, 999999),
            'password' => 'temporary-password',
            'must_change_password' => true,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل تجريبي',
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

        return [$user, $enrollment, $placement];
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
