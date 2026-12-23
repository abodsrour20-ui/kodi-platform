<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Challenge;
use App\Models\Child;
use App\Models\ChildBadge;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Notifications\LoginNotification;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * حمايات الاستيراد والحسابات: حدود الاستيراد، قفل الدخول بالحجز،
 * إبطال الجلسات عند التعطيل، حد بريد التنبيه، سقف الأطفال،
 * تحقق FK/روابط الوسائط، جرس الإشعارات، ترتيب بلا تكرار،
 * والأوسمة القابلة للتحقق فقط.
 */
class ImportAndAccountGuardsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function xlsxFile(string $sheetXml, ?string $sharedStringsXml = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kodi-xlsx-').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        if ($sharedStringsXml !== null) {
            $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        }
        $zip->close();

        return new UploadedFile($path, 'users.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function sheetWithHeaderAndData(string $extraRows = ''): string
    {
        $row = fn (array $cells, int $r) => '<row r="'.$r.'">'.implode('', array_map(
            fn ($i, $v) => '<c r="'.chr(65 + $i).$r.'" t="inlineStr"><is><t>'.$v.'</t></is></c>',
            array_keys($cells),
            $cells,
        )).'</row>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$row(['name', 'email', 'password'], 1)
            .$row(['جديد', 'new@test.local', 'password123'], 2)
            .$extraRows
            .'</sheetData></worksheet>';
    }

    public function test_xlsx_many_empty_rows_are_rejected_by_row_limit(): void
    {
        $admin = $this->admin();
        $file = $this->xlsxFile($this->sheetWithHeaderAndData(str_repeat('<row/>', 12000)));

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file])
            ->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['email' => 'new@test.local']);
    }

    public function test_xlsx_utf16_doctype_is_rejected(): void
    {
        $admin = $this->admin();
        $xml = '<?xml version="1.0" encoding="UTF-16"?>'
            .'<!DOCTYPE worksheet [<!ENTITY x "y">]>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>';
        $utf16 = "\xFF\xFE".mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $this->xlsxFile($utf16)])
            ->assertSessionHasErrors('file');
    }

    public function test_xlsx_huge_shared_strings_are_rejected_before_parsing(): void
    {
        $admin = $this->admin();
        $shared = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .str_repeat('<si><t>x</t></si>', 50001).'</sst>';

        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => $this->xlsxFile($this->sheetWithHeaderAndData(), $shared),
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['email' => 'new@test.local']);
    }

    public function test_csv_line_with_too_many_delimiters_is_rejected_and_quoted_commas_still_work(): void
    {
        $admin = $this->admin();

        $bad = "name,email,password\nجديد,new@test.local,password123\n".str_repeat(',', 200)."\n";
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $bad),
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['email' => 'new@test.local']);

        // فواصل داخل حقل مقتبس ليست أعمدة إضافية.
        $good = "name,email,password\n\"ولي, أمر\",quoted@test.local,\"pass,word123\"\n";
        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent('users.csv', $good),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'quoted@test.local']);
    }

    public function test_login_reservation_blocks_parallel_attempts_and_success_resets(): void
    {
        $parent = User::factory()->parent()->create([
            'is_active' => true, 'password' => Hash::make('CorrectPass123'),
        ]);
        $loginKey = 'login-fail|'.hash('sha256', Str::lower($parent->email).'|127.0.0.1');
        $ipKey = 'login-fail-ip|127.0.0.1';

        // خمس حجوزات متوازية قيد التحقق: المحاولة السادسة تُقفل
        // قبل فحص كلمة المرور حتى لو كانت صحيحة.
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($loginKey, 60);
        }
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
        ])->assertStatus(429);
        $this->assertGuest();
        RateLimiter::clear($loginKey);
        RateLimiter::clear($ipKey);

        // أربع فاشلة ثم نجاح: عدّاد المعرّف يتصفّر وعدّاد IP يبقي الفاشلات.
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $parent->email, 'password' => 'WrongPass123',
            ])->assertSessionHasErrors('identity');
        }
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertSame(0, (int) RateLimiter::attempts($loginKey));
        $this->assertSame(4, (int) RateLimiter::attempts($ipKey));
    }

    public function test_login_notification_email_is_limited_to_once_per_hour(): void
    {
        Notification::fake();
        $parent = User::factory()->parent()->create([
            'is_active' => true, 'password' => Hash::make('CorrectPass123'),
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => $parent->email, 'password' => 'CorrectPass123',
            ])->assertRedirect(route('parent.dashboard'));
            $this->post(route('logout'));
        }

        Notification::assertSentToTimes($parent, LoginNotification::class, 1);
    }

    public function test_deactivation_revokes_sessions_and_remember_token(): void
    {
        $admin = $this->admin();
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $parent->forceFill(['remember_token' => 'old-parent-token'])->save();
        DB::table('sessions')->insert([
            'id' => 'parent-session', 'user_id' => $parent->id,
            'ip_address' => '127.0.0.1', 'user_agent' => 'test',
            'payload' => 'x', 'last_activity' => time(),
        ]);

        $this->actingAs($admin)->patch(route('admin.users.update', $parent), ['is_active' => 0])
            ->assertRedirect(route('admin.users.show', $parent));

        $this->assertFalse($parent->fresh()->is_active);
        $this->assertNotSame('old-parent-token', $parent->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'parent-session']);

        // تعطيل الطفل من ولي أمره يبطل جلساته أيضًا.
        $activeParent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create(['email' => null, 'is_active' => true]);
        $childUser->forceFill(['remember_token' => 'old-child-token'])->save();
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $activeParent->id,
            'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png',
        ]);
        DB::table('sessions')->insert([
            'id' => 'child-session', 'user_id' => $childUser->id,
            'ip_address' => '127.0.0.1', 'user_agent' => 'test',
            'payload' => 'x', 'last_activity' => time(),
        ]);

        $this->actingAs($activeParent)->patch(route('parent.children.status', $child), ['is_active' => 0])
            ->assertRedirect(route('parent.children.show', $child));

        $this->assertFalse($childUser->fresh()->is_active);
        $this->assertNotSame('old-child-token', $childUser->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'child-session']);
    }

    public function test_broadcasting_auth_route_requires_active_account(): void
    {
        $route = collect(Route::getRoutes())->first(
            fn ($route) => $route->uri() === 'broadcasting/auth',
        );
        $this->assertNotNull($route, 'broadcasting/auth route is registered');
        $this->assertContains('active', $route->gatherMiddleware());
        $this->assertContains('auth', $route->gatherMiddleware());
    }

    public function test_children_cap_is_enforced_at_twenty_through_store(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        Child::factory()->count(19)->create(['parent_user_id' => $parent->id]);

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'العشرون', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ])->assertRedirect();
        $this->assertSame(20, $parent->children()->count());

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'زائد', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ])->assertSessionHasErrors('display_name');
        $this->assertSame(20, $parent->children()->count());
    }

    public function test_admin_foreign_keys_reject_arrays_and_media_urls_reject_ftp(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.levels.store'), [
            'path_version_id' => [1], 'title' => 'مستوى', 'position' => 1,
        ])->assertSessionHasErrors('path_version_id');

        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'sample-path']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);

        $base = [
            'title' => 'درس', 'body' => 'محتوى', 'code_language' => 'python',
            'reward_xp' => 10, 'position' => 1,
        ];
        $this->actingAs($admin)->post(route('admin.lessons.store'), $base + ['level_id' => [$level->id]])
            ->assertSessionHasErrors('level_id');

        foreach (['video_url', 'caption_url', 'image_url'] as $field) {
            $this->actingAs($admin)->post(route('admin.lessons.store'), $base + [
                'level_id' => $level->id, $field => 'ftp://example.com/file.mp4',
            ])->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Lesson::count());

        $this->actingAs($admin)->post(route('admin.lessons.store'), $base + [
            'level_id' => $level->id, 'video_url' => 'https://example.com/file.mp4',
        ])->assertRedirect();
        $this->assertSame(1, Lesson::count());
    }

    public function test_notification_bell_counts_without_loading_unread_notifications(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        for ($i = 0; $i < 3; $i++) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => 'test',
                'notifiable_type' => User::class, 'notifiable_id' => $parent->id,
                'data' => json_encode(['message' => 'x']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $content = $this->actingAs($parent)->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('id="notification-count"', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/id="notification-count"[^>]*>\s*3\s*</', $content);

        $blade = file_get_contents(resource_path('views/partials/notification-bell.blade.php'));
        $this->assertStringContainsString('unreadNotifications()->count()', $blade);
        $this->assertStringNotContainsString('unreadNotifications->count()', $blade);
    }

    public function test_ordering_challenge_rejects_duplicate_step_without_attempt(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->orderingChallenge();

        $this->actingAs($user)->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'order' => ['s1', 's1', 's2'],
        ])->assertSessionHasErrors('order.0');

        $this->assertDatabaseCount('challenge_attempts', 0);
        $progress = LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)->first();
        $this->assertTrue($progress === null || $progress->activity_tried_at === null);

        // الإجابة الصحيحة بعدها ما زالت محاولة أولى بثلاث نجوم.
        $this->actingAs($user)->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'order' => ['s1', 's2', 's3'],
        ])->assertRedirect(route('learn.lessons.show', $lesson))
            ->assertSessionHas('challenge_result.is_correct', true)
            ->assertSessionHas('challenge_result.stars', 3);
        $this->assertDatabaseCount('challenge_attempts', 1);
    }

    public function test_dashboard_shows_only_attainable_badges_plus_earned(): void
    {
        [$user, $enrollment] = $this->smallEnrollment();
        (new BadgeSeeder)->run();

        // «المثابر» مكتسب سابقًا فيبقى معروضًا رغم أن الدروس
        // المطلوبة درسان فقط؛ «نجم ساطع» و«صائد الأخطاء» مستحيلان هنا.
        $fiveLessons = Badge::where('code', 'five_lessons')->firstOrFail();
        ChildBadge::create([
            'child_id' => $enrollment->child_id, 'badge_id' => $fiveLessons->id,
            'earned_at' => now(),
        ]);

        $this->actingAs($user)->get(route('learn.dashboard'))
            ->assertOk()
            ->assertSee('المثابر')
            ->assertDontSee('نجم ساطع')
            ->assertDontSee('صائد الأخطاء')
            ->assertSee('من أصل 4 أوسمة')
            ->assertSee('حصلت على وسام واحد من 4 أوسمة');
    }

    private function orderingChallenge(): array
    {
        [$user, $enrollment, $lessons] = $this->enrollmentWithLessons(1);
        $lesson = $lessons[0];
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'ordering',
            'prompt' => 'رتب الخطوات',
            'config' => ['steps' => [
                ['id' => 's1', 'text' => 'أولًا'],
                ['id' => 's2', 'text' => 'ثانيًا'],
                ['id' => 's3', 'text' => 'ثالثًا'],
            ]],
            'grading_key' => ['order' => ['s1', 's2', 's3']],
        ]);

        return [$user, $enrollment, $lesson, $challenge];
    }

    private function smallEnrollment(): array
    {
        [$user, $enrollment, $lessons] = $this->enrollmentWithLessons(2);
        Challenge::create([
            'lesson_id' => $lessons[0]->id,
            'kind' => 'ordering',
            'prompt' => 'رتب',
            'config' => ['steps' => [['id' => 's1', 'text' => 'أ'], ['id' => 's2', 'text' => 'ب']]],
            'grading_key' => ['order' => ['s1', 's2']],
        ]);

        return [$user, $enrollment];
    }

    private function enrollmentWithLessons(int $lessonCount): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create([
            'email' => null, 'is_active' => true, 'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12', 'title' => 'مسار تجريبي',
            'slug' => 'sample-'.Str::lower(Str::random(8)),
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published',
        ]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lessons = [];
        for ($i = 1; $i <= $lessonCount; $i++) {
            $lessons[] = Lesson::create([
                'level_id' => $level->id, 'title' => 'درس '.$i, 'body' => 'محتوى',
                'code_language' => 'python', 'reward_xp' => 10, 'position' => $i,
            ]);
        }
        $enrollment = Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        return [$user, $enrollment, $lessons];
    }
}
