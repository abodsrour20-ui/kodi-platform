@extends('layouts.app')

@section('title', 'تسجيل الدخول')

@section('content')
    <section class="mx-auto max-w-5xl py-10 sm:py-16">
        <div class="grid overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-[0_25px_80px_rgba(15,23,42,0.08)] lg:grid-cols-[1.1fr_0.9fr]">
            <div class="flex flex-col justify-between bg-gradient-to-br from-slate-900 via-brand-blue to-brand-green bg-slate-900 p-10 text-white">
                <div>
                    <img src="{{ asset('images/auth-login-960.webp') }}" srcset="{{ asset('images/auth-login-960.webp') }} 960w, {{ asset('images/auth-login.webp') }} 1920w" sizes="(max-width: 1024px) 90vw, 500px" width="960" height="640" alt="طفلان يتعلمان البرمجة" class="float-slow w-full rounded-3xl object-cover" loading="lazy">

                    <h1 class="mt-6 text-3xl font-black leading-tight">مرحبًا بك مجددًا في رحلتك البرمجية</h1>
                    <p class="mt-4 max-w-md text-base leading-8 text-blue-50">تعلم التفكير المنطقي، وحل التحديات، وبنِ مهاراتك خطوة بخطوة في بيئة عربية مميزة وآمنة.</p>
                </div>

                <div class="space-y-3 text-sm text-blue-50">
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3">
                        <span aria-hidden="true">🎯</span>
                        <span>تحديات عملية وألعاب تعليمية</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3">
                        <span aria-hidden="true">📈</span>
                        <span>متابعة تقدم الطفل ونقاط XP</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3">
                        <span aria-hidden="true">🛡️</span>
                        <span>بيئة آمنة مناسبة للعائلة والطفل</span>
                    </div>
                </div>
            </div>

            <div class="p-6 sm:p-8 lg:p-10">
                <div class="mb-8">
                    <p class="text-sm font-black text-brand-blue">تسجيل الدخول</p>
                    <h2 class="mt-2 text-3xl font-black text-slate-900">مرحبًا بك في كودي</h2>
                    <p class="mt-2 text-base leading-7 text-slate-500">مرحبًا بعودتك إلى منصة كودي التعليمية</p>
                </div>

                @php($selectedRole = in_array(old('role'), ['parent', 'child', 'admin'], true) ? old('role') : 'parent')
                <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
                    @csrf
                {{-- صناديق اختيار نوع الحساب: راديو حقيقي يعمل بلا JavaScript --}}
                <fieldset class="mb-6">
                    <legend class="mb-3 text-sm font-bold text-slate-700">اختر نوع الحساب</legend>
                    <div class="grid grid-cols-3 gap-3">
                        <label data-role-box="parent" class="role-box cursor-pointer rounded-2xl border-2 px-2 py-3 text-center transition has-[:checked]:border-brand-blue has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-blue/40 border-slate-200 bg-white">
                            <input type="radio" name="role" value="parent" class="sr-only" @checked($selectedRole === 'parent')>
                            <span class="block text-2xl" aria-hidden="true">👨‍👩‍👧</span>
                            <span class="mt-1 block text-sm font-black text-slate-800">ولي أمر</span>
                            <span class="mt-0.5 block text-[11px] leading-5 text-slate-500">بالبريد الإلكتروني</span>
                        </label>
                        <label data-role-box="child" class="role-box cursor-pointer rounded-2xl border-2 px-2 py-3 text-center transition has-[:checked]:border-brand-blue has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-blue/40 border-slate-200 bg-white">
                            <input type="radio" name="role" value="child" class="sr-only" @checked($selectedRole === 'child')>
                            <span class="block text-2xl" aria-hidden="true">🧒</span>
                            <span class="mt-1 block text-sm font-black text-slate-800">طفل</span>
                            <span class="mt-0.5 block text-[11px] leading-5 text-slate-500">باسم المستخدم</span>
                        </label>
                        <label data-role-box="admin" class="role-box cursor-pointer rounded-2xl border-2 px-2 py-3 text-center transition has-[:checked]:border-brand-blue has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-blue/40 border-slate-200 bg-white">
                            <input type="radio" name="role" value="admin" class="sr-only" @checked($selectedRole === 'admin')>
                            <span class="block text-2xl" aria-hidden="true">🛡️</span>
                            <span class="mt-1 block text-sm font-black text-slate-800">المدير</span>
                            <span class="mt-0.5 block text-[11px] leading-5 text-slate-500">بالبريد الإلكتروني</span>
                        </label>
                    </div>
                </fieldset>

                    <div>
                        <label id="identityLabel" for="identity" class="mb-2 block text-sm font-bold text-slate-700">البريد الإلكتروني أو اسم المستخدم</label>
                        <input id="identity" name="identity" type="text" inputmode="email" value="{{ old('identity') }}" autocomplete="email" required class="kody-input" placeholder="أدخل بريدك الإلكتروني" dir="ltr">
                    </div>

                    <div>
                        <label for="password" class="mb-2 block text-sm font-bold text-slate-700">كلمة المرور</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" autocomplete="current-password" required class="kody-input kody-password-input" placeholder="أدخل كلمة المرور">
                            <button type="button" data-password-toggle data-target="password" data-label="كلمة المرور" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار كلمة المرور">إظهار</button>
                        </div>
                    </div>

                    <label class="flex min-h-11 items-center gap-2 py-2 text-sm font-medium text-slate-600">
                        <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }} class="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue">
                        تذكرني
                    </label>

                    <button type="submit" class="kody-button w-full bg-brand-blue text-white shadow-lg shadow-brand-blue/25 hover:bg-brand-deep">دخول</button>
                </form>

                <p class="mt-4 text-center text-xs font-bold text-slate-500">الحسابات المعطّلة لا تستطيع الدخول حتى يعيد تفعيلها ولي الأمر أو إدارة المنصة.</p>
                <div class="mt-6 space-y-3 text-sm text-slate-600">
                    <div data-role-links="parent" @if ($selectedRole !== 'parent') hidden @endif>
                        <p>
                            <a href="{{ route('password.request') }}" class="kody-link font-bold text-brand-blue">نسيت كلمة المرور؟</a>
                        </p>
                        <p class="mt-3">
                            لا تمتلك حسابًا؟
                            <a href="{{ route('parent.register') }}" class="kody-link font-bold text-brand-blue">إنشاء حساب ولي أمر</a>
                        </p>
                    </div>
                    <div data-role-links="child" @if ($selectedRole !== 'child') hidden @endif>
                        <p>حساب الطفل ينشئه ولي الأمر من لوحته، وهو من يعيد تعيين كلمة المرور عند نسيانها.</p>
                    </div>
                    <div data-role-links="admin" @if ($selectedRole !== 'admin') hidden @endif>
                        <p>
                            <a href="{{ route('password.request') }}" class="kody-link font-bold text-brand-blue">نسيت كلمة المرور؟</a>
                        </p>
                        <p class="mt-3">حسابات المديرين تُنشأ من النظام.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        // صناديق نوع الحساب في صفحة الدخول: اختيار الصندوق يبدّل حقل المعرّف
        // (بريد إلكتروني لولي الأمر والمدير، اسم مستخدم للطفل) ويحفظ النوع
        // في الحقل المخفي role ليتحقق منه الخادم، ويُظهر الروابط المناسبة
        // لذلك النوع أسفل النموذج (روابط التسجيل/استعادة كلمة المرور).
        (function () {
            var boxes = document.querySelectorAll('[data-role-box]');
            var roleInputs = document.querySelectorAll('input[name="role"]');
            var identity = document.getElementById('identity');
            var label = document.getElementById('identityLabel');
            var linkBlocks = document.querySelectorAll('[data-role-links]');
            if (!boxes.length || !roleInputs.length || !identity || !label) return;

            var configs = {
                parent: { label: 'البريد الإلكتروني', placeholder: 'أدخل بريدك الإلكتروني', type: 'text', inputmode: 'email', autocomplete: 'email' },
                child: { label: 'اسم المستخدم', placeholder: 'أدخل اسم المستخدم', type: 'text', inputmode: 'text', autocomplete: 'username' },
                admin: { label: 'البريد الإلكتروني', placeholder: 'أدخل بريدك الإلكتروني', type: 'text', inputmode: 'email', autocomplete: 'email' }
            };

            function select(role) {
                var cfg = configs[role] || configs.parent;
                label.textContent = cfg.label;
                identity.placeholder = cfg.placeholder;
                identity.type = cfg.type;
                identity.setAttribute('inputmode', cfg.inputmode || 'text');
                identity.setAttribute('autocomplete', cfg.autocomplete);
                boxes.forEach(function (box) {
                    var active = box.getAttribute('data-role-box') === role;
                    box.classList.toggle('border-brand-blue', active);
                    box.classList.toggle('bg-blue-50', active);
                    box.classList.toggle('ring-2', active);
                    box.classList.toggle('ring-brand-blue/20', active);
                    box.classList.toggle('border-slate-200', !active);
                    box.classList.toggle('bg-white', !active);
                });
                linkBlocks.forEach(function (block) {
                    block.hidden = block.getAttribute('data-role-links') !== role;
                });
            }

            roleInputs.forEach(function (input) {
                input.addEventListener('change', function () {
                    select(input.value); /* بلا سرقة تركيز: أسهم الراديو تبقى داخل المجموعة */
                });
            });

            var checked = document.querySelector('input[name="role"]:checked');
            select(checked ? checked.value : 'parent');
        })();
    </script>
@endpush
