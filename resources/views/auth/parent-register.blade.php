@extends('layouts.app')

@section('title', 'تسجيل ولي الأمر')

@section('content')
    <section class="mx-auto max-w-5xl py-10 sm:py-16">
        <div class="grid overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-[0_25px_80px_rgba(15,23,42,0.08)] lg:grid-cols-[1fr_1.1fr]">
            <div class="flex flex-col justify-between bg-gradient-to-br from-slate-900 via-teal-800 to-teal-700 bg-slate-900 p-10 text-white">
                <div>
                    <img src="{{ asset('images/auth-register-960.webp') }}" srcset="{{ asset('images/auth-register-960.webp') }} 960w, {{ asset('images/auth-register.webp') }} 1920w" sizes="(max-width: 1024px) 90vw, 500px" width="960" height="640" alt="حافظة مع قائمة تحقق" class="float-slow w-full rounded-3xl object-cover" loading="lazy">

                    <h1 class="mt-6 text-3xl font-black leading-tight">أنشئ حساب ولي الأمر وابدأ رحلة طفلك الرقمية</h1>
                    <p class="mt-4 max-w-md text-base leading-8 text-teal-50">تابع تقدم طفلك، وأنشئ حسابات أطفالك، واختر المسار المناسب لعمر كل طفل — من لوحة واحدة آمنة.</p>
                </div>

                <div class="mt-8 space-y-3 text-sm text-teal-50">
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">👨‍👩‍👧</span>
                        <span>لوحة ولي الأمر تعرض لك تقدم كل طفل</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">🛡️</span>
                        <span>بيئة آمنة ومناسبة للعائلة والطفل</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">🗺️</span>
                        <span>ثلاثة مسارات حسب الفئة العمرية (7–15 سنة)</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-amber-400 px-4 py-3 font-bold text-[#0F2A2E] ring-1 ring-amber-300">
                        <span>التسجيل العام ينشئ حساب ولي أمر فقط</span>
                    </div>
                </div>
            </div>

            <div class="p-6 sm:p-8 lg:p-10">
                <div class="mb-8">
                    <p class="text-sm font-black text-brand-blue">إنشاء حساب</p>
                    <h2 class="mt-2 text-3xl font-black text-slate-900">تسجيل ولي الأمر</h2>
                    <p class="mt-2 text-base leading-7 text-slate-500">سجّل الآن لمتابعة تعلم أطفالك في منصة كودي</p>
                </div>

                <form method="POST" action="{{ route('parent.register.store') }}" class="space-y-5">
                    @csrf
                    @if (old('age_group'))
                        <input type="hidden" name="age_group" value="{{ old('age_group') }}">
                    @endif

                    <div>
                        <label for="name" class="mb-2 block text-sm font-bold text-slate-700">الاسم الكامل</label>
                        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required class="kody-input" placeholder="أدخل اسمك الكامل">
                    </div>

                    <div>
                        <label for="email" class="mb-2 block text-sm font-bold text-slate-700">البريد الإلكتروني</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required class="kody-input" placeholder="example@email.com" dir="ltr">
                    </div>

                    <div>
                        <label for="password" class="mb-2 block text-sm font-bold text-slate-700">كلمة المرور</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="pwRules" class="kody-input kody-password-input" placeholder="اكتب كلمة مرور قوية">
                            <button type="button" data-password-toggle data-target="password" data-label="كلمة المرور الجديدة" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار كلمة المرور الجديدة">إظهار</button>
                        </div>
                    </div>

                    {{-- قواعد كلمة المرور الفعلية في المنصة (min:8 + confirmed) — التصميم المعتمد v3 --}}
                    <div class="rounded-2xl border border-teal-200 bg-teal-50 px-4 py-3 text-[13px] font-bold leading-8 text-teal-900" id="pwRules">
                        <div id="ruleLen"><span class="text-slate-500">○</span> 10 أحرف على الأقل بحروف وأرقام، ولا تتجاوز 72 بايتًا</div>
                        <div id="ruleMatch"><span class="text-slate-500">○</span> كلمتا المرور متطابقتان</div>
                        <div class="text-xs font-semibold text-slate-500">هذه هي قواعد كلمة المرور الفعلية في المنصة: 10 أحرف كحد أدنى بحروف وأرقام، مع تأكيد كلمة المرور.</div>
                    </div>

                    <div>
                        <label for="password_confirmation" class="mb-2 block text-sm font-bold text-slate-700">تأكيد كلمة المرور</label>
                        <div class="relative">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="kody-input kody-password-input" placeholder="أعد كتابة كلمة المرور">
                            <button type="button" data-password-toggle data-target="password_confirmation" data-label="تأكيد كلمة المرور" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار تأكيد كلمة المرور">إظهار</button>
                        </div>
                    </div>

                    <button type="submit" class="kody-button w-full bg-brand-blue text-white shadow-lg shadow-brand-blue/25 hover:bg-brand-deep">إنشاء الحساب</button>
                </form>

                <p class="mt-6 text-sm text-slate-600">
                    لديك حساب بالفعل؟
                    <a href="{{ route('login') }}" class="kody-link font-bold text-brand-blue">تسجيل الدخول</a>
                </p>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        // فحص حي لقواعد كلمة المرور — نفس منطق معاينة v3 المعتمدة.
        (function () {
            var pw = document.getElementById('password');
            var cf = document.getElementById('password_confirmation');
            if (!pw || !cf) return;
            function upd() {
                var lenOk = [...pw.value].length >= 10 && /\p{L}/u.test(pw.value) && /\p{N}/u.test(pw.value) && new TextEncoder().encode(pw.value).length <= 72;
                var matchOk = pw.value.length > 0 && pw.value === cf.value;
                var l = document.getElementById('ruleLen');
                var m = document.getElementById('ruleMatch');
                if (l) l.innerHTML = '<span class="' + (lenOk ? 'text-emerald-700' : 'text-slate-500') + '">' + (lenOk ? '✓' : '○') + '</span> 10 أحرف على الأقل بحروف وأرقام، ولا تتجاوز 72 بايتًا';
                if (m) m.innerHTML = '<span class="' + (matchOk ? 'text-emerald-700' : 'text-slate-500') + '">' + (matchOk ? '✓' : '○') + '</span> كلمتا المرور متطابقتان';
            }
            pw.addEventListener('input', upd);
                upd();
            cf.addEventListener('input', upd);
        })();
    </script>
@endpush
