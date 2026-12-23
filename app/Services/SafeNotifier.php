<?php

namespace App\Services;

use App\Support\SafeLog;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * إرسال إشعار لا يكسر العملية الأساسية أبدًا: فشل البث (Reverb) أو
 * البريد (SMTP) يُسجَّل تحذيرًا (WARNING) وتكمل العملية نجاحها كما هو.
 * الإشعار نفسه يبقى محفوظًا في قاعدة البيانات إن وصلت قناتها.
 */
class SafeNotifier
{
    public static function notify(object $notifiable, Notification $notification, string $context = ''): bool
    {
        try {
            $notifiable->notify($notification);

            return true;
        } catch (Throwable $e) {
            // إن حُفظ الإشعار في قاعدة البيانات وفشل البث بعده فقط،
            // فالإشعار وصل فعلًا: نعيد true حتى لا يحرّر المستدعي
            // كتم التكرار فيتضاعف الإشعار عند العملية التالية.
            try {
                if (! empty($notification->id) && method_exists($notifiable, 'notifications')
                    && $notifiable->notifications()->whereKey($notification->id)->exists()) {
                    Log::warning('Notification broadcast failed after database save', [
                        'context' => $context,
                        'notification' => $notification::class,
                        'user_id' => $notifiable->id ?? null,
                        ...SafeLog::context($e),
                    ]);

                    return true;
                }
            } catch (Throwable) {
                // تعذر التحقق نفسه: نكمل كفشل إرسال كامل.
            }
            Log::warning('Notification delivery failed', [
                'context' => $context,
                'notification' => $notification::class,
                'user_id' => $notifiable->id ?? null,
                ...SafeLog::context($e),
            ]);

            return false;
        }
    }
}
