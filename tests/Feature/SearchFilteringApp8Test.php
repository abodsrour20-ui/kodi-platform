<?php

namespace Tests\Feature;

use App\Filters\UserFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** تطبيق 8: بحث وفلترة وفرز متقدم + فلترة لحظية AJAX. */
class SearchFilteringApp8Test extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'must_change_password' => false]);
    }

    private function parent(array $attrs = []): User
    {
        return User::factory()->parent()->create(array_merge(
            ['is_active' => true, 'must_change_password' => false], $attrs));
    }

    public function test_search_matches_name_email_and_username(): void
    {
        $admin = $this->admin();
        $this->parent(['name' => 'سامر الحلبي', 'email' => 'samer@test.local']);
        $this->parent(['name' => 'ليلى', 'email' => 'layla@test.local']);
        User::factory()->child()->create(['name' => 'بطل', 'username' => 'hero77', 'email' => null, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'سامر']))
            ->assertOk()->assertSee('سامر الحلبي')->assertDontSee('ليلى');
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'layla@']))
            ->assertOk()->assertSee('ليلى')->assertDontSee('سامر الحلبي');
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'hero77']))
            ->assertOk()->assertSee('بطل')->assertDontSee('ليلى');
        // محارف LIKE تُبحث حرفيًا لا كأنماط
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => '%']))
            ->assertOk()->assertDontSee('سامر الحلبي')->assertDontSee('ليلى');
    }

    public function test_dropdown_filters_role_and_status(): void
    {
        $admin = $this->admin();
        $this->parent(['name' => 'ولي مفعّل', 'is_active' => true]);
        $this->parent(['name' => 'ولي معطّل', 'is_active' => false]);
        User::factory()->child()->create(['name' => 'طفل مفعّل', 'email' => null, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'child']))
            ->assertSee('طفل مفعّل')->assertDontSee('ولي مفعّل');
        $this->actingAs($admin)->get(route('admin.users.index', ['is_active' => '0']))
            ->assertSee('ولي معطّل')->assertDontSee('ولي مفعّل')->assertDontSee('طفل مفعّل');
        // قيمة دور غير صالحة تُهمَل لا تكسر الصفحة
        $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'admin']))
            ->assertOk()->assertSee('ولي مفعّل');
    }

    public function test_date_range_filter_and_export_shares_it(): void
    {
        $admin = $this->admin();
        $old = $this->parent(['name' => 'قديم', 'email' => 'old8@test.local']);
        $old->forceFill(['created_at' => '2026-01-10 10:00:00'])->save();
        $new = $this->parent(['name' => 'جديد', 'email' => 'new8@test.local']);
        $new->forceFill(['created_at' => '2026-06-15 10:00:00'])->save();

        $this->actingAs($admin)->get(route('admin.users.index', ['date_from' => '2026-06-01', 'date_to' => '2026-06-30']))
            ->assertSee('جديد')->assertDontSee('قديم');
        // نطاق معكوس يُصحَّح، وتاريخ فاسد يُهمَل
        $this->actingAs($admin)->get(route('admin.users.index', ['date_from' => '2026-06-30', 'date_to' => '2026-06-01']))
            ->assertSee('جديد')->assertDontSee('قديم');
        $this->actingAs($admin)->get(route('admin.users.index', ['date_from' => 'ليس-تاريخًا']))
            ->assertOk()->assertSee('جديد')->assertSee('قديم');

        $csv = $this->actingAs($admin)->get(route('admin.users.export',
            ['date_from' => '2026-06-01', 'date_to' => '2026-06-30']))->streamedContent();
        $this->assertStringContainsString('new8@test.local', $csv);
        $this->assertStringNotContainsString('old8@test.local', $csv);
    }

    public function test_all_sort_orders(): void
    {
        $a = $this->parent(['name' => 'أحمد']);
        $a->forceFill(['created_at' => '2026-01-01 10:00:00'])->save();
        $b = $this->parent(['name' => 'يوسف']);
        $b->forceFill(['created_at' => '2026-03-01 10:00:00'])->save();
        $c = $this->parent(['name' => 'سارة']);
        $c->forceFill(['created_at' => '2026-02-01 10:00:00'])->save();

        $ids = fn (string $sort) => UserFilter::fromRequest(
            Request::create('/', 'GET', ['sort' => $sort]))->query(withSort: true)->pluck('id')->all();

        $this->assertSame([$b->id, $c->id, $a->id], $ids('newest'));
        $this->assertSame([$a->id, $c->id, $b->id], $ids('oldest'));
        $this->assertSame([$a->id, $c->id, $b->id], $ids('name_asc'));
        $this->assertSame([$b->id, $c->id, $a->id], $ids('name_desc'));
        $this->assertSame([$c->id, $b->id, $a->id], $ids('id_desc'));
        $this->assertSame([$a->id, $b->id, $c->id], $ids('id_asc'));
    }

    public function test_malicious_sort_values_are_ignored_safely(): void
    {
        $admin = $this->admin();
        $this->parent(['name' => 'هدف آمن']);

        foreach (['created_at; DROP TABLE users', 'password', 'name desc; --', ['x']] as $evil) {
            $this->actingAs($admin)->get(route('admin.users.index', ['sort' => $evil]))
                ->assertOk()->assertSee('هدف آمن');
        }
        $this->assertDatabaseHas('users', ['name' => 'هدف آمن']);
    }

    public function test_pagination_links_keep_filters(): void
    {
        $admin = $this->admin();
        for ($i = 1; $i <= 25; $i++) {
            $this->parent(['name' => "مفلتر {$i}", 'email' => "f{$i}@test.local"]);
        }
        $this->parent(['name' => 'خارج الفلتر', 'email' => 'out@test.local', 'is_active' => false]);

        $html = $this->actingAs($admin)->get(route('admin.users.index',
            ['search' => 'مفلتر', 'role' => 'parent', 'is_active' => '1', 'sort' => 'newest']))
            ->assertOk()->assertDontSee('خارج الفلتر')->getContent();

        // رابط الصفحة الثانية يحمل كل الفلاتر (withQueryString)
        $this->assertMatchesRegularExpression('/href="[^"]*search=[^"]*page=2/', $html);
        $this->assertStringContainsString('sort=newest', $html);

        $this->actingAs($admin)->get(route('admin.users.index',
            ['search' => 'مفلتر', 'role' => 'parent', 'is_active' => '1', 'sort' => 'newest', 'page' => 2]))
            ->assertOk()->assertSee('مفلتر')->assertDontSee('خارج الفلتر');
    }

    public function test_ajax_request_returns_only_results_partial(): void
    {
        $admin = $this->admin();
        $this->parent(['name' => 'نتيجة لحظية']);
        $this->parent(['name' => 'أخرى مخفية']);

        $res = $this->actingAs($admin)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get(route('admin.users.index', ['search' => 'لحظية']));
        $res->assertOk()->assertSee('نتيجة لحظية')->assertDontSee('أخرى مخفية')
            ->assertDontSee('إدارة أولياء الأمور والأطفال') // بلا هيكل الصفحة
            ->assertDontSee('استيراد أولياء أمور');

        // طلب عادي بلا AJAX يعيد الصفحة كاملة (تدهور رشيق)
        $this->flushHeaders();
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'لحظية']))
            ->assertOk()->assertSee('إدارة أولياء الأمور والأطفال')->assertSee('نتيجة لحظية');
    }

    public function test_non_admin_cannot_use_filter_page(): void
    {
        $parent = $this->parent();
        $this->actingAs($parent)->get(route('admin.users.index', ['search' => 'x']))->assertForbidden();
        $this->actingAs($parent)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get(route('admin.users.index'))->assertForbidden();
    }
}
