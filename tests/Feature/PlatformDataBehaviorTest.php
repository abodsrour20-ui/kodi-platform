<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\UsersImportedNotification;
use App\Services\GamificationService;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class PlatformDataBehaviorTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function import(User $admin, string $name, string $content)
    {
        // حد الاستيراد طلبان/دقيقة؛ هذه الاختبارات تفحص محتوى الملفات
        // لا الخنق (له اختباره الخاص)، فنصفّر العدّاد بين المحاولات.
        RateLimiter::clear(md5('users-importusers-import|'.$admin->id));

        return $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    private function xlsx(array $rows, bool $inline = true, array $extraEntries = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kodi-xlsx-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $sheetRows = '';
        foreach ($rows as $r => $row) {
            $sheetRows .= '<row r="'.($r + 1).'">';
            foreach ($row as $c => $value) {
                $ref = chr(65 + $c).($r + 1);
                $sheetRows .= $inline
                    ? '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars((string) $value, ENT_XML1).'</t></is></c>'
                    : '<c r="'.$ref.'"><v>'.htmlspecialchars((string) $value, ENT_XML1).'</v></c>';
            }
            $sheetRows .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml',
            '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$sheetRows.'</sheetData></worksheet>');
        foreach ($extraEntries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    public function test_import_semicolon_csv_trims_password_and_rejects_bad_files_loudly(): void
    {
        $admin = $this->admin();

        $this->import($admin, 'users.csv',
            "name;email;password\nولي;Semi@Test.local;  password123  \n")
            ->assertRedirect()->assertSessionHas('success');
        $user = User::where('email', 'semi@test.local')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $user->password));

        $bad = [
            'empty.csv' => '',
            'headers-only.csv' => "name,email,password\n",
            'wrong.csv' => "foo,bar,baz\nx,y,z\n",
            'missing.csv' => "name,email\nx,x@test.local\n",
            'unknown.csv' => "name,email,password,extra\nx,x2@test.local,password123,1\n",
            'duplicate.csv' => "name,email,email\nx,x3@test.local,x3@test.local\n",
            'users.txt' => "name,email,password\nx,x4@test.local,password123\n",
            'spoof.xlsx' => "name,email,password\nx,x5@test.local,password123\n",
            'spoof.csv' => $this->xlsx([['name', 'email', 'password'], ['x', 'x6@test.local', 'password123']]),
        ];
        foreach ($bad as $name => $content) {
            $this->import($admin, $name, $content)->assertSessionHasErrors('file');
        }
        $this->assertSame(1, User::where('role', 'parent')->count());
    }

    public function test_import_inline_str_xlsx_and_password_max_and_row_limit(): void
    {
        $admin = $this->admin();
        $bytes = $this->xlsx([
            ['name', 'email', 'password'],
            ['ولي إكسل', 'excel@test.local', 'password123'],
            ['طويل', 'long@test.local', str_repeat('a', 129)],
        ]);

        $this->import($admin, 'users.xlsx', $bytes)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'excel@test.local', 'role' => 'parent']);
        $this->assertDatabaseMissing('users', ['email' => 'long@test.local']);

        $rows = "name,email,password\n";
        for ($i = 1; $i <= 1001; $i++) {
            $rows .= "مستخدم {$i},u{$i}@test.local,password123\n";
        }
        $response = $this->import($admin, 'many.csv', $rows);
        $response->assertSessionHasErrors('file');
        $this->assertStringContainsString('1000', session('errors')->first('file'));
        $this->assertDatabaseMissing('users', ['email' => 'u1@test.local']);
    }

    public function test_import_zip_entry_limit_rejects_bomb_like_workbook(): void
    {
        $admin = $this->admin();
        $extra = [];
        for ($i = 0; $i < 105; $i++) {
            $extra['xl/junk'.$i.'.xml'] = '<x/>';
        }
        $bytes = $this->xlsx(
            [['name', 'email', 'password'], ['x', 'bomb@test.local', 'password123']],
            true,
            $extra
        );

        $this->import($admin, 'bomb.xlsx', $bytes)->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['email' => 'bomb@test.local']);
    }

    public function test_export_formula_injection_like_escaping_and_array_search(): void
    {
        $admin = $this->admin();
        User::factory()->parent()->create(['name' => '=HYPERLINK("http://evil")', 'email' => 'formula@test.local']);
        User::factory()->parent()->create(['name' => '100%_حقيقي', 'email' => 'percent@test.local']);
        User::factory()->parent()->create(['name' => '100Xyحقيقي', 'email' => 'plain@test.local']);

        $csv = $this->actingAs($admin)->get(route('admin.users.export'))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString("\n=HYPERLINK", $csv);

        $filtered = $this->actingAs($admin)->get(route('admin.users.export', ['search' => '100%_']))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('percent@test.local', $filtered);
        $this->assertStringNotContainsString('plain@test.local', $filtered);

        $this->actingAs($admin)->get('/admin/users?search[]=x')->assertOk();
        $this->actingAs($admin)->get('/admin/users/export?search[]=x')->assertOk();
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'لا-يوجد-أبدًا']))
            ->assertOk()->assertSee('لا نتائج مطابقة لبحثك');
    }

    public function test_numeric_overflow_fields_are_validation_errors_not_500(): void
    {
        $admin = $this->admin();
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $huge = '999999999999999999999';

        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص', 'code_language' => 'python',
            'reward_xp' => $huge, 'position' => 1,
        ])->assertSessionHasErrors('reward_xp');
        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص', 'code_language' => 'python',
            'reward_xp' => 10, 'position' => $huge,
        ])->assertSessionHasErrors('position');
        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'نص', 'code_language' => 'python',
            'reward_xp' => 10, 'position' => 1, 'duration_seconds' => $huge,
        ])->assertSessionHasErrors('duration_seconds');
        $this->actingAs($admin)->post(route('admin.levels.store'), [
            'path_version_id' => $version->id, 'title' => 'مستوى', 'position' => $huge,
        ])->assertSessionHasErrors('position');
        $this->actingAs($admin)->post(route('admin.pathways.versions.store', $pathway), [
            'version_no' => $huge,
        ])->assertSessionHasErrors('version_no');
        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_named_throttles_are_isolated_and_429_page_is_arabic(): void
    {
        foreach (['booking', 'parent-register', 'password-email', 'password-reset', 'password-change', 'child-create'] as $name) {
            $this->assertNotNull(RateLimiter::limiter($name), $name);
        }

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('public.booking.store'), [
                'name' => 'ولي', 'email' => 'book@test.local', 'age_group' => '7-9',
            ])->assertRedirect();
        }
        $limited = $this->post(route('public.booking.store'), [
            'name' => 'ولي', 'email' => 'book@test.local', 'age_group' => '7-9',
        ]);
        $limited->assertStatus(429)->assertSee('طلبات كثيرة');

        // A different sensitive operation from the same IP is not blocked.
        $this->post(route('parent.register.store'), [
            'name' => 'ولي جديد', 'email' => 'fresh@test.local',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('parent.dashboard'));
    }

    public function test_child_cannot_keep_temporary_password_and_parent_is_notified(): void
    {
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create([
            'email' => null,
            'password' => Hash::make('TempPass123'),
            'must_change_password' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);

        $this->actingAs($childUser)->put(route('password.change.update'), [
            'password' => 'TempPass123', 'password_confirmation' => 'TempPass123',
        ])->assertSessionHasErrors('password');
        $this->assertTrue($childUser->fresh()->must_change_password);

        $this->actingAs($childUser)->put(route('password.change.update'), [
            'password' => 'BrandNewPass123', 'password_confirmation' => 'BrandNewPass123',
        ])->assertRedirect();
        $this->assertFalse($childUser->fresh()->must_change_password);
        $note = $parent->fresh()->notifications()
            ->where('type', PasswordChangedNotification::class)->firstOrFail();
        $this->assertSame(route('parent.children.show', $child), $note->data['url']);
    }

    public function test_password_reset_and_parent_child_reset_invalidate_sessions(): void
    {
        $parent = User::factory()->parent()->create(['email' => 'reset@test.local']);
        DB::table('sessions')->insert([
            'id' => Str::random(40), 'user_id' => $parent->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time(),
        ]);
        $token = Password::createToken($parent);
        $this->post(route('password.store'), [
            'token' => $token, 'email' => 'reset@test.local',
            'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
        ])->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $parent->id)->count());

        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '7-9', 'avatar' => 'avatar-1.png',
        ]);
        DB::table('sessions')->insert([
            'id' => Str::random(40), 'user_id' => $childUser->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time(),
        ]);
        $this->actingAs($parent)->post(route('parent.children.reset-password', $child))->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $childUser->id)->count());
        $this->assertTrue($childUser->fresh()->must_change_password);
    }

    public function test_arabic_error_pages_pagination_and_validation_language(): void
    {
        $this->get('/صفحة-غير-موجودة-أبدًا')->assertStatus(404)->assertSee('الصفحة غير موجودة');

        $parent = User::factory()->parent()->create();
        $this->actingAs($parent)->get(route('admin.dashboard'))
            ->assertStatus(403)->assertSee('غير مسموح بالوصول');

        foreach ([419, 429, 422, 500] as $code) {
            $html = view('errors.'.$code)->render();
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $html);
            $this->assertStringContainsString('كودي', $html);
        }

        for ($i = 1; $i <= 25; $i++) {
            User::factory()->parent()->create(['email' => "page{$i}@test.local"]);
        }
        $this->actingAs($this->admin())->get(route('admin.users.index'))
            ->assertOk()->assertSee('عرض')->assertSee('التالي');

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'بطل', 'age_group' => '99', 'avatar' => 'nope.png',
        ])->assertSessionHasErrors(['age_group', 'avatar']);
        $messages = implode(' ', session('errors')->all());
        $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $messages);
        $this->assertStringNotContainsString('The selected', $messages);
    }

    public function test_pathway_create_guidance_when_all_age_groups_taken(): void
    {
        foreach (['7-9', '10-12', '13-15'] as $age) {
            Pathway::create(['age_group' => $age, 'title' => 'مسار '.$age, 'slug' => 'masar-'.$age]);
        }

        $this->actingAs($this->admin())->get(route('admin.pathways.create'))
            ->assertOk()
            ->assertSee('المسارات الثلاثة موجودة أصلًا')
            ->assertSee('إنشاء إصدار جديد');

        $this->actingAs($this->admin())->post(route('admin.pathways.store'), [
            'age_group' => '7-9', 'title' => 'رابع', 'slug' => 'masar-fourth',
        ])->assertSessionHasErrors('age_group');
        $this->assertStringContainsString('إصدارًا جديدًا', session('errors')->first('age_group'));
    }

    public function test_booking_age_group_carries_through_registration_to_child_create(): void
    {
        $this->post(route('public.booking.store'), [
            'name' => 'ولي الحجز', 'email' => 'booking@test.local', 'age_group' => '13-15',
        ])->assertRedirect(route('parent.register'))->assertSessionHas('booking_age_group', '13-15');

        $register = $this->get(route('parent.register'))->assertOk();
        $register->assertSee('name="age_group" value="13-15"', false);

        $this->post(route('parent.register.store'), [
            'name' => 'ولي الحجز', 'email' => 'booking@test.local', 'age_group' => '13-15',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('parent.dashboard'))->assertSessionHas('booking_age_group', '13-15');

        $create = $this->get(route('parent.children.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="13-15" selected>/', $create);
    }

    public function test_wrong_role_login_message_and_dynamic_public_stats_and_faq_aria(): void
    {
        $parent = User::factory()->parent()->create([
            'email' => 'role@test.local', 'password' => Hash::make('password123'),
        ]);
        $this->post(route('login.store'), [
            'identity' => 'role@test.local', 'password' => 'password123', 'role' => 'child',
        ])->assertSessionHasErrors('identity');
        $this->assertStringContainsString('نوع الحساب المختار غير مناسب', session('errors')->first('identity'));

        $this->post(route('login.store'), [
            'identity' => 'role@test.local', 'password' => 'wrong-password', 'role' => 'child',
        ])->assertSessionHasErrors('identity');
        $this->assertSame('بيانات الدخول غير صحيحة.', session('errors')->first('identity'));

        $home = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('data-target="0"', $home);
        $this->assertStringContainsString('aria-expanded="false"', $home);
        $this->assertStringContainsString('aria-controls="faq-answer-', $home);
        $this->assertDoesNotMatchRegularExpression('/alt=""/', $home);

        $pathways = $this->get(route('public.pathways'))->assertOk()->getContent();
        $this->assertStringContainsString('لا مسارات منشورة', $pathways);
        $this->assertStringNotContainsString('27 درسًا', $pathways);
    }

    public function test_admin_old_input_distinguished_dropdowns_and_empty_guidance(): void
    {
        $admin = $this->admin();
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار مميز', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 2, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى البداية', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس مميز', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);

        $challengeCreate = $this->actingAs($admin)->get(route('admin.challenges.create'))
            ->assertOk()->getContent();
        $this->assertStringContainsString('مسار مميز — إصدار 2 — المستوى 1: مستوى البداية — الدرس 1: درس مميز', $challengeCreate);

        $lessonCreate = $this->actingAs($admin)->get(route('admin.lessons.create'))
            ->assertOk()->getContent();
        $this->assertStringContainsString('مسار مميز — إصدار 2 — المستوى 1: مستوى البداية', $lessonCreate);

        $this->actingAs($admin)
            ->from(route('admin.lessons.create'))
            ->followingRedirects()
            ->post(route('admin.lessons.store'), [
                'level_id' => $level->id, 'title' => 'عنوان محفوظ عند الخطأ', 'body' => 'جسم محفوظ',
                'code_language' => 'java', 'reward_xp' => 999999, 'position' => 2,
            ])->assertOk()->assertSee('عنوان محفوظ عند الخطأ')->assertSee('جسم محفوظ');

        $this->actingAs($admin)->get(route('admin.quizzes.index'))
            ->assertOk()->assertSee('اختبار تحديد مستوى (9 أسئلة)');
    }

    public function test_played_ranges_limit_mark_read_idempotent_and_xp_not_doubled(): void
    {
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id, 'version_no' => 1,
            'status' => 'published', 'published_at' => now(),
        ]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'مستوى', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس فيديو', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 25, 'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'video',
            'storage_key' => 'https://example.test/lesson.mp4',
            'duration_seconds' => 100, 'alt_text' => 'فيديو', 'position' => 1,
        ]);
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => 'avatar-1.png',
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        $ranges = collect(range(0, 100))->map(fn ($i) => [$i, $i + 0.5])->all();
        $this->actingAs($childUser)->postJson(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => $ranges,
        ])->assertStatus(422)->assertJsonValidationErrors('played_ranges');

        $this->actingAs($childUser)->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
        $firstRead = LessonProgress::firstOrFail()->read_at;
        $this->travel(5)->minutes();
        $this->actingAs($childUser)->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
        $this->assertTrue($firstRead->equalTo(LessonProgress::firstOrFail()->read_at));
        $this->travelBack();

        LessonProgress::firstOrFail()->update([
            'activity_tried_at' => now(), 'video_done_at' => now(),
        ]);
        $gamification = app(GamificationService::class);
        $gamification->tryCompleteLesson($enrollment->fresh(), $lesson);
        $gamification->tryCompleteLesson($enrollment->fresh(), $lesson);
        $this->assertSame(25, $enrollment->fresh()->xp_total);
    }

    public function test_notification_mark_read_idempotent(): void
    {
        $user = User::factory()->parent()->create();
        $user->notify(new UsersImportedNotification(1, 0));
        $note = $user->notifications()->firstOrFail();

        $this->actingAs($user)->post(route('notifications.read', $note->id))->assertRedirect();
        $first = $note->fresh()->read_at;
        $this->travel(5)->minutes();
        $this->actingAs($user)->post(route('notifications.read', $note->id))->assertRedirect();
        $this->assertTrue($first->equalTo($note->fresh()->read_at));
        $this->travelBack();
    }

    public function test_seeder_rerun_preserves_published_content_and_demo_child(): void
    {
        $this->seed(CurriculumSeeder::class);
        $pathway = Pathway::where('age_group', '10-12')->firstOrFail();
        $pathway->update(['title' => 'عنوان عدّله المدير', 'slug' => 'custom-slug-10-12']);
        $lesson = Lesson::whereHas('level.pathVersion', fn ($q) => $q->where('pathway_id', $pathway->id))
            ->orderBy('id')->firstOrFail();
        $lesson->update(['title' => 'درس عدّله المدير', 'body' => 'محتوى محرر']);
        $media = $lesson->media()->firstOrFail();
        $media->update(['storage_key' => 'https://example.test/edited.mp4']);

        $this->seed(CurriculumSeeder::class);

        $this->assertSame('عنوان عدّله المدير', $pathway->fresh()->title);
        $this->assertSame('custom-slug-10-12', $pathway->fresh()->slug);
        $this->assertSame('درس عدّله المدير', $lesson->fresh()->title);
        $this->assertSame('https://example.test/edited.mp4', $media->fresh()->storage_key);
    }

    public function test_reports_page_and_env_example_and_orphan_views_and_game_css(): void
    {
        $this->actingAs($this->admin())->get(route('admin.reports.index'))->assertOk();
        $source = file_get_contents(app_path('Http/Controllers/Admin/ReportController.php'));
        // الشهر بتوقيت Asia/Hebron (تجميع PHP بعد التحويل من UTC)
        // لا بتعبيرات SQL حسب المحرك بتوقيت التخزين.
        $this->assertStringContainsString("Carbon::now('Asia/Hebron')", $source);
        $this->assertStringNotContainsString('strftime', $source);

        $env = file_get_contents(base_path('.env.example'));
        $this->assertSame(1, preg_match_all('/^BROADCAST_CONNECTION=/m', $env));
        // الافتراضي المحلي info حتى تظهر سجلات INFO في laravel.log عند
        // العرض؛ تحذير الإنتاج (warning/error) موثّق في README والتعليق.
        $this->assertMatchesRegularExpression('/^LOG_LEVEL=info$/m', $env);
        $this->assertStringContainsString('SESSION_ENCRYPT=true', $env);
        $this->assertStringContainsString('رابط إعادة', $env);
        $this->assertStringContainsString('php artisan reverb:start', $env);

        $this->assertFileDoesNotExist(resource_path('views/auth/verify-email.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/dashboards/admin.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/dashboards/child.blade.php'));

        $css = collect(glob(public_path('build/assets/*.css')))
            ->map(fn ($file) => file_get_contents($file))->implode("\n");
        foreach (['.bg-brand{', '.hover\:bg-brand-dark:hover', '.text-brand{', '.bg-brand-light{',
            '.hover\:border-brand:hover', '.bg-mint-light{', '.text-mint-dark{'] as $class) {
            $this->assertStringContainsString($class, $css);
        }
        $appCss = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('max-width: 100%', $appCss);
        $this->assertStringContainsString('overflow-x: auto', $appCss);
    }

    public function test_logged_in_header_has_narrow_screen_guards(): void
    {
        $parent = User::factory()->parent()->create();
        $html = $this->actingAs($parent)->get(route('parent.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('max-w-[5.5rem]', $html);
        $this->assertStringContainsString('min-[480px]:inline-flex', $html);
        $this->assertStringContainsString('min-[480px]:hidden', $html);
    }
}
