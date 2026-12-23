<?php

namespace App\Http\Controllers\Auth;

use App\Http\Middleware\AuthenticateSessionMiddleware;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\LoginNotification;
use App\Services\EnrollmentEnsurer;
use App\Services\SafeNotifier;
use App\Support\KodiText;
use App\Support\SafeBackRedirect;
use App\Support\IntendedRedirect;
use App\Support\SafeLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $validated = $request->validate([
                'identity' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string'],
                'remember' => ['nullable', 'boolean'],
                // نوع الحساب المختار من صناديق صفحة الدخول (ولي أمر / طالب / مدير).
                // اختياري للتوافق مع الطلبات القديمة بلا role: عند غيابه يُستدل
                // على نوع الحساب من صيغة المعرّف كما كان سابقًا.
                'role' => ['nullable', 'string', 'in:parent,child,admin'],
            ]);
        } catch (ValidationException $e) {
            // فشل التحقق يسبق قفل الدخول فكان بلا أي حد: طلبات
            // مشوَّهة/ضخمة لا نهائية تُفلِش إدخالها للجلسة كل
            // مرة. حدّ منفصل للـIP (60/دقيقة كسقف فاشلات الـIP)
            // يحتسب فشل التحقق وحده فلا يستهلك قفل «الفاشل فقط»
            // ولا يمنع دخولًا سليمًا لاحقًا.
            $this->hitValidationFailureLimit($request);

            throw $e;
        }

        $identity = trim($validated['identity']);
        $selectedRole = $validated['role'] ?? null;

        // bcrypt يقتطع عند 72 بايت: كلمة أطول كانت تُقبل إن طابقت
        // أول 72 بايت. نرفضها قبل بحث الحساب برسالة عامة واحدة
        // للحساب الموجود وغير الموجود فلا يتسرب وجوده.
        if (strlen($validated['password']) > 72) {
            // رفض قبل القفل أيضًا، فيُحتسب على حدّ فشل التحقق
            // المنفصل نفسه حتى لا يكون ممرًا بلا حد حوله.
            $this->hitValidationFailureLimit($request);

            return SafeBackRedirect::response($request, route('login'))->withErrors([
                'identity' => 'بيانات الدخول غير صحيحة.',
            ])->onlyInput('identity', 'role', 'remember');
        }

        // قفل يحتسب الفاشل فقط: 5 فاشلة للمعرّف+IP و60 فاشلة للـIP
        // (رش كلمات مرور على حسابات كثيرة) في الدقيقة. الدخول
        // الناجح لا يُحتسب ويصفّر عدّاد المعرّف.
        // الحجز قبل التحقق: الفحص ثم الاحتساب بعد الفشل كان يسمح
        // لمئات الطلبات المتوازية بتجاوز القفل كلها قبل أول hit.
        // الآن كل محاولة تحجز مكانها أولًا؛ الفاشلة تبقي الحجز
        // محتسبًا، والناجحة تخصم حجزها والفاشلات السابقة لحجزها
        // فقط دون مسح حجوزات متوازية لاحقة.
        // المفتاح تجزئة sha256 للمعرّف+IP: الهوية الخام حتى 255
        // حرفًا كانت تجعل مفتاح الكاش أطول من عمود cache.key
        // ‏varchar(255) في مخزن database فيُقتطع ويتصادم/ينكسر القفل.
        // المعرّف يُطبَّع بطيّ اللكنات قبل التجزئة: ترتيب
        // utf8mb4_unicode_ci يطابق «áccent@…» و«accent@…» و«ACCENT@…»
        // على الحساب نفسه، فكانت كل صيغة لكنة تأخذ عدّاد قفل
        // جديدًا وتتجاوز سقف الخمس الفاشلة بلا نهاية.
        $loginKey = 'login-fail|'.hash('sha256', $this->foldIdentityForLock($identity).'|'.$request->ip());
        $loginIpKey = 'login-fail-ip|'.$request->ip();
        // سقف عام للمعرّف وحده: تدوير IP كان يعطي 5/دقيقة لكل IP
        // بلا حد للحساب. 30 فاشلة/10 دقائق للحساب مهما تعددت
        // العناوين (توازن ضد تخمين موزع دون قفل طويل لصاحبه).
        $loginIdentityKey = 'login-fail-identity|'.hash('sha256', $this->foldIdentityForLock($identity));
        $decrementUpTo = function (string $key, int $amount, int $decay = 60): void {
            $current = (int) RateLimiter::attempts($key);
            if ($current > 0 && $amount > 0) {
                RateLimiter::decrement($key, $decay, min($amount, $current));
            }
        };
        // عدّاد IP أولًا: تجاوزه يُرفض قبل إنشاء مفاتيح معرّف جديدة
        // في مخزن الكاش، وإلا نمت جدول cache بلا حد بمعرّفات فريدة
        // من مصدر واحد رغم رفض كل طلب بـ429.
        $reservedIp = RateLimiter::hit($loginIpKey, 60);
        if ($reservedIp > 60) {
            $decrementUpTo($loginIpKey, 1);
            abort(429);
        }
        $reservedLogin = RateLimiter::hit($loginKey, 60);
        $reservedIdentity = RateLimiter::hit($loginIdentityKey, 600);
        if ($reservedLogin > 5 || $reservedIdentity > 30) {
            // فوق السقف: لا تحقق من كلمة المرور، وحجزنا لا يُحتسب
            // فاشلًا إضافيًا (لا يمدّد القفل ولا يرفع العدّاد).
            $decrementUpTo($loginKey, 1);
            $decrementUpTo($loginIpKey, 1);
            $decrementUpTo($loginIdentityKey, 1, 600);
            abort(429);
        }
        $reservationSettled = false;
        $user = null;

        try {
            if ($selectedRole !== null) {
                // بحث موحّد بالمعرّف (بريد أو اسم مستخدم) ثم مطابقة الدور المختار؛
                // عند عدم المطابقة يُرفض الدخول برسالة عامة لا تكشف وجود الحساب.
                $user = str_contains($identity, '@')
                    ? User::where('email', $identity)->first()
                    : User::where('username', $identity)->first();

                $passwordOk = $user !== null && Hash::check($validated['password'], $user->password);

                if ($user && $user->role !== $selectedRole && $passwordOk) {
                    // كلمة المرور صحيحة لكن نوع الحساب المختار خاطئ:
                    // رسالة تدل على الإصلاح دون كشف النوع الحقيقي.
                    // الحجز المسبق يبقى محتسبًا فاشلًا.
                    Log::warning('Login failed', [
                        'identity' => SafeLog::text($identity),
                        'user_id' => $user->id,
                        'ip' => $request->ip(),
                        'reason' => 'role_mismatch',
                    ]);

                    return SafeBackRedirect::response($request, route('login'))->withErrors([
                        'identity' => 'بيانات الدخول صحيحة لكن نوع الحساب المختار غير مناسب؛ اختر نوع حسابك الصحيح من الأعلى ثم حاول مجددًا.',
                    ])->onlyInput('identity', 'role', 'remember');
                }

                if ($user && $user->role !== $selectedRole) {
                    // تحذير أمني داخلي فقط؛ الرسالة للمستخدم تبقى عامة
                    // متعمَّدة ولا تكشف وجود الحساب ولا نوعه الحقيقي.
                    // لا تُسجَّل كلمة المرور المدخلة أبدًا.
                    // الحجز المسبق يبقى محتسبًا فاشلًا.
                    Log::warning('Login failed', [
                        'identity' => SafeLog::text($identity),
                        'user_id' => $user->id,
                        'ip' => $request->ip(),
                        'reason' => 'role_mismatch',
                    ]);

                    return SafeBackRedirect::response($request, route('login'))->withErrors([
                        'identity' => 'بيانات الدخول غير صحيحة.',
                    ])->onlyInput('identity', 'role', 'remember');
                }
            } else {
                $user = str_contains($identity, '@')
                    ? User::where('email', $identity)->whereIn('role', ['admin', 'parent'])->first()
                    : User::where('username', $identity)->where('role', 'child')->first();
            }

            $passwordOk ??= $user !== null && Hash::check($validated['password'], $user->password);
            $failureReason = match (true) {
                ! $user => 'user_not_found',
                ! $passwordOk => 'invalid_password',
                ! $this->accountsAreActive($user) => 'account_inactive',
                default => null,
            };

            if ($failureReason !== null) {
                if (! $user) {
                    // معادلة التوقيت: غياب الحساب كان يرد فورًا بينما
                    // كلمة المرور الخاطئة لحساب موجود تأخذ زمن bcrypt
                    // كاملًا، فيُكشف وجود الحساب من زمن الرد وحده.
                    // تجزئة وهمية بنفس الكلفة تسد الفارق.
                    Hash::make($validated['password']);
                }

                // تحذير أمني: المعرّف المستهدف وعنوان IP والسبب الداخلي فقط.
                // لا تُسجَّل كلمة المرور المدخلة أبدًا، ولا أي token/session.
                // الحجز المسبق يبقى محتسبًا فاشلًا.
                Log::warning('Login failed', [
                    'identity' => SafeLog::text($identity),
                    'user_id' => $user?->id,
                    'ip' => $request->ip(),
                    'reason' => $failureReason,
                ]);

                return SafeBackRedirect::response($request, route('login'))->withErrors([
                    'identity' => 'بيانات الدخول غير صحيحة.',
                ])->onlyInput('identity', 'role', 'remember');
            }

            // نجاح: خصم حجزنا والفاشلات التي سبقته (تصفير تسلسلي)
            // دون مسح حجوزات/فاشلات متوازية جاءت بعد حجزنا؛ وعدّاد
            // الـIP يخصم حجزنا فقط فتبقى فاشلاته الأخرى محتسبة.
            $decrementUpTo($loginKey, $reservedLogin);
            $decrementUpTo($loginIpKey, 1);
            $decrementUpTo($loginIdentityKey, $reservedIdentity, 600);
            $reservationSettled = true;
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();
            $request->session()->regenerateToken();
            AuthenticateSessionMiddleware::storeFingerprint($request);

            Log::channel('audit')->info('Login succeeded', [
                'user_id' => $user->id,
                'role' => $user->role,
                'ip' => $request->ip(),
            ]);

            if ($user->isChild() && $user->childProfile) {
                EnrollmentEnsurer::ensureForChild($user->childProfile);
            }

            // تنبيه بريدي مرة واحدة كل ساعة لكل حساب كحد أقصى:
            // دخولات ناجحة متكررة بلا حد كانت تفيض بريد صاحب
            // الحساب. أول دخول (لا مفتاح بعد) يُنبَّه دائمًا.
            if ($user->email) {
                // كتم التنبيه ساعةً يُحجز قبل الإرسال ضد التكرار، لكنه
                // يُحرَّر إن فشل الإرسال نفسه حتى لا يضيع تنبيه أمان
                // بسبب عطل بريد عابر؛ وفشل الكاش لا يكسر دخولًا ناجحًا
                // (يُرسَل التنبيه عندها دون كتم).
                $throttleKey = 'login-notification:'.$user->id;
                $reserved = false;
                try {
                    $reserved = Cache::add($throttleKey, true, 3600);
                } catch (Throwable $e) {
                    Log::warning('Login notification throttle cache failed', ['user_id' => $user->id, ...SafeLog::context($e)]);
                    $reserved = true;
                }
                if ($reserved) {
                    $sent = SafeNotifier::notify($user, new LoginNotification(KodiText::dateTime(now()) ?? now()->toDateTimeString(), $request->ip()), 'login');
                    if (! $sent) {
                        try {
                            Cache::forget($throttleKey);
                        } catch (Throwable) {
                            // الكاش نفسه متعطل؛ لا شيء آخر يمكن فعله هنا.
                        }
                    }
                }
            }

            if ($user->must_change_password) {
                // لا يُستهلك url.intended هنا: يبقى في الجلسة فيمرّ عبر صفحة
                // تغيير كلمة المرور، فيعيد update() الطفل إلى وجهته الأصلية.
                return redirect()->route('password.change');
            }

            return IntendedRedirect::response($request, $user, $this->dashboardFor($user));
        } catch (Throwable $e) {
            // خطأ خادم لا فشل دخول: لا يبقى حجزنا محتسبًا.
            if (! $reservationSettled) {
                $decrementUpTo($loginKey, 1);
                $decrementUpTo($loginIpKey, 1);
                $decrementUpTo($loginIdentityKey, 1, 600);
            }
            Log::error('Login error', [
                ...SafeLog::context($e),
                'user_id' => $user?->id,
                'ip' => $request->ip(),
            ]);

            // إعادة الرمي حتى يبقى سلوك معالج أخطاء Laravel كما هو.
            throw $e;
        }
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()?->terminateReverbConnections();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * حدّ فشل تحقق الدخول: 60 في الدقيقة للـIP، منفصل تمامًا
     * عن قفل المحاولات الفاشلة (5 للمعرّف+IP و60 للـIP) فلا
     * يكسر احتساب «الفاشل فقط» ولا يحوّل خطأ صيغة إلى قفل حساب.
     * فوق السقف 429، وحجزنا لا يُحتسب إضافيًا فلا يمدّد الحدّ.
     */
    private function hitValidationFailureLimit(Request $request): void
    {
        $key = 'login-validation-fail-ip|'.$request->ip();
        if (RateLimiter::hit($key, 60) > 60) {
            $current = (int) RateLimiter::attempts($key);
            if ($current > 0) {
                RateLimiter::decrement($key, 60, 1);
            }
            abort(429);
        }
    }

    /**
     * طيّ المعرّف لمفتاح القفل فقط (لا للبحث ولا للعرض): صور
     * العرض الكاملة تصير نصفية، والتفكيك التوافقي NFKD يفصل
     * اللكنة عن حرفها فتُحذف علامات التركيب، وStr::ascii يطوي
     * ما تبقى (ß→ss وæ→ae…)، ثم حروف صغيرة. بلا إضافة intl
     * يبقى طيّ اللكنات عبر Str::ascii وحده. حذف محارف التنسيق
     * (ZWJ وsoft hyphen…) يسدّ صيغًا يتجاهلها ترتيب unicode_ci.
     */
    private function foldIdentityForLock(string $identity): string
    {
        $folded = mb_convert_kana(trim($identity), 'as', 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $folded = \Normalizer::normalize($folded, \Normalizer::FORM_KD) ?: $folded;
        }
        $folded = preg_replace('/[\p{Mn}\p{Cf}]+/u', '', $folded) ?? $folded;

        return Str::lower(Str::ascii($folded));
    }

    private function accountsAreActive(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isChild()) {
            return (bool) $user->childProfile?->parent?->is_active;
        }

        return true;
    }

    private function dashboardFor(User $user): string
    {
        return match ($user->role) {
            'admin' => route('admin.dashboard'),
            'parent' => route('parent.dashboard'),
            default => route('learn.dashboard'),
        };
    }
}
