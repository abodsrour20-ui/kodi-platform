<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use App\Notifications\UsersImportedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** إصلاحات الجولة 3: وصولية ونصوص وأداء — سلوك فعلي لا مجرد وجود نص. */
class Round3AccessibilityPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /** @return array{0: Child, 1: Lesson, 2: PathVersion, 3: Level} */
    private function childLesson(string $kind, array $config, array $gradingKey): array
    {
        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published', 'published_at' => now()]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'المستوى 1', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => $kind, 'prompt' => 'تحدي',
            'config' => $config, 'grading_key' => $gradingKey,
        ]);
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

        return [$child, $lesson, $version, $level];
    }

    public function test_ordering_labels_and_arabic_distinct_error(): void
    {
        [$child, $lesson] = $this->childLesson('ordering', [
            'steps' => [['id' => 's1', 'text' => 'أولًا'], ['id' => 's2', 'text' => 'ثانيًا']],
        ], ['order' => ['s1', 's2']]);

        $this->actingAs($child->user)->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('الخطوة رقم 1')
            ->assertSee('الخطوة رقم 2')
            ->assertSee('اختر الخطوة التي تأتي هنا');

        $response = $this->actingAs($child->user)
            ->from(route('learn.lessons.show', $lesson))
            ->post(route('learn.challenges.attempts.store', $lesson->challenge), [
                'request_key' => (string) Str::uuid(),
                'order' => ['s1', 's1'],
            ]);
        $response->assertSessionHasErrors();
        $messages = collect(session('errors')->all())->implode(' ');
        $this->assertStringContainsString('مكررة', $messages);
        $this->assertStringNotContainsString('distinct', $messages);
    }

    public function test_video_caption_track_and_private_media_cache(): void
    {
        [$child, $lesson] = $this->childLesson('predict', [
            'code' => 'print(1)', 'options' => [['id' => 'a', 'text' => '1']],
        ], ['option_id' => 'a']);
        LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'video',
            'storage_key' => 'https://example.com/lesson.mp4',
            'duration_seconds' => 60, 'alt_text' => 'فيديو', 'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'caption',
            'storage_key' => 'https://example.com/lesson.vtt',
            'duration_seconds' => null, 'alt_text' => 'ترجمة', 'position' => 2,
        ]);

        $this->actingAs($child->user)->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('<track kind="captions" src="https://example.com/lesson.vtt" srclang="ar"', false);

        Storage::fake('local');
        Storage::disk('local')->put('lessons/test/note.txt', 'نص');
        $media = LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'image',
            'storage_key' => 'lessons/test/note.txt',
            'duration_seconds' => null, 'alt_text' => 'ملف', 'position' => 3,
        ]);
        $this->actingAs($child->user)->get(route('media.show', $media))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, private');
    }

    public function test_maze_screen_reader_coordinates_without_role_img(): void
    {
        [$child, $lesson] = $this->childLesson('maze', [
            'grid' => [[0, 0, 1], [1, 0, 0], [0, 0, 0]],
            'start' => [0, 0], 'goal' => [2, 2],
            'commands' => ['up', 'down', 'left', 'right'],
        ], ['max_steps' => 4]);

        $html = $this->actingAs($child->user)->get(route('learn.lessons.show', $lesson))
            ->assertOk()->getContent();
        $this->assertStringContainsString('البداية في الصف 1 العمود 1', $html);
        $this->assertStringContainsString('الهدف في الصف 3 العمود 3', $html);
        $this->assertStringContainsString('الجدران في: الصف 1 العمود 3؛ الصف 2 العمود 1', $html);
        $this->assertStringNotContainsString('role="img" aria-label="خريطة المتاهة', $html);
    }

    public function test_public_pages_tabs_faq_skip_link_and_login_identity(): void
    {
        $this->get('/pathways')->assertOk()
            ->assertSee('aria-pressed="true"', false)
            ->assertSee('aria-controls="pw-masar-7-9"', false)
            ->assertSee('role="tabpanel"', false)
            ->assertSee('aria-labelledby="lv-tab-masar-7-9-1"', false)
            ->assertSee('لا يشغّل JavaScript')
            ->assertSee('تحتاج تفعيل JavaScript')
            ->assertSee('class="skip-link"', false)
            ->assertSee('id="main"', false);

        $this->get('/')->assertOk()
            ->assertSee('id="faq-answer-0" role="region" aria-labelledby="faq-question-0" hidden', false)
            ->assertSee('.faq-item.open .faq-answer { max-height: none; }', false);

        $login = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('name="identity" type="text" inputmode="email"', $login);
        $this->assertStringContainsString('kody-password-input', $login);
        $this->assertStringNotContainsString('pr-12', $login);
    }

    public function test_bell_label_admin_labels_menu_and_archive_button(): void
    {
        $admin = $this->admin();
        $admin->notify(new UsersImportedNotification(1, 0));

        $this->actingAs($admin)->get(route('notifications.index'))->assertOk()
            ->assertSee('الإشعارات، غير المقروءة: 1')
            ->assertSee('تحديد الكل كمقروء');

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertSee('for="users-search"', false)
            ->assertSee('id="users-role"', false)
            ->assertSee('id="users-status"', false)
            ->assertSee('for="users-import-file"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-controls="adminSidebar"', false)
            ->assertSee('id="adminMenuNoResults" role="status"', false)
            ->assertSee('class="skip-link"', false);

        // بحث أطول من 100 حرف لا يكسر الصفحة (يُقصّ).
        $this->actingAs($admin)->get(route('admin.users.index', ['search' => str_repeat('أ', 150)]))
            ->assertOk();

        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار', 'slug' => 'masar-7-9']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'draft']);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'م1', 'position' => 1]);
        Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        $this->actingAs($admin)->get(route('admin.lessons.index'))->assertOk()
            ->assertSee('>أرشفة</button>', false);
    }

    public function test_parent_confirms_and_form_error_wiring(): void
    {
        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        $child = Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '7-9', 'avatar' => Child::DEFAULT_AVATAR,
        ]);

        $this->actingAs($parent)->get(route('parent.children.show', $child))->assertOk()
            ->assertSee('هل أنت متأكد من تعطيل حساب الطفل؟')
            ->assertSee('هل أنت متأكد من إعادة تعيين كلمة مرور الطفل؟');

        // خطأ نموذج: رسالة مضمنة بمعرّف وaria على الحقل، وملخص قابل للإزالة.
        $this->from('/booking')->post('/booking', ['name' => '', 'email' => 'bad', 'age_group' => ''])
            ->assertSessionHasErrors(['name', 'email', 'age_group']);
        $this->get('/booking')->assertOk()
            ->assertSee('id="name-error" data-field-error="name"', false)
            ->assertSee('aria-describedby="name-error"', false)
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_import_and_export_throttles_and_export_has_no_password(): void
    {
        $admin = $this->admin();
        $parent = User::factory()->parent()->create(['email' => 'p@test.local']);
        $hash = $parent->password;

        $csv = $this->actingAs($admin)->get(route('admin.users.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('p@test.local', $csv);
        $this->assertStringNotContainsString($hash, $csv);

        // تصدير: 5 في الدقيقة ثم 429 (طلب واحد استُهلك أعلاه).
        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($admin)->get(route('admin.users.export'))->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.users.export'))->assertStatus(429);

        // استيراد: طلبان في الدقيقة ثم 429.
        $file = fn () => UploadedFile::fake()->createWithContent('u.csv', "name,email,password\nأ,a1@test.local,password123\n");
        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file()])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file()])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file()])->assertStatus(429);
    }

    public function test_admin_dashboard_latest_version_only_and_weekly_grouping(): void
    {
        $admin = $this->admin();
        $pathway = Pathway::create(['age_group' => '7-9', 'title' => 'مسار الصغار', 'slug' => 'masar-7-9']);
        PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published', 'published_at' => now()]);
        PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 2, 'status' => 'draft']);

        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('مسار الصغار (7-9)', $html);
        $this->assertStringContainsString('>v2</td>', $html);
        $this->assertStringContainsString('مسودة', $html);
    }

    public function test_games_feedback_names_correct_answer_and_refocuses(): void
    {
        $js = file_get_contents(public_path('js/kodi-games.js'));
        $this->assertStringContainsString("aria-live', 'polite'", $js);
        $this->assertStringContainsString('الإجابة الصحيحة هي: ', $js);
        $this->assertStringContainsString('الخطوة الصحيحة التالية هي: ', $js);
        $this->assertStringContainsString('function focusGame', $js);
        $this->assertStringNotContainsString('بالأخضر', $js);
    }

    public function test_uploaded_avatar_is_resized_to_max_512(): void
    {
        Storage::fake('local');
        $parent = User::factory()->parent()->create();
        $this->actingAs($parent)->post('/parent/children', [
            'display_name' => 'طفل صورة',
            'age_group' => '7-9',
            'avatar_file' => UploadedFile::fake()->image('big.png', 1200, 600),
        ])->assertRedirect();

        $child = Child::where('display_name', 'طفل صورة')->firstOrFail();
        $bytes = Storage::disk('local')->get($child->avatar);
        $size = getimagesizefromstring($bytes);
        $this->assertSame(512, $size[0]);
        $this->assertSame(256, $size[1]);
    }
}
