<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Child;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * إصلاحات الجولة 8: حدّ رفض وسيط النص على الدخول وسقف حقيبة
 * أخطائه ومفتاحها، عدّ خلايا/عناصر XLSX قبل التحليل، بصمة
 * رابط الأفاتار/الوسائط وETag، طابور تقدم الفيديو وkeepalive،
 * CSS.escape في form-errors، واختبار تحديد مستوى فئة الطفل
 * العمرية في صفحة الدرس المقفل لطفل بلا تسجيل.
 */
class Round8CacheQueueAndLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_huge_error_key_is_folded_to_parent_and_error_bag_is_capped(): void
    {
        $hugeKey = str_repeat('k', 5000);

        // مفتاح ضخم في المستوى الأعلى: الخطأ على input لا على
        // المفتاح نفسه، ولا يُفلَش المفتاح الضخم للإدخال القديم.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => 'a@test.local',
            'password' => 'whatever123',
            $hugeKey => "\xFF",
        ])->assertSessionHasErrors('input');
        $keys = session('errors')->getBag('default')->keys();
        foreach ($keys as $key) {
            $this->assertLessThanOrEqual(255, strlen($key));
        }
        $this->assertArrayNotHasKey($hugeKey, session()->get('_old_input', []));

        // مفتاح ضخم متداخل: الخطأ على الأب.
        $this->from(route('login'))->post(route('login.store'), [
            'role' => 'parent',
            'identity' => 'a@test.local',
            'password' => 'whatever123',
            'nested' => [$hugeKey => "\xFF"],
        ])->assertSessionHasErrors('nested');

        // مئات الحقول التالفة: حقيبة الأخطاء مسقوفة لا عملاقة.
        $fields = ['role' => 'parent', 'identity' => 'a@test.local', 'password' => 'whatever123'];
        foreach (range(0, 199) as $i) {
            $fields['field'.$i] = "\xFF";
        }
        $this->from(route('login'))->post(route('login.store'), $fields)
            ->assertSessionHasErrors();
        $this->assertLessThanOrEqual(
            50,
            count(session('errors')->getBag('default')->keys()),
        );
    }

    public function test_middleware_login_rejection_counts_toward_validation_failure_limit(): void
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);

        // رفض الوسيط (نص تالف) يسبق المتحكم؛ كان يتجاوز حدّ
        // فشل التحقق 60/دقيقة بلا احتساب.
        for ($i = 0; $i < 60; $i++) {
            $this->post(route('login.store'), [
                'role' => 'parent', 'identity' => "\xFF", 'password' => 'whatever123',
            ])->assertSessionHasErrors('identity');
        }
        $this->assertSame(60, RateLimiter::attempts('login-validation-fail-ip|127.0.0.1'));

        // الحادية والستون من الوسيط 429، وفشل تحقق المتحكم على
        // العدّاد نفسه 429 أيضًا (عدّاد مشترك لا ممر حوله).
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => "\xFF", 'password' => 'whatever123',
        ])->assertStatus(429);
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => ['x'], 'password' => 'whatever123',
        ])->assertStatus(429);

        // الحدّ منفصل عن قفل الفاشلات: الدخول السليم يعمل فورًا.
        $this->post(route('login.store'), [
            'role' => 'parent', 'identity' => $parent->email, 'password' => 'password',
        ])->assertRedirect(route('parent.dashboard'));
        $this->assertAuthenticatedAs($parent);
    }

    public function test_xlsx_cells_are_counted_before_sheet_parsing(): void
    {
        $admin = User::factory()->admin()->create();

        // صف واحد ضمن حد الصفوف يحمل خلايا فوق (1000+5)×50+50000:
        // يُرفض بعدّ <c النصي قبل تحليل الورقة.
        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1">'.str_repeat('<c r="A1"/>', 100251).'</row>'
            .'</sheetData></worksheet>';

        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => $this->xlsxFile(['xl/worksheets/sheet1.xml' => $sheet]),
        ])->assertSessionHasErrors('file');
        $this->assertStringContainsString(
            'خلايا أكثر من المسموح',
            session('errors')->first('file'),
        );
    }

    public function test_xlsx_workbook_and_rels_elements_are_counted_before_parsing(): void
    {
        $admin = User::factory()->admin()->create();
        $sheet = $this->validSheet();

        // أكثر من 100 ورقة في workbook.xml.
        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .str_repeat('<sheet name="s" sheetId="1" r:id="rId1"/>', 101)
            .'</sheets></workbook>';
        $rels = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => $this->xlsxFile([
                'xl/workbook.xml' => $workbook,
                'xl/_rels/workbook.xml.rels' => $rels,
                'xl/worksheets/sheet1.xml' => $sheet,
            ]),
        ])->assertSessionHasErrors('file');
        $this->assertStringContainsString(
            'أوراقًا أكثر من المسموح',
            session('errors')->first('file'),
        );
        $this->assertDatabaseMissing('users', ['email' => 'new@test.local']);

        // أكثر من 100 علاقة في workbook.xml.rels.
        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .'<sheet name="s" sheetId="1" r:id="rId1"/>'
            .'</sheets></workbook>';
        $rels = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .str_repeat('<Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/>', 101)
            .'</Relationships>';

        $this->actingAs($admin)->post(route('admin.users.import'), [
            'file' => $this->xlsxFile([
                'xl/workbook.xml' => $workbook,
                'xl/_rels/workbook.xml.rels' => $rels,
                'xl/worksheets/sheet1.xml' => $sheet,
            ]),
        ])->assertSessionHasErrors('file');
        $this->assertStringContainsString(
            'علاقات أكثر من المسموح',
            session('errors')->first('file'),
        );
        $this->assertDatabaseMissing('users', ['email' => 'new@test.local']);
    }

    public function test_avatar_url_is_fingerprinted_and_etag_revalidates(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('uploads/avatars/aaa.jpg', 'first-image');
        Storage::disk('local')->put('uploads/avatars/bbb.jpg', 'second-image-longer');

        $child = Child::factory()->create(['avatar' => 'uploads/avatars/aaa.jpg']);
        $firstUrl = $child->avatarUrl();
        $this->assertStringContainsString('/children/'.$child->id.'/avatar?v=', $firstUrl);

        // تغيير الصورة يغيّر الرابط فورًا رغم كاش الساعة.
        $child->forceFill(['avatar' => 'uploads/avatars/bbb.jpg'])->save();
        $secondUrl = $child->fresh()->avatarUrl();
        $this->assertNotSame($firstUrl, $secondUrl);

        $response = $this->actingAs($child->parent)->get($secondUrl)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $etag = $response->headers->get('ETag');
        $this->assertNotEmpty($etag);

        // إعادة التحقق بنفس ETag: 304 بلا إعادة تنزيل.
        $this->actingAs($child->parent)
            ->get($secondUrl, ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_media_url_is_fingerprinted_and_etag_revalidates(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('lessons/note-a.txt', 'first');
        Storage::disk('local')->put('lessons/note-b.txt', 'second-longer');

        $pathway = Pathway::create(['age_group' => '10-12', 'title' => 'مسار', 'slug' => 'masar-10-12']);
        $version = PathVersion::create(['pathway_id' => $pathway->id, 'version_no' => 1, 'status' => 'published', 'published_at' => now()]);
        $level = Level::create(['path_version_id' => $version->id, 'title' => 'المستوى 1', 'position' => 1]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        $media = LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'image',
            'storage_key' => 'lessons/note-a.txt',
            'duration_seconds' => null, 'alt_text' => 'ملف', 'position' => 1,
        ]);

        $firstUrl = $media->mediaShowUrl();
        $this->assertStringStartsWith(route('media.show', $media).'?v=', (string) $firstUrl);

        // استبدال الوسيط يغيّر الرابط فورًا رغم كاش الساعة.
        $media->forceFill(['storage_key' => 'lessons/note-b.txt'])->save();
        $secondUrl = $media->fresh()->mediaShowUrl();
        $this->assertNotSame($firstUrl, $secondUrl);

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->get($secondUrl)
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, private');
        $etag = $response->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->actingAs($admin)
            ->get($secondUrl, ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_video_progress_queue_only_clears_on_server_ack_and_pagehide_keeps_alive(): void
    {
        $blade = file_get_contents(resource_path('views/lessons/show.blade.php'));

        // طابور مقاطع + keepalive عند pagehide.
        $this->assertStringContainsString('var pendingRanges = [];', $blade);
        $this->assertStringContainsString('keepalive: !!keepalive', $blade);
        $this->assertStringContainsString("window.addEventListener('pagehide'", $blade);
        $this->assertStringContainsString('flush(lastTime, false, true);', $blade);

        // التفريغ بعد إقرار ناجح فقط (response.ok ثم حذف الدفعة
        // بهوية عناصرها)، والفشل يبقي الطابور ويعيد المحاولة.
        $this->assertStringContainsString('if (!response.ok) throw', $blade);
        $this->assertStringContainsString('batch.indexOf(range) === -1', $blade);
        // تهيئة + تفريغ keepalive عند الإغلاق بعد إرسال كل الدفعات.
        $this->assertSame(2, substr_count($blade, 'pendingRanges = []'));
        $catch = substr($blade, strpos($blade, '.catch(function ()', strpos($blade, 'batch.indexOf(range)')));
        $this->assertStringNotContainsString('pendingRanges = pendingRanges.filter', $catch);
        $this->assertStringContainsString('setTimeout(function ()', $catch);
        $this->assertStringContainsString('sendPending(false);', $catch);
    }

    public function test_form_errors_escapes_quoted_keys_with_css_escape(): void
    {
        $blade = file_get_contents(resource_path('views/partials/form-errors.blade.php'));

        $this->assertStringContainsString('CSS.escape(value)', $blade);
        $this->assertStringContainsString("'[name=\"' + escapeSelectorValue(names[i]) + '\"]'", $blade);
        $this->assertStringContainsString("'[data-field-error=\"' + escapeSelectorValue(field) + '\"]'", $blade);
        // لا محدِّد خام بمفتاح غير مهرب.
        $this->assertStringNotContainsString("'[name=\"' + names[i]", $blade);
        $this->assertStringNotContainsString("'[data-field-error=\"' + field", $blade);
    }

    public function test_unenrolled_child_locked_lesson_points_to_own_age_group_placement(): void
    {
        // درس من مسار 7-9 وطفل فئته 10-12 بلا تسجيل: الدليل
        // اختبار تحديد مستوى فئته هو، لا اختبار نسخة الدرس.
        $lessonPlacement = $this->publishedPathwayWithPlacement('7-9', 'masar-7-9');
        $ownPlacement = $this->publishedPathwayWithPlacement('10-12', 'masar-10-12');

        $level = Level::create([
            'path_version_id' => $lessonPlacement->path_version_id,
            'title' => 'المستوى 1', 'position' => 1,
        ]);
        $lesson = Lesson::create([
            'level_id' => $level->id, 'title' => 'درس الصغار', 'body' => 'محتوى',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);

        $parent = User::factory()->parent()->create();
        $childUser = User::factory()->child()->create(['email' => null]);
        Child::create([
            'child_user_id' => $childUser->id, 'parent_user_id' => $parent->id,
            'display_name' => 'طفل', 'age_group' => '10-12', 'avatar' => Child::DEFAULT_AVATAR,
        ]);

        $this->actingAs($childUser)->get(route('learn.lessons.show', $lesson))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل')
            ->assertSee('href="'.route('learn.assessments.show', $ownPlacement).'"', false)
            ->assertDontSee('href="'.route('learn.assessments.show', $lessonPlacement).'"', false);
    }

    private function publishedPathwayWithPlacement(string $ageGroup, string $slug): Assessment
    {
        $pathway = Pathway::create(['age_group' => $ageGroup, 'title' => 'مسار '.$ageGroup, 'slug' => $slug]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id, 'version_no' => 1,
            'status' => 'published', 'published_at' => now(),
        ]);
        $placement = Assessment::create([
            'path_version_id' => $version->id, 'level_id' => null,
            'kind' => 'placement', 'pass_percent' => 50,
        ]);

        return $placement;
    }

    private function validSheet(): string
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
            .'</sheetData></worksheet>';
    }

    /** @param array<string, string> $entries */
    private function xlsxFile(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kodi-xlsx-').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return new UploadedFile($path, 'users.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
