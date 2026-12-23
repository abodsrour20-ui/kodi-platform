<?php

namespace Tests\Unit;

use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * اختبارات وحدوية لـ LessonMedia::mediaShowUrl: المفاتيح غير الآمنة
 * (اجتياز مسار، مسار مطلق، مخططات غير http/https، هروب عبر رابط
 * رمزي) تعيد null، والملف المحلي الشرعي يعيد رابط media.show.
 */
class LessonMediaShowUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsafe_storage_keys_return_null(): void
    {
        $unsafeKeys = [
            '',
            '../secret.mp4',
            'videos/../../secret.mp4',
            'videos/../secret.mp4',
            '/etc/passwd.mp4',
            'file:///etc/passwd',
            'ftp://example.test/video.mp4',
        ];

        foreach ($unsafeKeys as $key) {
            $media = $this->makeMedia($key);

            $this->assertNull(
                $media->mediaShowUrl(),
                "المفتاح «{$key}» يجب ألا يعطي رابط عرض",
            );
        }
    }

    public function test_http_url_returns_media_show_url(): void
    {
        $media = $this->makeMedia('https://example.test/video.mp4');

        // رابط مبصوم بنسخة الوسيط (?v=) حتى لا يعرض كاش الساعة نسخة قديمة.
        $this->assertStringStartsWith(route('media.show', $media).'?v=', (string) $media->mediaShowUrl());
    }

    public function test_existing_local_file_returns_media_show_url(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('videos/lesson1.mp4', 'fake-video-bytes');
        $media = $this->makeMedia('videos/lesson1.mp4');

        // رابط مبصوم بنسخة الوسيط (?v=) حتى لا يعرض كاش الساعة نسخة قديمة.
        $this->assertStringStartsWith(route('media.show', $media).'?v=', (string) $media->mediaShowUrl());
    }

    public function test_missing_local_file_returns_null(): void
    {
        Storage::fake('local');
        $media = $this->makeMedia('videos/no-such-file.mp4');

        $this->assertNull($media->mediaShowUrl());
    }

    public function test_symlink_escaping_storage_root_returns_null(): void
    {
        Storage::fake('local');
        $root = Storage::disk('local')->path('');
        $outside = tempnam(sys_get_temp_dir(), 'kodi-outside-');
        file_put_contents($outside, 'secret');
        $link = $root.'/escape.mp4';

        try {
            symlink($outside, $link);
            $media = $this->makeMedia('escape.mp4');

            $this->assertNull($media->mediaShowUrl());
        } finally {
            @unlink($link);
            @unlink($outside);
        }
    }

    private ?Level $sharedLevel = null;

    private int $lessonCounter = 0;

    private function makeMedia(string $storageKey): LessonMedia
    {
        // وسائط فيديو واحدة لكل درس (lesson_id, kind فريد)، فدرس
        // جديد لكل مفتاح تحت مستوى مشترك واحد.
        $this->sharedLevel ??= $this->makeLevel();
        $this->lessonCounter++;

        $lesson = Lesson::create([
            'level_id' => $this->sharedLevel->id,
            'title' => 'درس '.$this->lessonCounter,
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => $this->lessonCounter,
        ]);

        return LessonMedia::create([
            'lesson_id' => $lesson->id,
            'kind' => 'video',
            'storage_key' => $storageKey,
            'duration_seconds' => 60,
            'position' => 1,
        ]);
    }

    private function makeLevel(): Level
    {
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار تجريبي',
            'slug' => 'media-show-url-test-path',
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);

        return Level::create([
            'path_version_id' => $pathVersion->id,
            'title' => 'مستوى تجريبي',
            'position' => 1,
        ]);
    }
}
