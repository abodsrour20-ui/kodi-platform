<?php

namespace App\Notifications;

use App\Models\Child;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * إشعار داخل الموقع عند إنشاء حساب طفل جديد (عملية إنشاء).
 * القناتان: قاعدة البيانات والبث المتزامن، ليظهر في جرس التنبيهات.
 * ملاحظة أمنية: لا نضع كلمة المرور المؤقتة في الإشعار أبدًا.
 */
class ChildCreatedNotification extends Notification
{
    public function __construct(public Child $child, public bool $hasEnrollment = true) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'تمت إضافة طفل جديد',
            'message' => $this->hasEnrollment
                ? 'تم إنشاء حساب الطفل '.$this->child->display_name.' بنجاح؛ بعد تغيير كلمة مروره المؤقتة عند أول دخول يمكنه بدء رحلة التعلم في كودي.'
                : 'تم إنشاء حساب الطفل '.$this->child->display_name.' بنجاح؛ لا يوجد مسار منشور لفئته العمرية بعد، وسيبدأ فور نشر مسارها بعد تغيير كلمة مروره المؤقتة عند أول دخول.',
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
