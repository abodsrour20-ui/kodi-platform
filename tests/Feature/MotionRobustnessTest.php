<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Motion يعمل دون بناء Vite (2026-11-27): الحركة كانت تعيش فقط في
 * حزمة Vite (resources/js/app.js) فلا تعمل حتى ينجح `npm run build`.
 * نُقلت الآن إلى ملفين عاديين public/js/kodi-motion.js و
 * public/css/kodi-motion.css يُحمَّلان بوسمي <script>/<link> مباشرة
 * في كل التخطيطات (app / public / admin)، وأُزيلت من app.js.
 */
class MotionRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private function assertMotionTagsPresent($response): void
    {
        $response->assertSee('css/kodi-motion.css', false);
        $response->assertSee('js/kodi-motion.js', false);
    }

    public function test_home_page_loads_motion_script_and_stylesheet(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/');

        $response->assertOk();
        $this->assertMotionTagsPresent($response);
    }

    public function test_login_page_loads_motion_script_and_stylesheet(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $this->assertMotionTagsPresent($response);
    }

    public function test_pathways_page_loads_motion_script_and_stylesheet(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/pathways');

        $response->assertOk();
        $this->assertMotionTagsPresent($response);
    }

    public function test_child_dashboard_loads_motion_script_and_stylesheet(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'username' => 'motion-child',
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

        $response = $this->actingAs($childUser)->get('/learn');

        $response->assertOk();
        $this->assertMotionTagsPresent($response);
    }

    public function test_home_count_up_targets_are_the_real_seeded_stats(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/');

        $response->assertOk();
        // الأرقام الحقيقية من قاعدة البيانات: 3 مسارات / 9 مستويات / 27 درسًا.
        $response->assertSee('data-count-up data-target="3"', false);
        $response->assertSee('data-count-up data-target="9"', false);
        $response->assertSee('data-count-up data-target="27"', false);
    }

    public function test_hero_illustration_has_slow_float_class(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('float-slow', false);
        $response->assertSee('images/hero-boy.webp', false);
    }

    public function test_motion_files_exist_in_public_directory(): void
    {
        $this->assertFileExists(public_path('js/kodi-motion.js'));
        $this->assertFileExists(public_path('css/kodi-motion.css'));
    }

    public function test_motion_js_contains_transition_reveal_and_count_up_logic(): void
    {
        $js = file_get_contents(public_path('js/kodi-motion.js'));

        $this->assertStringContainsString('page-transition', $js);
        $this->assertStringContainsString('page-hidden', $js);
        $this->assertStringContainsString('220', $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString('reveal', $js);
        $this->assertStringContainsString('is-visible', $js);
        $this->assertStringContainsString('data-count-up', $js);
        $this->assertStringContainsString('data-target', $js);
        $this->assertStringContainsString('prefers-reduced-motion', $js);
        // حارس التهيئة المزدوجة.
        $this->assertStringContainsString('__kodiMotionInitialized', $js);
        $this->assertStringContainsString('data-kodi-motion', $js);
        // لا متتبّع مؤشر إطلاقًا.
        $this->assertStringNotContainsString("addEventListener('mousemove'", $js);
        $this->assertStringNotContainsString('addEventListener("mousemove"', $js);
    }

    public function test_motion_css_contains_the_classes_used_by_the_views(): void
    {
        $css = file_get_contents(public_path('css/kodi-motion.css'));

        $this->assertStringContainsString('.float-slow', $css);
        $this->assertStringContainsString('@keyframes float-slow', $css);
        $this->assertStringContainsString('main.page-transition', $css);
        $this->assertStringContainsString('main.page-hidden', $css);
        $this->assertStringContainsString('.reveal', $css);
        $this->assertStringContainsString('.reveal.is-visible', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function test_app_js_no_longer_contains_the_motion_block(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));

        // زر إظهار/إخفاء كلمة المرور بقي في app.js.
        $this->assertStringContainsString('data-password-toggle', $js);

        // كتلة الحركة أُزيلت بالكامل.
        $this->assertStringNotContainsString('page-transition', $js);
        $this->assertStringNotContainsString('page-hidden', $js);
        $this->assertStringNotContainsString('IntersectionObserver', $js);
        $this->assertStringNotContainsString('data-count-up', $js);
        $this->assertStringNotContainsString('runCountUp', $js);
        // ملاحظة: 'data-target' وحدها تبقى — يستعملها زر إظهار/إخفاء
        // كلمة المرور (getAttribute('data-target'))، وليست من الحركة.
        $this->assertStringNotContainsString('prefers-reduced-motion', $js);
        $this->assertStringNotContainsString('float-slow', $js);
    }
}
