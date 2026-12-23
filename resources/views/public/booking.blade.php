@extends('layouts.public')

@section('title', 'احجز الآن')

@section('content')
    <section class="mx-auto max-w-7xl px-4 pb-16 pt-10 sm:px-6 sm:pt-14 lg:px-8">
        <div class="grid items-start gap-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
                <p class="text-sm font-black text-brand-blue">احجز الآن</p>
                <h1 class="mt-3 text-4xl font-black leading-snug text-slate-900 sm:text-5xl">احجز مقعد طفلك في كودي</h1>
                <p class="mt-5 text-lg leading-9 text-slate-600">
                    @auth
                        @if (auth()->user()->isParent())
                            أنت مسجّل كولي أمر؛ اختر الفئة العمرية لطفلك وسيحوّلك النموذج مباشرة إلى إنشاء حساب الطفل.
                        @else
                            الحجز مخصّص لأولياء الأمور؛ حسابك الحالي ليس حساب ولي أمر.
                        @endif
                    @else
                        أخبرنا ببياناتك وسيحوّلك النموذج مباشرة إلى إنشاء حساب ولي الأمر — لا نطلب أي بيانات حساسة هنا،
                        وكل ما تحتاجه بعدها هو إنشاء حساب طفلك من لوحتك.
                    @endauth
                </p>

                <ol class="mt-8 space-y-4">
                    <li class="kody-card flex gap-4 rounded-3xl p-5">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-lg font-black text-teal-800">1</span>
                        <div>
                            <h2 class="font-black text-slate-900">املأ النموذج</h2>
                            <p class="mt-1 text-sm leading-7 text-slate-600">اسمك وبريدك الإلكتروني والفئة العمرية لطفلك — ليُقترح عليه المسار المناسب.</p>
                        </div>
                    </li>
                    <li class="kody-card flex gap-4 rounded-3xl p-5">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-100 text-lg font-black text-emerald-700">2</span>
                        <div>
                            <h2 class="font-black text-slate-900">أنشئ حساب ولي الأمر</h2>
                            <p class="mt-1 text-sm leading-7 text-slate-600">ستنتقل إلى صفحة التسجيل وبريدك معبّأ مسبقًا — أكمل كلمة المرور وادخل إلى لوحتك مباشرة.</p>
                        </div>
                    </li>
                    <li class="kody-card flex gap-4 rounded-3xl p-5">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-lg font-black text-amber-700">3</span>
                        <div>
                            <h2 class="font-black text-slate-900">أنشئ حساب طفلك وابدأ</h2>
                            <p class="mt-1 text-sm leading-7 text-slate-600">من لوحتك أضف طفلك، ثم يبدأ اختبار تحديد المستوى وينطلق في دروسه.</p>
                        </div>
                    </li>
                </ol>

                <div class="mt-8 rounded-3xl border border-emerald-200 bg-emerald-50 p-5">
                    <h2 class="font-black text-emerald-800">ماذا يشمل الحجز؟</h2>
                    <ul class="mt-3 list-disc space-y-2 pr-5 text-sm font-bold text-emerald-900/80">
                        <li>اختبار تحديد مستوى من 9 أسئلة قبل البدء</li>
                        <li>مسار كامل من 3 مستويات، بدروس متدرجة في كل مستوى</li>
                        <li>فيديو وشرح مكتوب بأمثلة وتحديات عملية في كل درس</li>
                        <li>نقاط XP ونجوم ورتب وأوسمة، ولوحة متابعة لولي الأمر</li>
                    </ul>
                </div>
            </div>

            <div class="kody-card rounded-[2rem] p-6 sm:p-8">
                <img src="{{ asset('images/booking-family-960.webp') }}" srcset="{{ asset('images/booking-family-960.webp') }} 960w, {{ asset('images/booking-family.webp') }} 1920w" sizes="(max-width: 900px) 92vw, 800px" width="960" height="640" alt="عائلة تحجز مقعد طفلها في كودي" class="mb-6 w-full rounded-3xl" loading="lazy">
                <h2 class="text-2xl font-black text-slate-900">نموذج الحجز</h2>
                @if (auth()->check() && ! auth()->user()->isParent())
                    <p class="alert mt-4">الحجز مخصّص لأولياء الأمور؛ أنت مسجّل بحساب آخر، فلا حاجة لملء النموذج.</p>
                    <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('learn.dashboard') }}" class="button mt-4">العودة إلى لوحتك</a>
                @else
                <p class="mt-2 text-sm leading-7 text-slate-600">{{ auth()->check() ? 'بياناتك معبّأة من حسابك؛ اختر الفئة العمرية وسيحوّلك النموذج إلى إنشاء حساب طفلك مباشرة.' : 'املأ البيانات وسيحوّلك النموذج إلى إنشاء حساب ولي الأمر مباشرة.' }}</p>

                <form method="POST" action="{{ route('public.booking.store') }}" class="mt-6 space-y-5">
                    @csrf

                    <div>
                        <label for="name" class="mb-2 block text-sm font-black text-slate-800">اسم ولي الأمر</label>
                        <input id="name" name="name" @if (auth()->check()) readonly @endif autocomplete="name" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror type="text" value="{{ old('name', auth()->user()?->name) }}" required maxlength="255" placeholder="مثال: أحمد محمد" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3.5 text-base text-slate-900 transition focus:border-brand-blue focus:outline-none focus:ring-4 focus:ring-brand-blue/15 @error('name') border-red-400 @enderror">
                        @error('name')
                            <p id="name-error" data-field-error="name" class="mt-2 text-sm font-bold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="mb-2 block text-sm font-black text-slate-800">البريد الإلكتروني</label>
                        <input id="email" name="email" @if (auth()->check()) readonly @endif autocomplete="email" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror type="email" value="{{ old('email', auth()->user()?->email) }}" required maxlength="255" placeholder="example@email.com" dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3.5 text-base text-slate-900 transition focus:border-brand-blue focus:outline-none focus:ring-4 focus:ring-brand-blue/15 @error('email') border-red-400 @enderror">
                        @error('email')
                            <p id="email-error" data-field-error="email" class="mt-2 text-sm font-bold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="age_group" class="mb-2 block text-sm font-black text-slate-800">الفئة العمرية للطفل</label>
                        <select id="age_group" name="age_group" @error('age_group') aria-invalid="true" aria-describedby="age_group-error" @enderror required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3.5 text-base font-bold text-slate-900 transition focus:border-brand-blue focus:outline-none focus:ring-4 focus:ring-brand-blue/15 @error('age_group') border-red-400 @enderror">
                            <option value="" disabled {{ old('age_group', $selectedAgeGroup ?? null) ? '' : 'selected' }}>اختر الفئة العمرية</option>
                            <option value="7-9" {{ old('age_group', $selectedAgeGroup ?? null) === '7-9' ? 'selected' : '' }}>7–9 سنوات — المستكشف الصغير (لغة بصرية)</option>
                            <option value="10-12" {{ old('age_group', $selectedAgeGroup ?? null) === '10-12' ? 'selected' : '' }}>10–12 سنة — المبرمج الصاعد (Python)</option>
                            <option value="13-15" {{ old('age_group', $selectedAgeGroup ?? null) === '13-15' ? 'selected' : '' }}>13–15 سنة — المبدع التقني (Python ثم Java)</option>
                        </select>
                        @error('age_group')
                            <p id="age_group-error" data-field-error="age_group" class="mt-2 text-sm font-bold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <p class="rounded-2xl bg-blue-50 px-4 py-3 text-xs leading-6 text-blue-800 ring-1 ring-blue-100">
                        نستخدم بريدك فقط لإنشاء حساب ولي الأمر؛ تُحفظ بيانات النموذج مؤقتًا في جلستك فقط لاستكمال التسجيل.
                    </p>

                    <button type="submit" class="kody-btn w-full rounded-2xl bg-brand-blue px-6 py-4 text-base font-black text-white shadow-xl shadow-brand-blue/30 hover:bg-brand-deep">
                        {{ auth()->check() ? 'متابعة إلى إنشاء حساب الطفل' : 'متابعة إلى إنشاء الحساب' }}
                    </button>

                    @guest
                        <p class="text-center text-sm font-bold text-slate-500">
                            لديك حساب بالفعل؟
                            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center text-brand-blue hover:underline">تسجيل الدخول</a>
                        </p>
                    @endguest
                </form>
                @endif
            </div>
        </div>
    </section>
@endsection
