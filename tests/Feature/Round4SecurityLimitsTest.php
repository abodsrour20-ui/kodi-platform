<?php

namespace Tests\Feature;

use App\Http\Middleware\ValidateHostMiddleware;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Services\ChallengeConfigurationValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** إصلاحات الجولة 4: أمان الإدخال والوسائط والجلسات والحدود والحزمة. */
class Round4SecurityLimitsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Child, 1: Lesson, 2: PathVersion, 3: Level, 4: User} */
    private function childLesson(string $status = 'published', ?array $challenge = null): array
    {
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id, 'version_no' => 1, 'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'المستوى 1', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        if ($challenge !== null) {
            Challenge::create(['lesson_id' => $lesson->id] + $challenge);
        }
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '10-12', 'avatar' => Child::DEFAULT_AVATAR,
        ]);
        Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        return [$child, $lesson, $version, $level, $parent];
    }

    public function test_invalid_utf8_stored_field_is_validation_error_not_500(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.pathways.create'))
            ->post(route('admin.pathways.store'), [
                'age_group' => '7-9',
                'title' => "مسار \xC3\x28 تالف",
                'slug' => 'masar-7-9',
            ])
            ->assertRedirect(route('admin.pathways.create'))
            ->assertSessionHasErrors('title');

        $this->assertSame(0, Pathway::count());

        // نص عربي سليم يمر كما كان.
        $this->actingAs($admin)->post(route('admin.pathways.store'), [
            'age_group' => '7-9', 'title' => 'مسار سليم', 'slug' => 'masar-7-9',
        ])->assertRedirect();
        $this->assertSame(1, Pathway::count());
    }

    public function test_nul_byte_password_is_validation_error_and_reveals_nothing(): void
    {
        $parent = User::factory()->parent()->create([
            'email' => 'exists@test.local',
            'password' => Hash::make('correct-password'),
        ]);

        foreach (['exists@test.local', 'missing@test.local'] as $identity) {
            $this->from(route('login'))->post(route('login.store'), [
                'identity' => $identity,
                'password' => "correct-password\0junk",
                'role' => 'parent',
            ])->assertRedirect(route('login'))
                ->assertSessionHasErrors('password');
            $this->assertGuest();
        }
        $this->assertNotNull($parent);
    }

    public function test_invalid_utf8_json_and_nested_array_and_file_content(): void
    {
        // JSON خام تالف الترميز: 422 تحقق لا 500.
        $response = $this->call('POST', route('login.store'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], "{\"identity\":\"a@test.local\",\"password\":\"\xC3\x28\"}");
        $response->assertStatus(422)->assertJsonStructure(['errors']);

        // مصفوفة متداخلة فيها نص تالف تُرفض باسم الحقل المتداخل.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->from('/booking')->post('/booking', [
            'name' => ['nested' => "تالف \xFF"],
            'email' => 'a@test.local', 'age_group' => '7-9',
        ])->assertSessionHasErrors('name.nested');

        // محتوى ملف ثنائي مشروع لا يُرفض: استيراد CSV ببايتات
        // ثنائية داخل الملف يصل للمتحكم (يفشل تحققه هو لا الوسيط).
        $file = UploadedFile::fake()->createWithContent('u.csv', "name,email,password\n\xFF\xFE,a@test.local,password123\n");
        $response = $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file]);
        $response->assertRedirect();
        $errors = session('errors')?->all() ?? [];
        $this->assertStringNotContainsString(
            'رموز غير صالحة',
            implode(' ', $errors),
        );
    }

    public function test_draft_lesson_of_other_pathway_title_is_not_leaked_to_child(): void
    {
        [$child] = $this->childLesson();

        $otherPathway = Pathway::create(['age_group' => '13-15', 'title' => 'مسار آخر', 'slug' => 'masar-13-15']);
        $draft = PathVersion::create(['pathway_id' => $otherPathway->id, 'version_no' => 1, 'status' => 'draft']);
        $draftLevel = Level::create(['path_version_id' => $draft->id, 'title' => 'مستوى مسودة', 'position' => 1]);
        $draftLesson = Lesson::create([
            'level_id' => $draftLevel->id, 'title' => 'عنوان مسودة سري',
            'body' => 'محتوى', 'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);

        $this->actingAs($child->user)->get(route('learn.lessons.show', $draftLesson))
            ->assertStatus(403)
            ->assertDontSee('عنوان مسودة سري')
            ->assertDontSee('هذا الدرس مقفل');

        // المنشور من مسار آخر يبقى بالصفحة الودودة كما كان.
        $published = PathVersion::create([
            'pathway_id' => $otherPathway->id, 'version_no' => 2,
            'status' => 'published', 'published_at' => now(),
        ]);
        $publishedLevel = Level::create(['path_version_id' => $published->id, 'title' => 'مستوى', 'position' => 1]);
        $publishedLesson = Lesson::create([
            'level_id' => $publishedLevel->id, 'title' => 'درس منشور آخر',
            'body' => 'محتوى', 'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        $this->actingAs($child->user)->get(route('learn.lessons.show', $publishedLesson))
            ->assertStatus(403)
            ->assertSee('هذا الدرس من مسار آخر');
    }

    public function test_restore_and_force_delete_lock_version_before_lesson(): void
    {
        // ترتيب الأقفال نفسه في update: guard قبل قفل الدرس، وإلا
        // deadlock. فحص مصدر لأن التزامن الحقيقي لا يُعاد إنتاجه
        // بثبات في اختبار؛ والسلوك نفسه مغطى باختبارات الأرشفة.
        $source = file_get_contents(app_path('Http/Controllers/Admin/LessonController.php'));
        foreach (['function restore', 'function forceDelete'] as $method) {
            $start = strpos($source, $method);
            $body = substr($source, $start, strpos($source, "\n    }", $start) - $start);
            $unlockedRead = strpos($body, 'onlyTrashed()->whereKey($id)->firstOrFail()');
            $guard = strpos($body, 'lockDraftVersions');
            $lessonLock = strpos($body, 'onlyTrashed()->whereKey($lesson->id)->lockForUpdate()');
            $this->assertNotFalse($unlockedRead, $method);
            $this->assertLessThan($guard, $unlockedRead, $method);
            $this->assertLessThan($lessonLock, $guard, $method);
        }

        // وسلوكيًا: الاستعادة والحذف النهائي يعملان كما كانا.
        $admin = User::factory()->admin()->create();
        [$child, $lesson] = $this->childLesson('draft');
        $child->enrollment->delete(); // الحارس يرفض إصدارًا له تسجيلات
        $lesson->delete();
        $this->actingAs($admin)->post(route('admin.lessons.restore', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'));
        $this->assertNotSoftDeleted($lesson);
        $lesson->delete();
        $this->actingAs($admin)->delete(route('admin.lessons.forceDelete', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'));
        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
    }

    public function test_ordering_with_unordered_keys_is_correct_and_stored_as_list(): void
    {
        [$child, $lesson] = $this->childLesson('published', [
            'kind' => 'ordering', 'prompt' => 'رتّب',
            'config' => ['steps' => [
                ['id' => 's1', 'text' => 'أولًا'],
                ['id' => 's2', 'text' => 'ثانيًا'],
                ['id' => 's3', 'text' => 'ثالثًا'],
            ]],
            'grading_key' => ['order' => ['s1', 's2', 's3']],
        ]);
        $key = (string) Str::uuid();

        $this->actingAs($child->user)
            ->post(route('learn.challenges.attempts.store', $lesson->challenge), [
                'request_key' => $key,
                'order' => [5 => 's1', 2 => 's2', 9 => 's3'],
            ])
            ->assertRedirect(route('learn.lessons.show', $lesson))
            ->assertSessionHas('challenge_result.is_correct', true);

        $attempt = ChallengeAttempt::firstOrFail();
        $this->assertSame(['order' => ['s1', 's2', 's3']], $attempt->response);

        // إعادة الإرسال بنفس المفاتيح الغريبة replay لا 409.
        $this->actingAs($child->user)
            ->post(route('learn.challenges.attempts.store', $lesson->challenge), [
                'request_key' => $key,
                'order' => [7 => 's1', 3 => 's2', 11 => 's3'],
            ])
            ->assertSessionHas('challenge_result.replayed', true);
        $this->assertSame(1, ChallengeAttempt::count());
    }

    public function test_escaping_symlink_media_has_no_dead_player_or_image(): void
    {
        [, $lesson] = $this->childLesson();
        Storage::fake('local');
        $root = Storage::disk('local')->path('');
        $outside = sys_get_temp_dir().'/kodi-r4-outside-'.Str::random(8).'.mp4';
        file_put_contents($outside, 'video');
        $link = $root.'/escape.mp4';
        symlink($outside, $link);
        $imageOutside = sys_get_temp_dir().'/kodi-r4-outside-'.Str::random(8).'.png';
        file_put_contents($imageOutside, 'image');
        symlink($imageOutside, $root.'/escape.png');
        // ملف داخلي حقيقي للمقارنة.
        Storage::disk('local')->put('real.mp4', 'video');

        try {
            $video = LessonMedia::create([
                'lesson_id' => $lesson->id, 'kind' => 'video', 'storage_key' => 'escape.mp4',
                'duration_seconds' => 60, 'alt_text' => 'فيديو', 'position' => 1,
            ]);
            $this->assertNull($video->playableVideoSrc());

            $image = LessonMedia::create([
                'lesson_id' => $lesson->id, 'kind' => 'image', 'storage_key' => 'escape.png',
                'duration_seconds' => null, 'alt_text' => 'صورة', 'position' => 2,
            ]);
            $this->assertNull($image->imageSrc());

            $caption = LessonMedia::create([
                'lesson_id' => $lesson->id, 'kind' => 'caption', 'storage_key' => 'escape.mp4',
                'duration_seconds' => null, 'alt_text' => 'ترجمة', 'position' => 3,
            ]);
            $this->assertNull($caption->captionSrc());

            $real = new LessonMedia([
                'lesson_id' => $lesson->id, 'kind' => 'video', 'storage_key' => 'real.mp4',
                'duration_seconds' => 60, 'alt_text' => 'فيديو', 'position' => 4,
            ]);
            $real->forceFill(['id' => 999]);
            $this->assertStringStartsWith(route('media.show', $real).'?v=', (string) $real->playableVideoSrc());
        } finally {
            @unlink($link);
            @unlink($root.'/escape.png');
            @unlink($outside);
            @unlink($imageOutside);
        }
    }

    public function test_challenge_config_entries_are_capped(): void
    {
        $validator = new ChallengeConfigurationValidator;
        $make = fn (array $steps) => new Challenge([
            'kind' => 'ordering', 'prompt' => 'رتّب',
            'config' => ['steps' => $steps],
            'grading_key' => ['order' => array_column($steps, 'id')],
        ]);

        $fifty = collect(range(1, 50))
            ->map(fn ($i) => ['id' => "s{$i}", 'text' => "خطوة {$i}"])->all();
        $this->assertSame([], $validator->errors($make($fifty)));

        $fiftyOne = collect(range(1, 51))
            ->map(fn ($i) => ['id' => "s{$i}", 'text' => "خطوة {$i}"])->all();
        $this->assertNotSame([], $validator->errors($make($fiftyOne)));

        $longText = [
            ['id' => 's1', 'text' => str_repeat('أ', 501)],
            ['id' => 's2', 'text' => 'ثانيًا'],
        ];
        $this->assertNotSame([], $validator->errors($make($longText)));

        $atCap = [
            ['id' => 's1', 'text' => str_repeat('أ', 500)],
            ['id' => 's2', 'text' => 'ثانيًا'],
        ];
        $this->assertSame([], $validator->errors($make($atCap)));
    }

    public function test_parent_child_page_paginates_assessment_attempts(): void
    {
        [$child, , $version, , $parent] = $this->childLesson();
        $enrollment = $child->enrollment;
        $assessment = Assessment::create([
            'path_version_id' => $version->id, 'kind' => 'placement',
            'pass_percent' => 80,
        ]);
        foreach (range(1, 12) as $i) {
            AssessmentAttempt::create([
                'enrollment_id' => $enrollment->id,
                'assessment_id' => $assessment->id,
                'request_key' => (string) Str::uuid(),
                'score_percent' => $i,
                'passed' => $i >= 10,
            ]);
        }

        $response = $this->actingAs($parent)->get(route('parent.children.show', $child))
            ->assertOk();
        $attempts = $response->viewData('assessmentAttempts');
        $this->assertSame(12, $attempts->total());
        $this->assertCount(10, $attempts->items());

        $page2 = $this->actingAs($parent)
            ->get(route('parent.children.show', $child).'?page=2')->assertOk();
        $this->assertCount(2, $page2->viewData('assessmentAttempts')->items());
    }

    public function test_child_dashboard_does_not_load_lesson_body_or_challenge_config(): void
    {
        [$child] = $this->childLesson('published', [
            'kind' => 'ordering', 'prompt' => 'رتّب',
            'config' => ['steps' => [['id' => 's1', 'text' => 'أ'], ['id' => 's2', 'text' => 'ب']]],
            'grading_key' => ['order' => ['s1', 's2']],
        ]);

        DB::enableQueryLog();
        $this->actingAs($child->user)->get(route('learn.dashboard'))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertStringNotContainsString('`body`', $queries);
        $this->assertStringNotContainsString('`config`', $queries);
        $this->assertStringNotContainsString('`grading_key`', $queries);
        $this->assertStringNotContainsString('select * from `lessons`', $queries);
        $this->assertStringNotContainsString('select * from `challenges`', $queries);
    }

    public function test_admin_activity_and_report_months_use_hebron_timezone(): void
    {
        $admin = User::factory()->admin()->create();
        [$child, $lesson, $version] = $this->childLesson();
        $enrollment = $child->enrollment;

        // 22:30 UTC في 18 كانون الأول = 00:30 في 19 كانون الأول بالخليل.
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        try {
            LessonProgress::create([
                'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id,
                'completed_at' => '2026-12-18 22:30:00',
            ]);
            // تسجيل 30 تشرين الثاني 22:30 UTC = 1 كانون الأول بالخليل.
            DB::table('enrollments')->where('id', $enrollment->id)
                ->update(['created_at' => '2026-11-30 22:30:00']);

            $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
            $weekly = collect($dashboard->viewData('weeklyActivity'));
            $this->assertSame('2026-12-19', $weekly->last()['date']);
            $this->assertSame(1, $weekly->last()['lessons']);
            $this->assertSame(0, $weekly->slice(0, 6)->sum('lessons'));

            $report = $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
            $byMonth = collect($report->viewData('byMonth'));
            $this->assertSame('2026-12', $byMonth->first()->month);
            $this->assertSame(1, $byMonth->first()->enrollments_count);
            $this->assertSame(0, $byMonth->firstWhere('month', '2026-11')->enrollments_count);
            $this->assertCount(12, $byMonth);
            $this->assertNotNull($version);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_guarded_migrations_are_idempotent(): void
    {
        $notifications = require database_path('migrations/2026_12_19_000001_create_notifications_table.php');
        $notifications->up(); // الجدول موجود أصلًا: لا انهيار
        $this->assertTrue(Schema::hasTable('notifications'));

        $indexes = require database_path('migrations/2026_12_19_000002_add_performance_indexes.php');
        $indexes->up(); // الفهارس موجودة أصلًا: لا انهيار
        $this->assertTrue(Schema::hasIndex('users', 'users_role_name_index'));

        try {
            $indexes->down();
            $this->assertFalse(Schema::hasIndex('users', 'users_role_name_index'));
            $indexes->down(); // تراجع مكرر: لا انهيار
        } finally {
            $indexes->up();
        }
        $this->assertTrue(Schema::hasIndex('users', 'users_role_name_index'));

        $softDeletes = require database_path('migrations/2026_11_25_104452_add_soft_deletes_to_lessons_table.php');
        $softDeletes->up(); // العمود موجود أصلًا: لا انهيار
        $this->assertTrue(Schema::hasColumn('lessons', 'deleted_at'));
    }

    public function test_password_change_invalidates_other_session_regardless_of_driver(): void
    {
        $parent = User::factory()->parent()->create([
            'password' => Hash::make('old-password-123'),
        ]);

        // جلسة قائمة بهاش كلمة المرور القديمة (كما يخزّنها
        // auth.session بعد الدخول)، ثم تغيّرت كلمة المرور من جلسة
        // أخرى/إعادة تعيين: الطلب التالي يُخرج هذه الجلسة.
        $this->actingAs($parent)
            ->withSession(['password_hash_web_'.$parent->id => $parent->password])
            ->get(route('parent.dashboard'))->assertOk();

        $parent->forceFill(['password' => Hash::make('new-password-456')])->save();

        $this->actingAs($parent->fresh())
            ->withSession(['password_hash_web_'.$parent->id => 'stale-hash-from-old-password'])
            ->get(route('parent.dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_production_host_validation_rejects_local_hosts(): void
    {
        // وحدويًا: أنماط الإنتاج لا تقبل محليًا أبدًا.
        $patterns = ValidateHostMiddleware::trustedPatterns('kodi.example.edu', false);
        $matches = fn (string $host) => collect($patterns)
            ->contains(fn ($pattern) => preg_match('/'.$pattern.'/i', $host) === 1);
        $this->assertTrue($matches('kodi.example.edu'));
        $this->assertTrue($matches('www.kodi.example.edu'));
        $this->assertFalse($matches('evil.test'));
        $this->assertFalse($matches('kodi.local'));
        $this->assertFalse($matches('192.168.1.10'));
        $this->assertFalse($matches('10.0.0.5'));
        $this->assertFalse($matches('localhost'));
        // APP_URL محلي في الإنتاج: لا نمط موثوق أصلًا.
        $this->assertSame([], ValidateHostMiddleware::trustedPatterns('kodi.test', false));
        $this->assertSame([], ValidateHostMiddleware::trustedPatterns('192.168.1.10', false));
        // التطوير يبقى كما كان.
        $devPatterns = ValidateHostMiddleware::trustedPatterns('localhost', true);
        $this->assertTrue(collect($devPatterns)
            ->contains(fn ($pattern) => preg_match('/'.$pattern.'/i', '192.168.1.10') === 1));

        // وسلوكيًا عبر HTTP ببيئة إنتاج مضبوطة في الإعدادات.
        config(['app.env' => 'production', 'app.url' => 'https://kodi.example.edu']);
        try {
            $this->get('https://kodi.example.edu/login')->assertOk();
            $this->get('http://evil.test/login')->assertStatus(400);
            $this->get('http://192.168.1.10/login')->assertStatus(400);
            $this->get('http://localhost/login')->assertStatus(400);
        } finally {
            config(['app.env' => 'testing', 'app.url' => 'http://localhost']);
        }
    }

    public function test_cdn_scripts_have_sri_and_package_license_is_mit(): void
    {
        $bell = file_get_contents(resource_path('views/partials/notification-bell.blade.php'));
        $this->assertStringContainsString(
            'pusher-js@8.4.0/dist/web/pusher.min.js" integrity="sha384-',
            $bell,
        );
        $this->assertStringContainsString(
            'laravel-echo@1.17.0/dist/echo.iife.js" integrity="sha384-',
            $bell,
        );
        $this->assertSame(2, substr_count($bell, 'crossorigin="anonymous"'));

        $package = json_decode(file_get_contents(base_path('package.json')), true);
        $this->assertSame('MIT', $package['license']);
        $this->assertSame('Abdullah Srour', $package['author']);
        $this->assertArrayNotHasKey('repository', $package);
        $lock = json_decode(file_get_contents(base_path('package-lock.json')), true);
        $this->assertSame('MIT', $lock['packages']['']['license']);
    }

    public function test_session_secure_cookie_auto_from_https_app_url(): void
    {
        $originalEnv = $_ENV['APP_URL'] ?? null;
        $originalServer = $_SERVER['APP_URL'] ?? null;
        $originalSecureEnv = $_ENV['SESSION_SECURE_COOKIE'] ?? null;
        $originalSecureServer = $_SERVER['SESSION_SECURE_COOKIE'] ?? null;
        $resetEnvRepository = function (): void {
            $property = new \ReflectionProperty(Env::class, 'repository');
            $property->setValue(null, null);
        };

        try {
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
            putenv('SESSION_SECURE_COOKIE');

            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://kodi.example.edu';
            putenv('APP_URL=https://kodi.example.edu');
            $resetEnvRepository();
            $config = require config_path('session.php');
            $this->assertTrue($config['secure']);

            // ضبط صريح false يغلب التلقائي.
            $_ENV['SESSION_SECURE_COOKIE'] = $_SERVER['SESSION_SECURE_COOKIE'] = 'false';
            putenv('SESSION_SECURE_COOKIE=false');
            $resetEnvRepository();
            $config = require config_path('session.php');
            $this->assertFalse($config['secure']);

            // http محلي بلا ضبط: يبقى null كما كان.
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
            putenv('SESSION_SECURE_COOKIE');
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'http://localhost';
            putenv('APP_URL=http://localhost');
            $resetEnvRepository();
            $config = require config_path('session.php');
            $this->assertNull($config['secure']);
        } finally {
            foreach ([
                ['APP_URL', $originalEnv, $originalServer],
                ['SESSION_SECURE_COOKIE', $originalSecureEnv, $originalSecureServer],
            ] as [$key, $envValue, $serverValue]) {
                if ($envValue === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $envValue;
                }
                if ($serverValue === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $serverValue;
                }
                putenv($envValue === null ? $key : $key.'='.$envValue);
            }
            $resetEnvRepository();
        }
    }

    public function test_image_srcset_dimensions_and_hero_fetchpriority(): void
    {
        $home = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('fetchpriority="high"', $home);
        $this->assertStringContainsString('hero-boy-960.webp', $home);
        $this->assertStringContainsString('960w', $home);
        $this->assertStringContainsString('width="960" height="640"', $home);

        $howItWorks = file_get_contents(resource_path('views/public/how-it-works.blade.php'));
        $this->assertStringContainsString('journey-parent.webp\') }} 1344w', $howItWorks);
        $this->assertStringNotContainsString('journey-parent.webp\') }} 1600w', $howItWorks);

        foreach (['auth-login', 'auth-register', 'auth-forgot', 'booking-family'] as $name) {
            $this->assertFileExists(public_path("images/{$name}-960.webp"));
            [$width] = getimagesize(public_path("images/{$name}-960.webp"));
            $this->assertSame(960, $width);
        }
        $this->get(route('login'))->assertOk()
            ->assertSee('auth-login-960.webp', false);
        $this->get(route('public.booking'))->assertOk()
            ->assertSee('booking-family-960.webp', false);
    }
}
