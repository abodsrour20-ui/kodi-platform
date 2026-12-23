<?php

namespace App\Notifications;

use App\Models\Child;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/** إشعار ولي الأمر عندما يغيّر طفله كلمة مروره بنفسه. */
class PasswordChangedNotification extends Notification
{
    public function __construct(public Child $child) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'تم تغيير كلمة المرور',
            'message' => 'غيّر الطفل '.$this->child->display_name.' كلمة مروره إلى كلمة مرور خاصة به.',
            'child_id' => $this->child->id,
            'url' => route('parent.children.show', $this->child),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        // بث متزامن: لا عامل Queue في التشغيل الموثق، والوظيفة
        // المؤجلة كانت تتراكم بحمولة الإشعار ولا تصل فوريًا.
        return (new BroadcastMessage($this->toDatabase($notifiable)))->onConnection('sync');
    }
}
