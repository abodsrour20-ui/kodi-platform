@extends('layouts.app')

@section('title', 'استعادة كلمة المرور')

@section('content')
    <section class="mx-auto max-w-5xl py-10 sm:py-16">
        <div class="grid overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-[0_25px_80px_rgba(15,23,42,0.08)] lg:grid-cols-[1fr_1fr]">
            <div class="p-6 sm:p-8 lg:p-10">
                <div class="mb-8">
                    <p class="text-sm font-black text-brand-blue">استعادة كلمة المرور</p>
                    <h1 class="mt-2 text-3xl font-black text-slate-900">استعادة كلمة المرور</h1>
                    <p class="mt-2 text-base leading-7 text-slate-500">أدخل بريد ولي الأمر المسجل لإرسال رابط إعادة التعيين.</p>
                </div>

                <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="mb-2 block text-sm font-bold text-slate-700">البريد الإلكتروني</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="kody-input" placeholder="example@email.com" dir="ltr">
                    </div>

                    <button type="submit" class="kody-button w-full bg-brand-blue text-white shadow-lg shadow-brand-blue/25 hover:bg-brand-deep">✈ إرسال رابط الاستعادة</button>
                </form>

                <div class="mt-6 text-sm text-slate-600">
                    <p>
                        <a href="{{ route('login') }}" class="kody-link font-bold text-brand-blue">→ العودة لتسجيل الدخول</a>
                    </p>
                </div>
            </div>

            <div class="flex flex-col justify-between bg-gradient-to-br from-slate-900 via-teal-800 to-teal-700 bg-slate-900 p-10 text-white">
                <div>
                    <img src="{{ asset('images/auth-forgot-960.webp') }}" srcset="{{ asset('images/auth-forgot-960.webp') }} 960w, {{ asset('images/auth-forgot.webp') }} 1600w" sizes="(max-width: 1024px) 90vw, 500px" width="960" height="960" alt="مغلف مع قفل" class="float-slow w-full rounded-3xl object-cover" loading="lazy">

                    <h2 class="mt-6 text-3xl font-black leading-tight">نسيت كلمة المرور؟ لا مشكلة</h2>
                    <p class="mt-4 max-w-md text-base leading-8 text-teal-50">أدخل بريدك الإلكتروني وسنرسل لك رابطًا لإعادة تعيين كلمة المرور خلال دقائق.</p>
                </div>

                <div class="mt-8 space-y-3 text-sm text-teal-50">
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span>1 — أدخل بريد ولي الأمر المسجل</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span>2 — افتح رابط الاستعادة من بريدك</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl bg-black/25 px-4 py-3 ring-1 ring-white/20">
                        <span>3 — عيّن كلمة مرور جديدة (10 أحرف على الأقل بحروف وأرقام)</span>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
