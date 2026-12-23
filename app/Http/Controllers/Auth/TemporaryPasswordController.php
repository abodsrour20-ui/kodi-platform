<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Rules\MaxPasswordBytes;
use App\Services\SafeNotifier;
use App\Support\IntendedRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TemporaryPasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.change-password', [
            'mustChangePassword' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $wasMustChangePassword = (bool) $user->must_change_password;

        $rules = [
            'password' => ['required', 'confirmed', Password::defaults(), 'max:72', new MaxPasswordBytes],
        ];
        if (! $user->must_change_password) {
            // تغيير لاحق (ليس المؤقت الأول): إثبات كلمة المرور الحالية
            // حتى لا تكفي جلسة مفتوحة منسية لتغييرها وقفل صاحبها.
            $rules['current_password'] = ['required', 'bail', 'string', new MaxPasswordBytes, 'current_password'];
        }

        $validated = $request->validate($rules, [
            'password.confirmed' => 'تأكيد كلمة المرور غير متطابق.',
            'current_password.required' => 'أدخل كلمة المرور الحالية أولًا.',
            'current_password.current_password' => 'كلمة المرور الحالية غير صحيحة.',
        ]);

        // كلمة المرور المؤقتة نفسها لا تصلح كلمة دائمة.
        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'اختر كلمة مرور جديدة مختلفة عن كلمة المرور الحالية.',
            ]);
        }

        // قفل صف المستخدم وإعادة فحص التجزئة: إعادة تعيين من
        // ولي الأمر أثناء هذا الطلب لا تُكتب فوقها كلمة قديمة.
        $originalHash = $user->password;
        $user = DB::transaction(function () use ($user, $validated, $originalHash) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! hash_equals($originalHash, $locked->password)) {
                throw ValidationException::withMessages([
                    'password' => 'تغيّرت كلمة المرور للتو؛ سجّل الدخول بكلمة المرور الجديدة ثم غيّرها إن احتجت.',
                ]);
            }
            $locked->forceFill([
                'password' => $validated['password'],
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();

            return $locked;
        });
        $user->terminateReverbConnections();
        // النسخة المقفلة هي الحالية: حارس المصادقة كان يحمل النسخة
        // القديمة بعلم التغيير القسري فيعيد التوجيه لصفحة التغيير.
        auth()->setUser($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        // إبطال جلسات الطفل الأخرى: تغيير كلمة المرور لا يترك
        // جلسة قديمة (ربما مسروقة) مفتوحة بالكلمة السابقة.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        // إشعار ولي الأمر (فشله لا يكسر تغيير كلمة المرور).
        $child = $user->childProfile()->with('parent')->first();
        // منع إغراق ولي الأمر: إشعار واحد كل ساعة لكل طفل مهما
        // بدّل كلمات المرور ذهابًا وإيابًا.
        if ($child?->parent) {
            // كتم إشعار فقط: فشل الكاش لا يحوّل نجاح التغيير إلى 500.
            try {
                $notifyParent = \Illuminate\Support\Facades\Cache::add('password-changed-notify:'.$child->id, true, 3600);
            } catch (\Throwable) {
                $notifyParent = true;
            }
            if ($notifyParent && ! SafeNotifier::notify($child->parent, new PasswordChangedNotification($child), 'password-change')) {
                try {
                    \Illuminate\Support\Facades\Cache::forget('password-changed-notify:'.$child->id);
                } catch (\Throwable) {
                }
            }
        }

        $home = match ($user->role) {
            'admin' => route('admin.dashboard'),
            'parent' => route('parent.dashboard'),
            default => route('learn.dashboard'),
        };

        // ولي أمر حجز وهو مطالب بالتغيير: فئة الحجز محفوظة، فيتابع
        // لإنشاء الطفل مباشرة بدل اللوحة (إن لم توجد وجهة مقصودة).
        if ($wasMustChangePassword && $user->isParent()
            && ! $request->session()->has('url.intended')
            && $request->session()->has('booking_age_group')) {
            return redirect()->route('parent.children.create')
                ->with('status', 'تم تغيير كلمة المرور بنجاح. أنشئ حساب طفلك الآن — فئته العمرية مختارة مسبقًا من الحجز.');
        }

        return IntendedRedirect::response($request, $user, $home)
            ->with('status', 'تم تغيير كلمة المرور بنجاح.');
    }
}
