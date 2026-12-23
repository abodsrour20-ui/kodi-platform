<?php

namespace App\Http\Controllers;

use App\Support\SafeBackRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()->orderByDesc('id')
            ->paginate(20);

        // عدّاد غير المقروءة باستعلام عدّ فقط، لا بتحميلها كلها.
        $unreadCount = $request->user()->unreadNotifications()->count();
        // لقطة ما رآه المستخدم فعلًا: معرّفات حتى 1000 (دقة كاملة،
        // فالحد الزمني بالثانية يبتلع إشعارًا وصل في الثانية نفسها)،
        // وفوق ذلك حد زمني واحد حتى لا تتضخم الجلسة بلا سقف.
        if ($unreadCount <= 1000) {
            $request->session()->put('notifications_seen_ids', $request->user()->unreadNotifications()->pluck('id')->all());
            $request->session()->forget('notifications_seen_until');
        } else {
            $request->session()->forget('notifications_seen_ids');
            $request->session()->put('notifications_seen_until', now()->toDateTimeString());
        }

        return view('notifications.index', compact('notifications', 'unreadCount'));
    }

    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();

        // idempotent: إعادة التحديد لا تغيّر وقت القراءة الأول.
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return SafeBackRedirect::response($request, route('notifications.index'))->with('status', 'تم تحديد الإشعار كمقروء.');
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $seenIds = $request->session()->pull('notifications_seen_ids');
        $seenUntil = $request->session()->pull('notifications_seen_until');
        if (! is_array($seenIds) && ! is_string($seenUntil)) {
            // بلا لقطة جلسة (نقر مزدوج استهلكها أو طلب مباشر) لا
            // نعلّم شيئًا: تعليم الكل كان يبتلع إشعارات لم يرها.
            return SafeBackRedirect::response($request, route('notifications.index'))
                ->with('status', 'افتح صفحة الإشعارات أولًا ثم حدّد ما رأيته كمقروء.');
        }
        $query = $request->user()->unreadNotifications()->whereNull('read_at');
        if (is_array($seenIds)) {
            $query->whereIn('id', $seenIds);
        } elseif (is_string($seenUntil)) {
            $query->where('created_at', '<=', $seenUntil);
        }
        $query->update(['read_at' => now()]);
        $remaining = $request->user()->unreadNotifications()->count();

        return SafeBackRedirect::response($request, route('notifications.index'))->with('status', $remaining > 0
            ? 'تم تحديد الإشعارات التي رأيتها كمقروءة؛ وصلت إشعارات جديدة لم تُحدَّد بعد.'
            : 'تم تحديد كل الإشعارات كمقروءة.');
    }
}
