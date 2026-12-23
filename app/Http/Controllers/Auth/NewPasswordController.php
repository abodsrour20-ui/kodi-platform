<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\MaxPasswordBytes;
use App\Support\SafeBackRedirect;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            // توكن كمصفوفة كان ينهار داخل Password::reset بخطأ 500.
            'token' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults(), 'max:72', new MaxPasswordBytes],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => $request->password,
                    'remember_token' => Str::random(60),
                    // إعادة التعيين بالبريد كلمة دائمة: لا تغيير قسري بعدها.
                    'must_change_password' => false,
                ])->save();
                $user->terminateReverbConnections();

                // إبطال جلسات الحساب الأخرى بعد إعادة التعيين.
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                event(new PasswordReset($user));
            },
        );

        // فشل موحّد: اختلاف رسالة «مستخدم غير موجود» عن «توكن غير
        // صالح» كان يؤكد وجود البريد المسجل لأي زائر.
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : SafeBackRedirect::response($request, route('login'))->withErrors(['email' => [__('passwords.token')]]);
    }
}
