<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * دمج التصميم المعتمد: رابط «لوحتي» في التنقل
 * يُحلّ حسب دور المستخدم المسجّل دخوله — مدير → لوحة المدير،
 * ولي أمر → لوحة ولي الأمر، طفل → لوحة التعلم — ولا يظهر للضيوف إطلاقًا.
 * يُفحص في كلا التخطيطين (العام public + لوحات التطبيق app)، إضافةً إلى
 * إعادة توجيه الدخول حسب الدور، وعرض الصفحات المدمجة بتصميم v3.
 */
class RoleBasedDashboardNavTest extends TestCase
{
    use RefreshDatabase;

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

    private function seedChildDashboard(User $childUser): void
    {
        $child = $childUser->childProfile;
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'nav-test-path',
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
        Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس تجريبي',
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);
    }

    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $response = $this->post('/login', [
            'identity' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_parent_login_redirects_to_parent_dashboard(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        $response = $this->post('/login', [
            'identity' => $parent->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('parent.dashboard'));
    }

    public function test_child_login_redirects_to_learn_dashboard(): void
    {
        $childUser = $this->createChildWithActiveParent();

        $response = $this->post('/login', [
            'identity' => $childUser->username,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('learn.dashboard'));
    }

    public function test_guest_sees_no_dashboard_link_on_public_pages(): void
    {
        foreach (['/', '/pathways', '/how-it-works', '/booking'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('لوحتي')
                ->assertSee('تسجيل الدخول');
        }
    }

    public function test_public_layout_dashboard_link_resolves_per_role(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = $this->createChildWithActiveParent();

        // المدير: «لوحتي» → لوحة المدير فقط.
        $this->actingAs($admin)->get('/pathways')
            ->assertOk()
            ->assertSee('لوحتي')
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('href="'.route('parent.dashboard').'"', false)
            ->assertDontSee('href="'.route('learn.dashboard').'"', false);

        // ولي الأمر: «لوحتي» → لوحة ولي الأمر فقط.
        $this->actingAs($parent)->get('/pathways')
            ->assertOk()
            ->assertSee('لوحتي')
            ->assertSee('href="'.route('parent.dashboard').'"', false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('href="'.route('learn.dashboard').'"', false);

        // الطفل: «لوحتي» → لوحة التعلم فقط.
        $this->actingAs($childUser)->get('/pathways')
            ->assertOk()
            ->assertSee('لوحتي')
            ->assertSee('href="'.route('learn.dashboard').'"', false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('href="'.route('parent.dashboard').'"', false);
    }

    public function test_app_layout_dashboard_link_resolves_per_role(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = $this->createChildWithActiveParent();

        // المدير (صفحة درس — تخطيط التطبيق، والمدير مخوّل لعرضها): «لوحة المدير».
        $this->seed(CurriculumSeeder::class);
        $lesson = Lesson::query()
            ->whereHas('level', fn ($q) => $q->where('position', 1))
            ->where('position', 1)
            ->whereHas('level.pathVersion.pathway', fn ($q) => $q->where('slug', 'masar-7-9'))
            ->firstOrFail();
        $this->actingAs($admin)->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('لوحة المدير')
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('href="'.route('learn.dashboard').'"', false);

        // ولي الأمر (لوحته — تخطيط التطبيق): «لوحة ولي الأمر».
        $this->actingAs($parent)->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('لوحة ولي الأمر')
            ->assertSee('href="'.route('parent.dashboard').'"', false)
            ->assertDontSee('href="'.route('learn.dashboard').'"', false);

        // الطفل (صفحة تغيير كلمة المرور — تخطيط التطبيق): «لوحتي».
        $this->actingAs($childUser)->get(route('password.change'))
            ->assertOk()
            ->assertSee('لوحتي')
            ->assertSee('href="'.route('learn.dashboard').'"', false)
            ->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_child_dashboard_renders_with_v3_design(): void
    {
        $childUser = $this->createChildWithActiveParent();
        $this->seedChildDashboard($childUser);

        $this->actingAs($childUser)->get(route('learn.dashboard'))
            ->assertOk()
            ->assertSee('مرحبًا بطلنا')
            ->assertSee('رحلة التعلم')
            ->assertSee('أوسمتي')
            ->assertSee('درس تجريبي');
    }

    public function test_parent_dashboard_renders_with_v3_design(): void
    {
        $childUser = $this->createChildWithActiveParent();
        $parent = $childUser->childProfile->parent;

        $this->actingAs($parent)->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('لوحة ولي الأمر')
            ->assertSee('حسابات الأطفال')
            ->assertSee('بطلنا')
            ->assertSee('إضافة طفل جديد')
            ->assertSee('ماذا تستطيع أن تفعل من هنا؟');
    }

    public function test_integrated_pages_render_with_v3_design(): void
    {
        $this->seed(CurriculumSeeder::class);

        // الرئيسية: رسمة البطل + العنوان بسطرين + وسم البيانات التجريبية.
        $this->get('/')
            ->assertOk()
            ->assertSee('images/hero-boy.webp', false)
            ->assertSee('حوّل شغف طفلك بالشاشات')
            ->assertSee('بيانات تجريبية للمعاينة');

        // المسارات: 27 رابط يوتيوب بالضبط + زر الفيديو + شارة الفيديو العام + الألعاب.
        $pathways = $this->get('/pathways')->assertOk();
        $this->assertSame(27, substr_count($pathways->getContent(), 'https://www.youtube.com/watch?v='));
        $pathways->assertSee('فيديو عام للمستوى')
            ->assertSee('images/robot-pathways.webp', false)
            ->assertSee('js/kodi-games.js', false)
            ->assertSee('العب وتعلّم');

        // كيف نتعلم: رسمات الرحلات الثلاث.
        $this->get('/how-it-works')
            ->assertOk()
            ->assertSee('images/journey-child.webp', false)
            ->assertSee('images/journey-parent.webp', false)
            ->assertSee('images/journey-admin.webp', false)
            ->assertSee('رحلة الطفل')
            ->assertSee('رحلة ولي الأمر')
            ->assertSee('رحلة المدير');

        // صفحات المصادقة: اللوحات المصورة + قواعد كلمة المرور (min:8 + confirmed فقط).
        $this->get('/login')
            ->assertOk()
            ->assertSee('images/auth-login.webp', false)
            ->assertSee('مرحبًا بعودتك إلى منصة كودي التعليمية');
        $this->get(route('parent.register'))
            ->assertOk()
            ->assertSee('images/auth-register.webp', false)
            ->assertSee('10 أحرف على الأقل بحروف وأرقام')
            ->assertSee('كلمتا المرور متطابقتان')
            ->assertDontSee('رابط تأكيد البريد');
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('images/auth-forgot.webp', false)
            ->assertSee('استعادة كلمة المرور');
        $this->get(route('password.reset', ['token' => 'test-token']))
            ->assertOk()
            ->assertSee('تعيين كلمة مرور جديدة')
            ->assertSee('10 أحرف على الأقل بحروف وأرقام');
    }
}
