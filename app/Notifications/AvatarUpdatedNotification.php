<?php

namespace App\Notifications;

use App\Models\Child;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class AvatarUpdatedNotification extends Notification
{
    public function __construct(public string $childName, public ?int $childId = null) {}

    public static function forChild(Child $child): self
    {
        return new self($child->display_name, $child->id);
    }

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        $data = [
            'title' => 'تم تحديث الصورة',
            'message' => 'تم تحديث الصورة الرمزية للطفل '.$this->childName.' بنجاح.',
        ];
        if ($this->childId) {
            $data['child_id'] = $this->childId;
            $data['url'] = route('parent.children.show', $this->childId);
        }

        return $data;
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        // بث متزامن: لا عامل Queue في التشغيل الموثق، والوظيفة
        // المؤجلة كانت تتراكم بحمولة الإشعار ولا تصل فوريًا.
        return (new BroadcastMessage($this->toDatabase($notifiable)))->onConnection('sync');
    }
}
