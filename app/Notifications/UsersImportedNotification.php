<?php

namespace App\Notifications;

use App\Support\KodiText;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class UsersImportedNotification extends Notification
{
    public function __construct(public int $imported, public int $skipped) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => 'اكتمل استيراد البيانات',
            'message' => KodiText::importSummary($this->imported, $this->skipped, true).'.',
            'url' => route('admin.users.index')];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        // بث متزامن: لا عامل Queue في التشغيل الموثق، والوظيفة
        // المؤجلة كانت تتراكم بحمولة الإشعار ولا تصل فوريًا.
        return (new BroadcastMessage($this->toDatabase($notifiable)))->onConnection('sync');
    }
}
