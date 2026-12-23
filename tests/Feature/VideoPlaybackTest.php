<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * تشغيل الفيديو (FR-08): نقطة تتبع الفيديو موجودة خادمًا،
 * لكن صفحة الدرس كانت تعرض رابطًا خارجيًا فقط دون مشغّل.
 *
 * القاعدة: فيديو مباشر قابل للتشغيل (ملف mp4/webm/ogv عبر رابط مباشر،
 * أو ملف محلي موجود) يُعرض في عنصر <video> حقيقي يرسل الأجزاء
 * المشاهَدة؛ أما الروابط غير المباشرة (مثل يوتيوب) فتبقى رابطًا خارجيًا
 * دون مشغّل وهمي أو تقدّم مختلَق.
 */
class VideoPlaybackTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_mp4_url_renders_real_video_player(): void
    {
        [$user, $lesson] = $this->createScenario('https://example.test/video.mp4');
        $this->actingAs($user);

        $response = $this->get(route('learn.lessons.show', $lesson));

        $response->assertOk();
        $response->assertSee('id="lesson-video"', false);
        $response->assertSee('src="https://example.test/video.mp4"', false);
        $response->assertSee(route('learn.lessons.video-progress.update', $lesson), false);
    }

    public function test_youtube_url_stays_external_link_without_player(): void
    {
        [$user, $lesson] = $this->createScenario('https://www.youtube.com/watch?v=abc123', 'شاهد الفيديو');
        $this->actingAs($user);

        $response = $this->get(route('learn.lessons.show', $lesson));

        $response->assertOk();
        $response->assertDontSee('<video', false);
        $response->assertSee('شاهد الفيديو');
    }

    public function test_existing_local_video_file_renders_player_via_media_route(): void
    {
        Storage::disk('local')->put('lessons/test/video.mp4', 'fake-video-bytes');

        try {
            [$user, $lesson, $media] = $this->createScenario('lessons/test/video.mp4');
            $this->actingAs($user);

            $response = $this->get(route('learn.lessons.show', $lesson));

            $response->assertOk();
            $response->assertSee('id="lesson-video"', false);
            $response->assertSee(route('media.show', $media), false);
        } finally {
            Storage::disk('local')->delete('lessons/test/video.mp4');
        }
    }

    /**
     * مسار محلي بلا امتداد فيديو وبلا ملف
     * (مفتاح وهمي من الزرع) لا يُعرض كمشغّل وهمي ولا كرابط ميت —
     * رابطه النصي كان يؤدي إلى 404 من media.show، فلا يظهر أصلًا.
     */
    public function test_local_path_without_video_extension_or_file_renders_no_player_and_no_dead_link(): void
    {
        // مفتاح التخزين الوهمي من الـ Seeder (بلا امتداد وبلا ملف).
        [$user, $lesson] = $this->createScenario('lessons/1-1/video', 'شاهد الفيديو');
        $this->actingAs($user);

        $response = $this->get(route('learn.lessons.show', $lesson));

        $response->assertOk();
        $response->assertDontSee('<video', false);
        $response->assertDontSee('شاهد الفيديو');
    }

    /**
     * @return array{0: User, 1: Lesson, 2?: LessonMedia}
     */
    private function createScenario(string $storageKey, string $altText = 'فيديو الدرس'): array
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
            'slug' => 'playback-test-path',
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
        $media = LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => $storageKey,
            'duration_seconds' => 60,
            'alt_text' => $altText,
            'position' => 1,
        ]);
        Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        return [$user, $lesson, $media];
    }
}
