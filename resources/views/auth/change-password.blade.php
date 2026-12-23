@extends('layouts.app')

@section('title', 'تغيير كلمة المرور')

@section('content')
    <section class="mx-auto max-w-5xl py-10 sm:py-16">
        <div class="grid overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-[0_25px_80px_rgba(15,23,42,0.08)] lg:grid-cols-[1fr_1fr]">
            <div class="p-6 sm:p-8 lg:p-10">
                <div class="mb-8">
                    <p class="text-sm font-black text-brand-blue">تغيير كلمة المرور</p>
                    <h1 class="mt-2 text-3xl font-black text-slate-900">اختر كلمة مرور جديدة</h1>
                    <p class="mt-2 text-base leading-7 text-slate-500">{{ ($mustChangePassword ?? true) ? 'يجب تغيير كلمة المرور المؤقتة قبل المتابعة.' : 'غيّر كلمة مرورك متى شئت؛ ستحتاج كلمة المرور الحالية أولًا.' }}</p>
                </div>

                <form method="POST" action="{{ route('password.change.update') }}" class="space-y-5">
                    @csrf
                    @method('PUT')

                    @if (! ($mustChangePassword ?? true))
                        <div>
                            <label for="current_password" class="mb-2 block text-sm font-bold text-slate-700">كلمة المرور الحالية</label>
                            <div class="relative">
                                <input id="current_password" name="current_password" @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror type="password" autocomplete="current-password" required class="kody-input kody-password-input" placeholder="أدخل كلمة مرورك الحالية">
                                <button type="button" data-password-toggle data-target="current_password" data-label="كلمة المرور الحالية" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار كلمة المرور الحالية">إظهار</button>
                            </div>
                            @error('current_password')<p id="current_password-error" data-field-error="current_password" class="mt-1 text-sm font-bold text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endif

                    <div>
                        <label for="password" class="mb-2 block text-sm font-bold text-slate-700">كلمة المرور الجديدة</label>
                        <div class="relative">
                            <input id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="pwRules" class="kody-input kody-password-input" placeholder="اكتب كلمة مرور قوية">
                            <button type="button" data-password-toggle data-target="password" data-label="كلمة المرور الجديدة" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار كلمة المرور الجديدة">إظهار</button>
                        </div>
                    </div>

                    {{-- قواعد كلمة المرور الفعلية في المنصة (Password::defaults: 10 أحرف كحد أدنى بحروف وأرقام + confirmed) --}}
                    <div class="rounded-2xl border border-teal-200 bg-teal-50 px-4 py-3 text-[13px] font-bold leading-8 text-teal-900" id="pwRules">
                        <div id="ruleLen"><span class="text-slate-500">○</span> 10 أحرف على الأقل بحروف وأرقام، ولا تتجاوز 72 بايتًا</div>
                        <div id="ruleMatch"><span class="text-slate-500">○</span> كلمتا المرور متطابقتان</div>
                    </div>

                    <div>
                        <label for="password_confirmation" class="mb-2 block text-sm font-bold text-slate-700">تأكيد كلمة المرور</label>
                        <div class="relative">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="kody-input kody-password-input" placeholder="أعد كتابة كلمة المرور">
                            <button type="button" data-password-toggle data-target="password_confirmation" data-label="تأكيد كلمة المرور" class="kody-toggle absolute left-3 top-1/2 -translate-y-1/2 rounded-lg border border-slate-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-slate-600" aria-label="إظهار تأكيد كلمة المرور">إظهار</button>
                        </div>
                    </div>

                    <button type="submit" class="kody-button w-full bg-brand-blue text-white shadow-lg shadow-brand-blue/25 hover:bg-brand-deep">حفظ ومتابعة</button>
                </form>
            </div>

            <div class="flex flex-col justify-between bg-gradient-to-br from-slate-900 via-teal-800 to-teal-700 bg-slate-900 p-10 text-white">
                <div>
                    <div class="flex items-center gap-3">
                        <span class="flex h-[52px] w-[52px] items-center justify-center rounded-[14px] bg-black/25 text-xl font-black text-white">&lt;/&gt;</span>
                        <div>
                            <div class="text-2xl font-black">كودي</div>
                            <div class="text-sm text-teal-100">برمج المستقبل بمرح</div>
                        </div>
                    </div>

                    <h2 class="mt-8 text-3xl font-black leading-tight">كلمة مرور جديدة، بداية جديدة</h2>
                    <p class="mt-4 max-w-md text-base leading-8 text-teal-50">اختر كلمة مرور قوية تتذكرها جيدًا — 10 أحرف على الأقل بحروف وأرقام، ولا تتجاوز 72 بايتًا — {{ ($mustChangePassword ?? true) ? (auth()->user()?->isChild() ? 'وستتابع التعلم فورًا بعد حفظها.' : 'وستتابع إلى لوحتك فورًا بعد حفظها.') : 'وستبقى مسجلًا دخولك بعد حفظها.' }}</p>
                    <img src="{{ asset('images/password-lock-640.webp') }}" srcset="{{ asset('images/password-lock-320.webp') }} 320w, {{ asset('images/password-lock-640.webp') }} 640w, {{ asset('images/password-lock.webp') }} 1920w" sizes="(max-width: 640px) 92vw, 320px" width="640" height="427" alt="قفل يحمي كلمة مرورك الجديدة" class="mt-8 w-full max-w-xs rounded-3xl" loading="lazy">
                </div>

                <div class="mt-8 space-y-3 text-sm text-teal-50">
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">🔒</span>
                        <span>كلمة المرور تُحفظ مجزّأة (bcrypt) ولا تظهر لأحد</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">✅</span>
                        <span>{{ ($mustChangePassword ?? true) ? (auth()->user()?->isChild() ? 'بعد الحفظ ستتابع التعلم مباشرة' : 'بعد الحفظ ستتابع إلى لوحتك مباشرة') : 'بعد الحفظ تبقى جلساتك الأخرى مغلقة' }}</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span aria-hidden="true">🛡️</span>
                        <span>{{ ($mustChangePassword ?? true) ? 'كلمة المرور المؤقتة لا تعمل بعد التغيير' : 'كلمة المرور القديمة لا تعمل بعد التغيير' }}</span>
                    </div>
                </div>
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
