<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

// تنظيف يومي لصفوف الكاش المنتهية (مفاتيح حدود الدخول بمعرّفات
// فريدة لا تُعاد زيارتها فلا يحذفها مخزن قاعدة البيانات وحده).
// يحتاج مشغّل جدولة Laravel (schedule:run كل دقيقة) في الإنتاج.
Schedule::call(function (): void {
    if (Schema::hasTable('cache')) {
        DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
    }
    if (Schema::hasTable('cache_locks')) {
        DB::table('cache_locks')->where('expiration', '<', now()->timestamp)->delete();
    }
})->daily()->name('prune-expired-cache')->withoutOverlapping()->onOneServer();

// حذف الإشعارات المقروءة الأقدم من 90 يومًا حتى لا ينمو الجدول بلا حد.
Schedule::call(function (): void {
    if (Schema::hasTable('notifications')) {
        DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays(90))
            ->delete();
    }
})->daily()->name('prune-read-notifications')->withoutOverlapping()->onOneServer();

// توكنات استعادة منتهية (60 دقيقة) لا تبقى للأبد، وإشعارات غير
// مقروءة أقدم من سنة وفاشلات Queue أقدم من 90 يومًا تُحذف يوميًا.
Schedule::call(function (): void {
    if (Schema::hasTable('password_reset_tokens')) {
        DB::table('password_reset_tokens')->where('created_at', '<', now()->subHour())->delete();
    }
    if (Schema::hasTable('notifications')) {
        DB::table('notifications')->whereNull('read_at')
            ->where('created_at', '<', now()->subDays(365))->delete();
    }
    if (Schema::hasTable('failed_jobs')) {
        DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(90))->delete();
    }
})->daily()->name('prune-expired-tokens-and-old-records')->withoutOverlapping()->onOneServer();

