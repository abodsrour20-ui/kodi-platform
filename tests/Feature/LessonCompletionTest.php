<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * إكمال الدرس مخالف لـ SRS.
 *
 * القاعدة (FR-08 / FR-09 / FR-11 / BR-04): يُكمل الدرس تلقائيًا فقط عند
 * تحقق الشروط الثلاثة معًا: مشاهدة الفيديو 90% من الأجزاء الفريدة +
 * قراءة صريحة بزر «قرأت الدرس» + محاولة نشاط صالحة (حتى لو خاطئة).
 * تكرار الثواني لا يُضاعف، والقفز للنهاية وحده لا يكفي.
 */
class LessonCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_challenge_alone_does_not_complete_lesson(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o2',
        ])->assertRedirect();

        $this->assertSame(0, $enrollment->fresh()->xp_total);
        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertNotNull($this->progress($enrollment, $lesson)->activity_tried_at);
    }

    public function test_video_below_90_percent_does_not_complete_lesson(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        // 53.4 من 60 ثانية = 89% — أقل من العتبة (T-03).
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 53.4]],
        ])->assertOk()->assertJson(['watched_percent' => 89, 'video_done' => false]);

        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();

        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o2',
        ])->assertRedirect();

        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertSame(0, $enrollment->fresh()->xp_total);
    }

    public function test_all_three_conditions_complete_lesson_even_with_wrong_challenge(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        // فترتان منفصلتان مجموعهما 54 ثانية = 90% (FR-08).
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 30]],
        ])->assertOk()->assertJson(['watched_percent' => 50, 'video_done' => false]);
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[30, 54]],
        ])->assertOk()->assertJson(['watched_percent' => 90, 'video_done' => true]);

        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);

        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);

        // محاولة خاطئة صالحة تُقبل (FR-09 / FR-11) وتكمل الدرس.
        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o1',
        ])->assertRedirect()->assertSessionHas('challenge_result.is_correct', false);

        $progress = $this->progress($enrollment, $lesson);
        $this->assertNotNull($progress->completed_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
    }

    public function test_reading_after_video_and_challenge_completes_lesson(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertOk()->assertJson(['video_done' => true]);

        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o2',
        ])->assertRedirect();

        // فيديو + محاولة بلا قراءة: لا إكمال.
        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertSame(0, $enrollment->fresh()->xp_total);

        // القراءة هي الشرط الأخير فتُكمل الدرس.
        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
        $this->assertNotNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
    }

    public function test_replayed_ranges_and_jumping_to_end_do_not_count_twice(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        // القفز للنهاية وحده: 6 ثوانٍ من 60 = 10% فقط.
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[54, 60]],
        ])->assertOk()->assertJson(['watched_percent' => 10, 'video_done' => false]);

        // إعادة نفس الجزء لا تُضاعف.
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[54, 60]],
        ])->assertOk()->assertJson(['watched_percent' => 10, 'video_done' => false]);

        // جزء متداخل جزئيًا: [50، 60] يضيف 4 ثوانٍ جديدة فقط (50-54).
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[50, 60]],
        ])->assertOk()->assertJson(['watched_percent' => 16, 'video_done' => false]);
    }

    public function test_parent_cannot_record_video_or_read_for_child_lesson(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $this->actingAs($parent);

        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertForbidden();
        $this->post(route('learn.lessons.read.store', $lesson))->assertForbidden();
        $this->assertDatabaseCount('lesson_progress', 0);
    }

    /**
     * فيديو بلا مصدر قابل للتشغيل (مفتاح تخزين وهمي من
     * الزرع) لا يقبل أي تقدّم — 422 ولا يُسجَّل video_done.
     */
    public function test_video_progress_rejected_when_video_is_not_playable(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        LessonMedia::where('lesson_id', $lesson->id)->where('kind', 'video')
            ->update(['storage_key' => 'lessons/1-1/video']);

        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertStatus(422);

        $this->assertNull(LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)->first());
    }

    public function test_video_progress_rejected_when_lesson_has_no_video(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        LessonMedia::where('lesson_id', $lesson->id)->where('kind', 'video')->delete();

        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertStatus(422);
    }

    /**
     * درس بلا فيديو قابل للتشغيل (مفتاح
     * مزروع وهمي، فيديوه رابط يوتيوب فقط) يُكمل بالقراءة + محاولة
     * نشاط صالحة، دون video_done_at.
     */
    public function test_lesson_without_playable_video_completes_with_read_and_activity_only(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        LessonMedia::where('lesson_id', $lesson->id)->where('kind', 'video')
            ->update(['storage_key' => 'lessons/1-1/video']);

        // محاولة التحدي وحدها لا تكفي (بلا قراءة).
        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o2',
        ])->assertRedirect();
        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);

        // القراءة هي الشرط الأخير — والفيديو معفى (بلا مصدر قابل للتشغيل).
        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();

        $progress = $this->progress($enrollment, $lesson);
        $this->assertNotNull($progress->completed_at);
        $this->assertNull($progress->video_done_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
    }

    /**
     * الاتجاه المعاكس: الدرس الذي فيديوه قابل
     * للتشغيل ما زال يشترط إكمال الفيديو 90% — القراءة + التحدي
     * وحدهما لا تكفيان.
     */
    public function test_playable_video_still_requires_video_completion(): void
    {
        [$user, $enrollment, $lesson, $challenge] = $this->createScenario();
        $this->actingAs($user);

        // قراءة + محاولة صحيحة بلا أي تقدّم فيديو: لا إكمال.
        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();
        $this->post(route('learn.challenges.attempts.store', $challenge), [
            'request_key' => (string) Str::uuid(),
            'option_id' => 'o2',
        ])->assertRedirect();

        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertSame(0, $enrollment->fresh()->xp_total);

        // إكمال 90% من الفيديو يُكمل الدرس.
        $this->openVideoClock($enrollment, $lesson);
        $this->post(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, 54]],
        ])->assertOk()->assertJson(['video_done' => true]);

        $this->assertNotNull($this->progress($enrollment, $lesson)->completed_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
    }

    /**
     * واجهة: رابط الفيديو النصي بلا مصدر قابل
     * للتشغيل لا يظهر في صفحة الدرس عند وجود فيديو يوتيوب (بطاقة
     * يوتيوب تغطيه)، ويُعرض إرشاد الإكمال للطفل. ومسار media.show
     * للمفتاح الوهمي طريق مسدود (404).
     */
    public function test_lesson_page_hides_dead_video_link_when_youtube_video_exists(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        config(['kodi_videos.completion-test-path:1:1' => [
            'id' => 'dQw4w9WgXcQ',
            'lesson' => 'درس تجريبي',
            'video_title' => 'فيديو تجريبي',
            'channel' => 'قناة تجريبية',
            'language' => 'ar',
            'general' => false,
        ]]);

        $video = LessonMedia::where('lesson_id', $lesson->id)->where('kind', 'video')->firstOrFail();
        $video->update(['storage_key' => 'lessons/1-1/video', 'alt_text' => 'رابط الفيديو الوهمي']);

        $this->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('شاهد فيديو الدرس على يوتيوب')
            ->assertSee('بعد مشاهدة الفيديو')
            ->assertDontSee('رابط الفيديو الوهمي');

        $this->get(route('media.show', $video))->assertNotFound();
    }

    /**
     * مواد الدرس بلا مصدر قابل للعرض (تسمية
     * وصورة بمفاتيح مزروعة وهمية) لا تُعرض كروابط ميتة في صفحة
     * الدرس — أي رابط /media/ يظهر في الصفحة يجب ألا يعيد 404.
     */
    public function test_lesson_page_has_no_dead_media_links_for_unviewable_media(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'caption',
            'storage_key' => 'lessons/1-1/caption',
            'duration_seconds' => null,
            'alt_text' => 'نص فيديو وهمي',
            'position' => 2,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'image',
            'storage_key' => 'lessons/1-1/image',
            'duration_seconds' => null,
            'alt_text' => 'صورة وهمية',
            'position' => 3,
        ]);

        $response = $this->get(route('learn.lessons.show', $lesson))->assertOk();

        // لا روابط نصية للمواد الوهمية.
        $response->assertDontSee('نص فيديو وهمي');
        $response->assertDontSee('صورة وهمية');

        // وأي رابط /media/ يظهر في الصفحة فعليًا يجب ألا يعيد 404.
        preg_match_all('#href="[^"]*/media/(\d+)"#', $response->getContent(), $matches);
        foreach (array_unique($matches[1]) as $mediaId) {
            $this->assertNotSame(
                404,
                $this->get(route('media.show', (int) $mediaId))->status(),
                "رابط وسائط ميت في صفحة الدرس: /media/{$mediaId}",
            );
        }
    }

    /**
     * الاتجاه المعاكس: التسمية ذات الملف الحقيقي الموجود على القرص
     * تُربط بمشغّل الفيديو كمسار ترجمة (track) بدل رابط منفصل،
     * ومسار media.show يعيد 200 — الإصلاح لا يخفي مواد حقيقية.
     */
    public function test_lesson_page_links_real_caption_file(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);

        Storage::disk('local')->put('lessons/test/caption.txt', 'نص تجريبي');

        $caption = LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'caption',
            'storage_key' => 'lessons/test/caption.txt',
            'duration_seconds' => null,
            'alt_text' => 'نص حقيقي',
            'position' => 2,
        ]);

        $this->get(route('learn.lessons.show', $lesson))
            ->assertOk()
            ->assertSee('<track kind="captions"', false)
            ->assertSee(route('media.show', $caption), false);

        $this->get(route('media.show', $caption))->assertOk();
    }

    private function progress(Enrollment $enrollment, Lesson $lesson): LessonProgress
    {
        return LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();
    }

    /**
     * @return array{0: User, 1: Enrollment, 2: Lesson, 3: Challenge}
     */
    public function test_mark_read_updates_last_activity_without_completion(): void
    {
        [$user, $enrollment, $lesson] = $this->createScenario();
        $this->actingAs($user);
        $this->assertNull($enrollment->fresh()->last_activity_at);

        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();

        $this->assertNotNull($enrollment->fresh()->last_activity_at);
        $this->assertNull($this->progress($enrollment, $lesson)->completed_at);
    }

    /** محاكاة فتح الدرس قبل دقيقتين: مرساة المشاهدة الخادمية. */
    private function openVideoClock(Enrollment $enrollment, Lesson $lesson): void
    {
        LessonProgress::updateOrCreate(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['xp_awarded' => false, 'video_watch_anchor_at' => now()->subMinutes(2)],
        );
    }

    private function createScenario(): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $user = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
        ]);
        $child = Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'completion-test-path',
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
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس تجريبي',
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => 'https://example.test/video.mp4',
            'duration_seconds' => 60,
            'position' => 1,
        ]);
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id,
            'kind' => 'predict',
            'prompt' => 'ما ناتج التعبير؟',
            'config' => [
                'code' => 'print(2 + 3)',
                'language' => 'python',
                'options' => [
                    ['id' => 'o1', 'text' => '23'],
                    ['id' => 'o2', 'text' => '5'],
                ],
            ],
            'grading_key' => ['option_id' => 'o2'],
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        return [$user, $enrollment, $lesson, $challenge];
    }
}
