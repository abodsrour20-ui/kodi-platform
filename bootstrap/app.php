<?php

use App\Http\Middleware\AuthenticateSessionMiddleware;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChange;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\LimitRequestBodySizeMiddleware;
use App\Http\Middleware\RequestLoggerMiddleware;
use App\Http\Middleware\SanitizeOldInputMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\ValidateHostMiddleware;
use App\Http\Middleware\ValidateTextInputMiddleware;
use App\Support\SafeBackRedirect;
use App\Support\SafeLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

// انتحال الطريقة للنماذج فقط (PUT/PATCH/DELETE): _method=GET كان
// يجعل CSRF يعامل POST كقراءة ويشغّل GET ذا أثر جانبي.
\Symfony\Component\HttpFoundation\Request::setAllowedHttpMethodOverride(['PUT', 'PATCH', 'DELETE']);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // مصادقة قنوات البث تمر بفحص الحساب النشط أيضًا: حساب معطَّل
    // بجلسة قديمة كان يصادق على قناته الخاصة رغم تعطيله.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'middleware' => ['web', 'auth', 'auth.session', 'active', 'password.change', 'throttle:account-actions'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // خلف بروكسي Render (التطبيق 9): الطلب يصلنا HTTP داخليًا
        // وHTTPS من الخارج، فبدون الثقة بترويسات X-Forwarded-*
        // يظن Laravel أن الرابط http فينكسر توليد الروابط الآمنة
        // وكوكي الجلسة. نثق بالبروكسي في production فقط؛ محليًا
        // لا بروكسي أصلًا فلا نثق بأي ترويسة مزوّرة.
        // نقرأ متغير الخادم الحقيقي مباشرة: env() هنا تسبق تحميل
        // .env، وعلى Render القيمة متغير بيئة فعلي فيصلنا كما هو.
        if (($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'production') {
            $middleware->trustProxies(at: '*');
        }

        // منع تسميم ترويسة Host: روابط استعادة كلمة المرور تُبنى من
        // مضيف الطلب، فمضيف غريب (evil.example) كان يسرق رابط
        // الاستعادة. نثق فقط بمضيف APP_URL وبمضيفات التطوير المحلي
        // (127.0.0.1:8000 وXAMPP وشبكة محلية خاصة) حتى لا ينكسر
        // التشغيل المحلي؛ في الإنتاج يجب ضبط APP_URL على النطاق الحقيقي.
        // الأنماط تُحسب بدالة مؤجلة تُستدعى عند الطلب بعد تحميل
        // الإعدادات: قراءة env() هنا في bootstrap تسبق تحميل .env
        // فكانت تصل أنماط localhost دائمًا، فينكسر النطاق الحقيقي
        // (ونقطته الأخيرة الشرعية) في الإنتاج. subdomains معطَّل
        // لأن نمطنا يشمل www بنقطة أخيرة اختيارية،
        // ونمط Laravel الجاهز كان يثق بمضيف APP_URL المحلي في
        // الإنتاج أيضًا بلا نقطة أخيرة.
        $middleware->trustHosts(at: function (): array {
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

            return ValidateHostMiddleware::trustedPatterns(
                is_string($appHost) ? $appHost : null,
                ValidateHostMiddleware::allowsLocalHosts(
                    is_string(config('app.env')) ? config('app.env') : null,
                ),
            );
        }, subdomains: false);

        // مسجّل الطلبات عالمي وقابل للإنهاء (terminate): مجموعة web
        // لا تعمل أصلًا لمسار غير موجود (404)، والاستثناءات تُرندَر
        // خارج الخط — فكان «كل طلب» لا يشملها. عالميًا + terminate
        // يسجّل الاستجابة النهائية لكل طلب بما فيه 404 و419 و429.
        $middleware->append(RequestLoggerMiddleware::class);
        // ترويسات الأمان على كل رد (بما فيه /up وصفحات الأخطاء)،
        // لا على مسارات الويب فقط.
        $middleware->append(SecurityHeadersMiddleware::class);
        // TrustHosts معطَّل في local/الاختبارات، ففحصنا الخاص يعمل دائمًا.
        $middleware->append(ValidateHostMiddleware::class);

        // تسجيل كل طلبات الويب (النوع، الرابط، زمن التنفيذ) — تكليف Logging.
        // تنقية _old_input بعد بدء الجلسة: حقل نصي أُرسل كمصفوفة
        // كان ينهار عرضه في النموذج العائد بخطأ 500.
        // سقف الجسم في مقدمة مجموعة web قبل أي معالجة ثقيلة.
        $middleware->web(prepend: [
            LimitRequestBodySizeMiddleware::class,
        ]);
        $middleware->web(append: [
            // التنقية أولًا حتى يمر ردّ رفض النص التالف (الذي
            // يُفلِش إدخاله بنفسه) بتنقيتها اللاحقة قبل حفظ
            // الجلسة، فلا يتجاوز سقوف الحجم/النوع.
            SanitizeOldInputMiddleware::class,
            // رفض UTF-8 التالف/البايت الصفري برسالة تحقق قبل أي
            // حفظ أو فحص كلمة مرور (كانا ينهاران بـ500).
            ValidateTextInputMiddleware::class,
        ]);

        $middleware->alias([
            // auth.session بمفتاح بصمة لكل مستخدم (انظر الوسيط).
            'auth.session' => AuthenticateSessionMiddleware::class,
            'active' => EnsureAccountIsActive::class,
            'role' => EnsureUserHasRole::class,
            'password.change' => EnsurePasswordChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // رسالة QueryException تحمل قيم الربط حرفيًا (اسم طفل/بريد/
        // تجزئة/remember_token)؛ نسجّل الصنف وSQLSTATE فقط ونوقف
        // التقرير الافتراضي الذي كان سيطبع الاستثناء كاملًا.
        $exceptions->report(function (PDOException $e) {
            Log::error('Database query failed', SafeLog::context($e));

            return false;
        });
        // ردود الأخطاء (404/429/500) تُبنى خارج خط الوسائط، فترويسات
        // الأمان تُطبَّق عليها هنا أيضًا حتى لا تخرج صفحة خطأ عارية.
        // أخطاء التحقق ترجع عبر SafeBackRedirect: معالج الإطار يثق
        // بـReferer حرفيًا فيحوّل لخارج الموقع إن تحكم فيه مهاجم.
        $exceptions->render(function (\Illuminate\Validation\ValidationException $exception, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return SafeBackRedirect::response($request, route('home'))
                ->withErrors($exception->errors())
                ->withInput($request->except(['password', 'password_confirmation', 'current_password']));
        });
        $exceptions->respond(function ($response, $exception, Request $request) {
            return SecurityHeadersMiddleware::apply($response, $request);
        });
        // حمايات المحتوى المنشور في لوحة المدير ترفض العملية بـ422؛
        // نعرض سبب الرفض رسالة عربية في الصفحة نفسها بدل صفحة خطأ خام.
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() !== 422
                || ! $request->is('admin', 'admin/*')
                || $request->expectsJson()) {
                return null;
            }

            $message = trim($exception->getMessage())
                ?: 'لا يمكن تنفيذ هذه العملية على المحتوى الحالي.';

            // رجوع آمن: Referer خارجي أو صفحة الدخول أو نفس
            // الرابط الحالي لا يبتلع رسالة الرفض ولا يحوّل للخارج.
            return SafeBackRedirect::response(
                $request,
                route('admin.dashboard'),
                rejectGuestPages: true,
                rejectCurrentPath: true,
            )->with('error', $message);
        });
    })->create();
