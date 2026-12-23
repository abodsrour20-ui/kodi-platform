<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * دمج التصميم المعتمد (KODI.html) في Laravel + لوحة المدير
 * الحقيقية (2026-11-26): الصفحات العامة تحمل علامات التصميم الجديد
 * (mint + الشعار + سطر الحقوق)، ولوحة المدير تعرض أرقامًا حقيقية من
 * قاعدة البيانات فقط، وخريطة فيديوهات يوتيوب تغطي الدروس الـ 27.
 */
class KodiDesignIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_has_approved_mint_design_markers(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('#EAFBF6', false);
        $response->assertSee('images/kodi-logo.png', false);
        // المؤشر المنزلق أُزيل من التصميم (قرار كيمو — إزالة لا إصلاح):
        // الحبّة النشطة الممتلئة + التحويم تشيران للحالة أصلًا.
        $response->assertDontSee('navIndicator', false);
        $response->assertSee('حوّل شغف طفلك بالشاشات');
        // العنوان سطران في التصميم المعتمد v3: «حوّل شغف طفلك بالشاشات» /
        // «إلى إبداع برمجي حقيقي» — و«إبداع برمجي» داخل span ملوّن.
        $response->assertSee('إبداع برمجي');
        $response->assertSee('images/hero-boy.webp', false);
        $response->assertSee('مشروع م.عبدالله سرور');
        $response->assertSee('م.أحمد هاشم');
    }

    public function test_public_pages_return_ok_with_footer_credit(): void
    {
        foreach (['/pathways', '/how-it-works', '/booking'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('مشروع م.عبدالله سرور')
                ->assertSee('images/kodi-logo.png', false);
        }
    }

    public function test_pathways_page_has_games_and_youtube_links(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/pathways');

        $response->assertOk();
        $response->assertSee('العب وتعلّم');
        $response->assertSee('game-seq79', false);
        $response->assertSee('game-pattern79', false);
        $response->assertSee('game-cond79', false);
        $response->assertSee('game-print1012', false);
        $response->assertSee('game-if1012', false);
        $response->assertSee('game-loops1012', false);
        $response->assertSee('game-lists1315', false);
        $response->assertSee('game-algo1315', false);
        $response->assertSee('game-java1315', false);
        $response->assertSee('js/kodi-games.js', false);
        // روابط يوتيوب فقط (target _blank) — لا تضمين داخل الصفحة.
        $response->assertSee('https://www.youtube.com/watch?v=-iTKXb6OmCA', false);
        $response->assertSee('https://www.youtube.com/watch?v=X7Zr-InRQd4', false);
        $response->assertSee('https://www.youtube.com/watch?v=JWfDQ4YgKRY', false);
        $response->assertSee('target="_blank"', false);
        $response->assertDontSee('<iframe', false);
    }

    public function test_admin_dashboard_shows_real_counts_and_empty_weekly_state(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->seed(CurriculumSeeder::class);
        $this->actingAs($admin);

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('نظرة عامة على المنصة');
        $response->assertSee('إحصائيات المنصة');
        $response->assertSee('الأطفال المسجلون');
        $response->assertSee('الدروس المنشورة');
        $response->assertSee('أولياء الأمور');
        $response->assertSee('الأوسمة الممنوحة');
        // 27 درسًا مزروعة فعلًا — الرقم من قاعدة البيانات لا من نص ثابت.
        $response->assertSee('<p class="mt-3 text-4xl font-black text-[#0F2A2E]" dir="ltr">27</p>', false);
        $response->assertSee('حالة المسارات التعليمية');
        $response->assertSee('منشور');
        // بلا أي إكمال: حالة «لا توجد بيانات» بدل أرقام مختلَقة.
        $response->assertSee('لا توجد بيانات نشاط بعد');
        $response->assertDontSee('342');
        $response->assertDontSee('1,290');
    }

    /**
     * مسار فيه v1 منشورة + v2 مسودة — صف «حالة المسارات»
     * يعرض v2 «مسودة» (رقم وحالة من النسخة نفسها)، لا «منشور».
     */
    public function test_admin_dashboard_pathway_status_shows_latest_version_draft(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->seed(CurriculumSeeder::class);
        $this->actingAs($admin);

        $pathway = Pathway::where('age_group', '7-9')->firstOrFail();
        $pathway->versions()->where('version_no', 1)->update(['status' => 'archived']);
        PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 2,
            'status' => 'draft',
        ]);

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('v2', false);
        $content = $response->getContent();
        // مساران آخران ما زالت v1 منشورة فيهما → شارتا «منشور» فقط،
        // وشارة «مسودة» واحدة (v2)؛ قبل الإصلاح كانت 3 «منشور» و0 «مسودة».
        $this->assertSame(2, substr_count($content, 'منشور v'));
        $this->assertSame(1, substr_count($content, 'مسودة v'));
    }

    public function test_admin_dashboard_weekly_chart_uses_real_completions(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->seedScenarioWithCompletions(completedLessons: 2);
        $this->actingAs($admin);

        $response = $this->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertDontSee('لا توجد بيانات نشاط بعد');
        $response->assertSee('<svg', false);
        $response->assertSee('نشاط إتمام الدروس والتحديات الأسبوعي');
        $response->assertSee('درسان');
    }

    public function test_video_config_map_has_exactly_27_valid_youtube_ids(): void
    {
        $map = config('kodi_videos');

        $this->assertCount(27, $map);

        foreach ($map as $key => $entry) {
            $this->assertMatchesRegularExpression('/^masar-(7-9|10-12|13-15):[1-3]:[1-3]$/', $key);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{11}$/', $entry['id']);
            $this->assertContains($entry['language'], ['ar', 'en']);
            $this->assertNotEmpty($entry['video_title']);
        }
    }

    public function test_lesson_page_shows_youtube_link_button_without_player(): void
    {
        $this->seed(CurriculumSeeder::class);
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $lesson = Lesson::query()
            ->whereHas('level', fn ($q) => $q->where('position', 1))
            ->where('position', 1)
            ->whereHas('level.pathVersion.pathway', fn ($q) => $q->where('slug', 'masar-7-9'))
            ->firstOrFail();
        $this->actingAs($admin);

        $response = $this->get(route('learn.lessons.show', $lesson));

        $response->assertOk();
        $response->assertSee('https://www.youtube.com/watch?v=-iTKXb6OmCA', false);
        $response->assertSee('شاهد فيديو الدرس على يوتيوب');
        $response->assertSee('target="_blank"', false);
        $response->assertDontSee('<video', false);
        $response->assertDontSee('<iframe', false);
    }

    public function test_logo_file_exists_and_is_referenced(): void
    {
        $this->assertFileExists(public_path('images/kodi-logo.png'));
        $this->assertSame('image/png', mime_content_type(public_path('images/kodi-logo.png')));

        $this->get('/')->assertOk()->assertSee('images/kodi-logo.png', false);
        $this->get('/login')->assertOk()->assertSee('images/kodi-logo.png', false);
    }

    public function test_footer_credit_present_on_app_layout(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('مشروع م.عبدالله سرور')
            ->assertSee('م.أحمد هاشم');
    }

    private function seedScenarioWithCompletions(int $completedLessons): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'design-test-path',
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $pathVersion->id,
            'title' => 'مستوى تجريبي',
            'position' => 1,
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 20,
        ]);

        for ($i = 1; $i <= $completedLessons; $i++) {
            $lesson = Lesson::create([
                'level_id' => $level->id,
                'title' => "درس {$i}",
                'body' => 'محتوى الدرس',
                'code_language' => 'python',
                'reward_xp' => 10,
                'position' => $i,
            ]);
            LessonProgress::create([
                'enrollment_id' => $enrollment->id,
                'lesson_id' => $lesson->id,
                'completed_at' => now(),
                'xp_awarded' => true,
            ]);
        }
    }
}
