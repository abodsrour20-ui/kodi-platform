<?php

namespace App\Http\Controllers\Auth;

use App\Http\Middleware\AuthenticateSessionMiddleware;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\MaxPasswordBytes;
use App\Support\SafeLog;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class RegisteredParentController extends Controller
{
    public function create(): View
    {
        return view('auth.parent-register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', \Illuminate\Validation\Rules\Password::defaults(), 'max:72', new MaxPasswordBytes, 'confirmed'],
            'age_group' => ['nullable', 'string', 'in:7-9,10-12,13-15'],
        ]);
        $bookingAgeGroup = $validated['age_group'] ?? $request->session()->get('booking_age_group');
        unset($validated['age_group']);

        try {
            // إدخال واحد ذرّي بالدور النهائي: لا لحظة يوجد فيها حساب
            // نشط بدور child الافتراضي إن فشل حفظ ثانٍ.
            $user = new User($validated);
            $user->forceFill([
                'role' => 'parent',
                'is_active' => true,
                'must_change_password' => false,
            ])->save();

            event(new Registered($user));
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->regenerateToken();
            AuthenticateSessionMiddleware::storeFingerprint($request);
            // وجهة محفوظة قبل إنشاء الحساب لا تخص ولي الأمر الجديد
            // (قد تشير لطفل غيره)؛ حذفها حتى لا تستهلك لاحقًا عند
            // تغيير كلمة المرور فتنتهي بـ403 أو تحويل مفاجئ.
            $request->session()->forget('url.intended');
            if ($bookingAgeGroup) {
                $request->session()->put('booking_age_group', $bookingAgeGroup);
            }

            Log::channel('audit')->info('Parent account created', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return redirect()->route('parent.dashboard');
        } catch (QueryException $e) {
            // سباق تسجيلين بنفس البريد: التحقق مرّ عند الاثنين والقيد
            // الفريد حسم عند الإدخال؛ رسالة تحقق عادية لا صفحة 500.
            if (User::where('email', $validated['email'])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'هذا البريد مسجل مسبقًا؛ سجّل الدخول أو استخدم بريدًا آخر.',
                ]);
            }
            // غير مكرر: يُسجَّل كما وعد LOGGING.md قبل إعادة الرمي
            // (catch التالي لا يصله QueryException أبدًا).
            Log::error('Parent registration failed', [
                ...SafeLog::context($e),
                'ip' => $request->ip(),
            ]);
            throw $e;
        } catch (Throwable $e) {
            // لا تُسجَّل كلمة المرور ولا رسالة الاستثناء (قد تحمل
            // قيم الربط)؛ الصنف والكود وعنوان IP فقط.
            Log::error('Parent registration failed', [
                ...SafeLog::context($e),
                'ip' => $request->ip(),
            ]);

            // إعادة الرمي حتى يبقى سلوك معالج أخطاء Laravel كما هو.
            throw $e;
        }
    }
}
