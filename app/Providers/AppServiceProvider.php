<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        App::setLocale('ar');

        // سياسة كلمة مرور موحدة: 10 أحرف على الأقل بحروف وأرقام
        // (الافتراضي 8 فقط كان يقبل 12345678/password).
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // منع تسميم Host في الروابط المولّدة (استعادة كلمة المرور):
        // إن ضُبط APP_URL على نطاق حقيقي غير محلي، كل الروابط
        // المطلقة تُبنى منه لا من ترويسة Host الطلب. محليًا
        // (localhost/127.0.0.1) لا نفرض شيئًا حتى يعمل
        // 127.0.0.1:8000 وXAMPP كما هما، وتحميهما trustHosts.
        $appUrl = (string) config('app.url');
        $appScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        if ($appUrl !== '' && $appHost !== ''
            && ! in_array($appHost, ['localhost', '127.0.0.1', '::1'], true)
            && ! str_ends_with($appHost, '.test')
            && ! str_ends_with($appHost, '.local')) {
            URL::forceRootUrl($appScheme !== ''
                ? $appScheme.substr(rtrim($appUrl, '/'), strlen((string) parse_url($appUrl, PHP_URL_SCHEME)))
                : rtrim($appUrl, '/'));
            if ($appScheme === 'https') {
                URL::forceScheme('https');
            }
        }

        // ترقيم الصفحات بالعربية عبر قالب pagination::kodi.
        Paginator::defaultView('pagination.kodi');
        Paginator::defaultSimpleView('pagination.kodi');

        // إن اختير Reverb دون مفاتيح كاملة، نرجع لبث صامت (null) بدل كسر
        // بث log كان سيكتب حمولة الإشعار (وفيها اسم الطفل) في السجل؛
        // broadcasting/auth والإشعارات بخطأ 500 — والتحذير يوضح السبب.
        if (config('broadcasting.default') === 'reverb') {
            $reverb = config('broadcasting.connections.reverb', []);
            if (empty($reverb['key']) || empty($reverb['secret']) || empty($reverb['app_id'])) {
                config(['broadcasting.default' => 'null']);
                Log::warning('BROADCAST_CONNECTION=reverb but REVERB_APP_ID/KEY/SECRET are incomplete; falling back to null (silent) broadcasting.');
            }
        }

        // قفل الدخول يُدار يدويًا في AuthenticatedSessionController
        // ليُحتسب الفاشل فقط؛ وسيط throttle كان يحتسب الناجح أيضًا
        // فيقفل صاحب الحساب بعد دخولات صحيحة متكررة.

        // محددات منفصلة لكل عملية حساسة: الحد العام المشترك كان يجعل
        // محاولات الحجز مثلًا تحظر تسجيل ولي أمر بريء من نفس الشبكة.
        foreach (['booking', 'parent-register', 'password-email', 'password-reset'] as $name) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute(5)->by($name.'|'.$request->ip()));
        }
        RateLimiter::for('public-pages', fn (Request $request) => Limit::perMinute(120)
            ->by('public-pages|'.$request->ip()));
        RateLimiter::for('placement', fn (Request $request) => Limit::perMinute(60)
            ->by('placement|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('account-actions', fn (Request $request) => Limit::perMinute(60)
            ->by('account-actions|'.($request->user()?->id ?? $request->ip())));
        // سقف عام سخي لكل الصفحات المصادقة: يوقف الكشط/الإغراق الآلي
        // بحساب واحد دون مساس بالاستخدام أو العرض الطبيعي.
        RateLimiter::for('authenticated-pages', fn (Request $request) => Limit::perMinute(240)
            ->by('authenticated-pages|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)
            ->by('password-change|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('child-create', fn (Request $request) => Limit::perMinute(6)
            ->by('child-create|'.($request->user()?->id ?? $request->ip())));
        // عمليات ولي الأمر على أطفاله (تعديل/تفعيل/إعادة كلمة مرور):
        // حد سخي لا يمس العرض الطبيعي ويوقف الإساءة الآلية.
        RateLimiter::for('parent-child-ops', fn (Request $request) => Limit::perMinute(20)
            ->by('parent-child-ops|'.($request->user()?->id ?? $request->ip())));
        // استيراد المستخدمين مكلف (bcrypt لكل صف، متزامن): حدّان في
        // الدقيقة للمدير يكفيان إصلاح ملف وإعادة رفعه ولا يسمحان بإغراق
        // الخادم بطلبات استيراد متوازية تحجز العمال دقائق.
        RateLimiter::for('users-import', fn (Request $request) => Limit::perMinute(2)
            ->by('users-import|'.($request->user()?->id ?? $request->ip())));
        // تصدير CSV متدفق لكنه يقرأ جدول المستخدمين كاملًا بلا فلاتر؛
        // حد سخي للعرض ويوقف السحب الآلي المتكرر.
        RateLimiter::for('users-export', fn (Request $request) => Limit::perMinute(5)
            ->by('users-export|'.($request->user()?->id ?? $request->ip())));
        // مسارات الطفل: محدد مسمى لكل عملية بمفتاح (الاسم|المستخدم)
        // بدل throttle رقمي مشترك كان يجعل استهلاك عملية يحظر أخرى
        // (تقدم الفيديو يحظر التحدي مثلًا) لنفس الطفل.
        foreach ([
            'video-progress' => 60,
            'media' => 60,
            'avatar' => 240,
            'challenge-attempts' => 20,
            'assessment-attempts' => 20,
            'lesson-read' => 20,
            'broadcast-failure' => 10,
        ] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by($name.'|'.($request->user()?->id ?? $request->ip())));
        }
    }
}
