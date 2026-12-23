<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * إشعار أمان بالبريد عند نجاح تسجيل الدخول.
 * القناة: البريد فقط، حسب متطلبات التكليف.
 */
class LoginNotification extends Notification
{
    public function __construct(
        public string $loginTime,
        public ?string $ipAddress = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('تنبيه أمان: تم تسجيل الدخول إلى حسابك في كودي')
            ->greeting('مرحبًا '.strtr((string) $notifiable->name, ['\\' => '\\\\', '[' => '\\[', ']' => '\\]', '<' => '\\<', '>' => '\\>']))
            ->line('تم تسجيل الدخول بنجاح إلى حسابك في منصة كودي.')
            ->line('وقت تسجيل الدخول: '.$this->loginTime)
            ->line('عنوان الشبكة: '.($this->ipAddress ?? 'غير معروف'))
            ->line('إذا كنت أنت من سجل الدخول فلا حاجة لأي إجراء. أما إذا لم تكن أنت، فغيّر كلمة المرور فورًا وتواصل مع إدارة المنصة.')
            ->salutation('فريق منصة كودي');
    }
}
