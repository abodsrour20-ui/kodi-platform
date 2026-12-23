<?php

namespace App\Http\Controllers\Admin;

use App\Filters\UserFilter;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        // تطبيق 8: لا شروط where هنا؛ منطق البحث والفلترة والفرز
        // كله في UserFilter وQuery Scopes داخل موديل User.
        $filter = UserFilter::fromRequest($request);
        $users = $filter->apply(User::query())
            ->with('childProfile.parent')
            // withQueryString: روابط الصفحات تحمل الفلاتر الحالية
            // فلا تضيع عند التنقل بين صفحات النتائج.
            ->paginate(20)->withQueryString();

        // بونص التطبيق 8: طلب AJAX يعيد جزء النتائج والترقيم فقط
        // لتحديثه دون إعادة تحميل الصفحة؛ الطلب العادي يعيد الصفحة
        // كاملة فتبقى الفلترة شغالة حتى بلا جافاسكربت.
        if ($request->ajax()) {
            return view('admin.users._results', compact('users', 'filter'));
        }

        return view('admin.users.index', compact('users', 'filter'));
    }

    public function show(User $user): View
    {
        abort_unless(in_array($user->role, ['parent', 'child'], true), 404);
        $user->load(['children', 'childProfile.parent']);

        return view('admin.users.show', compact('user'));
    }

    public function edit(User $user): View
    {
        abort_unless(in_array($user->role, ['parent', 'child'], true), 404);

        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, ['parent', 'child'], true), 404);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $revoked = [];
        DB::transaction(function () use ($user, $data, &$revoked): void {
            $user->forceFill(['is_active' => $data['is_active']])->save();

            if (! $data['is_active']) {
                // قطع Reverb بعد الالتزام: HTTP داخل المعاملة كان
                // يحجز الأقفال ثوانٍ لكل حساب.
                $user->revokeSessionsAndRememberToken(terminateReverb: false);
                $revoked[] = $user;

                // تعطيل الولي يعطّل أطفاله فعليًا، فجلساتهم وكوكي
                // التذكر تُبطل أيضًا وإلا عادت عند إعادة تفعيله.
                if ($user->isParent()) {
                    User::query()
                        ->whereIn('id', $user->children()->pluck('child_user_id'))
                        ->each(function (User $childUser) use (&$revoked) {
                            $childUser->revokeSessionsAndRememberToken(terminateReverb: false);
                            $revoked[] = $childUser;
                        });
                }
            }
        });
        foreach ($revoked as $revokedUser) {
            $revokedUser->terminateReverbConnections();
        }

        $childParentInactive = $data['is_active'] && $user->isChild()
            && $user->childProfile?->parent && ! $user->childProfile->parent->is_active;

        return redirect()->route('admin.users.show', $user)->with('status', $childParentInactive
            ? 'تم تفعيل حساب الطفل، لكنه لن يستطيع الدخول حتى يُفعَّل حساب ولي أمره المعطّل أيضًا.'
            : ($data['is_active']
            ? 'تم تفعيل الحساب بنجاح.'
            : ($user->isParent()
                ? 'تم تعطيل الحساب وإبطال جلساته وجلسات أطفاله.'
                : 'تم تعطيل الحساب وإبطال جلساته.')));
    }
}
