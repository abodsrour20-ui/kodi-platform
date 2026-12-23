<?php

namespace Tests\Feature;

use App\Models\LessonMedia;
use App\Models\User;
use App\Support\KodiText;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إصلاحات الجولة 21. */
class Round21AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_channel_is_presence_for_reverb_terminate(): void
    {
        $user = User::factory()->parent()->create();
        $channel = $user->receivesBroadcastNotificationsOn();
        $this->assertInstanceOf(PresenceChannel::class, $channel);
        $this->assertSame('presence-App.Models.User.'.$user->id, $channel->name);

        $bell = file_get_contents(resource_path('views/partials/notification-bell.blade.php'));
        $this->assertStringContainsString('echo.join(', $bell);
    }

    public function test_import_summary_grammar_and_http_video_on_https(): void
    {
        $this->assertSame(
            'تم استيراد سجل واحد بنجاح، ولم يُتخطَّ أي سجل مخالف',
            KodiText::importSummary(1, 0),
        );

        config(['app.url' => 'https://kodi.example.edu']);
        $media = new LessonMedia([
            'kind' => 'video',
            'storage_key' => 'http://example.com/lesson.mp4',
            'duration_seconds' => 60,
        ]);
        $this->assertNull($media->playableVideoSrc());

        $media->storage_key = 'https://example.com/lesson.mp4';
        $this->assertSame('https://example.com/lesson.mp4', $media->playableVideoSrc());
    }
}
