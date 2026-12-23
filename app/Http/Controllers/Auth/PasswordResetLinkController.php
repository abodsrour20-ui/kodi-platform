<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SafeBackRedirect;
use App\Support\SafeLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (Throwable $e) {
            // فشل SMTP لا يكشف شيئًا ولا يكسر الصفحة؛ نفس الرسالة العامة.
            Log::warning('Password reset mail failed', SafeLog::context($e));
            $status = Password::RESET_LINK_SENT;
        }

        // رسالة عامة واحدة دائمًا: رسالة throttle الخاصة كانت
        // أوراكل تعداد — تظهر فقط لبريد مسجل طُلبت استعادته قبل
        // قليل، فتكشف وجود الحساب. الحالة تُسجَّل داخليًا فقط.
        if ($status === Password::RESET_THROTTLED) {
            Log::info('Password reset link throttled (generic response shown)');
        }

        return SafeBackRedirect::response($request, route('password.request'))->with('status', __('passwords.sent'));
    }
}
