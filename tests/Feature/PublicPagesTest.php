<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * اختبار الصفحات العامة للمنصة (الواجهة التسويقية بـ Tailwind CDN).
 * يثبت أن كل صفحة عامة ترجع 200 وتحتوي أقسامها الأساسية،
 * وأن نموذج الحجز يحوّل إلى تسجيل ولي الأمر الحالي دون تخزين بيانات.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pathways_page_shows_seeded_lesson_titles_for_all_three_pathways(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/pathways');

        $response->assertOk();
        // عناوين دروس حقيقية من قاعدة البيانات، لا نصوص مكتوبة يدويًا في الصفحة.
        $response->assertSee('رتّب الخطوات');
        $response->assertSee('عرض أول رسالة');
        $response->assertSee('أول برنامج Java');
    }

    public function test_home_stats_are_dynamic_from_published_versions(): void
    {
        // بدون بيانات منشورة: الأرقام صفر — لو كانت مكتوبة يدويًا لظهرت 3/9/27.
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('<dd class="order-1 mt-1 text-3xl font-black text-brand-blue" data-count-up data-target="0">0</dd>', false);

        // بعد الزرع: الأرقام تساوي العدّ الفعلي من النسخ المنشورة.
        $this->seed(CurriculumSeeder::class);

        $publishedVersionIds = PathVersion::where('status', 'published')->pluck('id');
        $levelIds = Level::whereIn('path_version_id', $publishedVersionIds)->pluck('id');
        $expected = [
            Pathway::whereHas('publishedVersion')->count(),
            $levelIds->count(),
            Lesson::whereIn('level_id', $levelIds)->count(),
        ];

        $response = $this->get('/');
        $response->assertOk();
        foreach ($expected as $count) {
            $response->assertSee('<dd class="order-1 mt-1 text-3xl font-black text-brand-blue" data-count-up data-target="'.$count.'">'.$count.'</dd>', false);
        }
    }

    public function test_home_page_returns_ok_and_contains_key_sections(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('كودي');
        $response->assertSee('احجز الآن');
        $response->assertSee('المسارات التعليمية');
        $response->assertSee('الأسئلة الشائعة');
        $response->assertSee('كيف تبدأ رحلتك؟');
    }

    public function test_pathways_page_returns_ok_and_lists_all_three_pathways(): void
    {
        $response = $this->get('/pathways');

        $response->assertOk();
        $response->assertSee('المستكشف الصغير');
        $response->assertSee('المبرمج الصاعد');
        $response->assertSee('المبدع التقني');
        $response->assertSee('اختبار تحديد المستوى');
    }

    public function test_how_it_works_page_returns_ok_and_covers_all_roles(): void
    {
        $response = $this->get('/how-it-works');

        $response->assertOk();
        $response->assertSee('رحلة الطفل');
        $response->assertSee('رحلة ولي الأمر');
        $response->assertSee('رحلة المدير');
        $response->assertSee('اختبار تحديد المستوى');
    }

    public function test_public_pages_use_contrast_safe_colours_and_visible_focus(): void
    {
        // NFR-04: تباين 4.5:1 للنص العادي و3:1 للنص الكبير. الأبيض على
        // #10B981 (2.54:1) وعلى #0EA5E9 (2.77:1) وعلى #34D399 (1.92:1)
        // وعلى #A78BFA (2.72:1) راسب — فلا يجوز أن تظهر هذه التدرجات
        // الفاتحة خلف نص أبيض في الصفحات العامة.
        foreach (['/', '/pathways', '/how-it-works', '/booking'] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertDontSee('to-brand-sky');
            $response->assertDontSee('from-emerald-500 to-emerald-400');
            $response->assertDontSee('to-emerald-400');
            $response->assertDontSee('to-violet-400');
            $response->assertDontSee('hover:bg-emerald-600');
            // قاعدة تركيز مرئية للتنقل بلوحة المفاتيح.
            $response->assertSee(':focus-visible', false);
        }
    }

    public function test_booking_page_returns_ok_and_form_redirects_to_parent_register(): void
    {
        $response = $this->get('/booking');

        $response->assertOk();
        $response->assertSee('نموذج الحجز');

        $response = $this->post('/booking', [
            'name' => 'ولي أمر تجريبي',
            'email' => 'parent@example.com',
            'age_group' => '10-12',
        ]);

        $response->assertRedirect(route('parent.register'));
    }

    public function test_booking_rejects_invalid_age_group(): void
    {
        $response = $this->post('/booking', [
            'name' => 'ولي أمر تجريبي',
            'email' => 'parent@example.com',
            'age_group' => '99',
        ]);

        $response->assertSessionHasErrors('age_group');
    }
}
