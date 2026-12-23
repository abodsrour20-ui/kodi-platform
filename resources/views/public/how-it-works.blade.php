@extends('layouts.public')

@section('title', 'كيف نتعلم')

@push('styles')
    <style>
        /* التصميم المعتمد v3: خط زمني يربط خطوات كل رحلة. */
        .journey-steps .j-step { position: relative; }
        .journey-steps .j-step:not(:last-child)::before { content: ""; position: absolute; right: 23px; top: 66px; bottom: -6px; width: 3px; background: #a7f3d0; border-radius: 3px; }
    </style>
@endpush

@section('content')
    <section class="mx-auto max-w-7xl px-4 pb-8 pt-10 sm:px-6 sm:pt-14 lg:px-8">
        <div class="mx-auto max-w-3xl text-center">
            <p class="text-sm font-black text-brand-blue">كيف نتعلم في كودي؟</p>
            <h1 class="mt-3 text-4xl font-black leading-snug text-slate-900 sm:text-5xl">رحلة واضحة لكل شخص في المنصة</h1>
            <p class="mt-5 text-lg leading-9 text-slate-600">الطفل يتعلم خطوة بخطوة، وولي الأمر يتابع كل تقدم، والمدير يدير المحتوى وينشره — كل دور له رحلته ولوحته الخاصة.</p>
        </div>
    </section>

    {{-- Child journey --}}
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <article class="kody-card overflow-hidden rounded-[2rem]">
            {{-- احتياطي bg-teal-700 (لا teal-600): تباينه مع الأبيض 5.47، بينما teal-600 يعطي 3.74 فقط للسطر الصغير تحت العنوان. --}}
            <div class="flex items-center justify-between gap-4 bg-gradient-to-l from-teal-700 to-teal-800 bg-teal-700 px-7 py-6 text-white sm:px-10">
                <div>
                    <h2 class="text-2xl font-black sm:text-3xl">رحلة الطفل</h2>
                    <p class="mt-1 text-base font-bold text-teal-50">من أول دخول حتى إكمال المسار</p>
                </div>
                <img src="{{ asset('images/journey-child-320.webp') }}" srcset="{{ asset('images/journey-child-320.webp') }} 320w, {{ asset('images/journey-child.webp') }} 1600w" sizes="92px" width="320" height="320" alt="طفل يلوّح" class="float-slow h-[92px] w-[92px] shrink-0 rounded-[1.25rem] bg-white/20 object-cover" loading="lazy">
            </div>
            <div class="journey-steps px-7 py-4 sm:px-10">
                @php
                    $childSteps = [
                        ['t' => 'الدخول الأول', 'd' => 'يدخل الطفل باسم المستخدم وكلمة المرور المؤقتة التي أنشأها ولي أمره، ويُطلب منه تغييرها عند أول دخول.'],
                        ['t' => 'اختبار تحديد المستوى', 'd' => '9 أسئلة قصيرة (3 لكل مستوى) تحدد مستوى البداية: 0–3 للأول، 4–6 للثاني، 7–9 للثالث.'],
                        ['t' => 'الدروس المتسلسلة', 'd' => 'كل درس: اقرأ الشرح، جرّب التحدي، وشاهد 90% من فيديو الدرس المرفوع داخل المنصة إن وُجد (فيديو يوتيوب التعليمي للدعم ولا يُتتبَّع) — ثم يفتح الدرس التالي.'],
                        ['t' => 'اختبار نهاية المستوى', 'd' => '5 أسئلة والنجاح من 80%. النجاح يفتح المستوى التالي أو يكمل المسار، والرسوب يعيد الاختبار.'],
                    ];
                @endphp
                @foreach ($childSteps as $i => $step)
                    <div class="j-step grid grid-cols-[48px_1fr] gap-4 py-[18px]">
                        <span class="z-10 flex h-12 w-12 items-center justify-center rounded-full bg-teal-700 text-xl font-black text-white">{{ $i + 1 }}</span>
                        <div>
                            <h3 class="text-lg font-black text-slate-900">{{ $step['t'] }}</h3>
                            <p class="mt-1 text-base leading-8 text-slate-600">{{ $step['d'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="grid gap-4 px-7 pb-8 sm:grid-cols-3 sm:px-10">
                <div class="rounded-[1.125rem] bg-blue-50 p-5 ring-1 ring-blue-100">
                    <p class="font-black text-blue-700">نقاط XP</p>
                    <p class="mt-1 text-sm leading-7 text-slate-600">نقاط بحسب مكافأة كل درس مكتمل، و30 نقطة لأول اجتياز لاختبار نهاية المستوى.</p>
                </div>
                <div class="rounded-[1.125rem] bg-amber-50 p-5 ring-1 ring-amber-100">
                    <p class="font-black text-amber-700">النجوم</p>
                    <p class="mt-1 text-sm leading-7 text-slate-600">3 نجوم للصحيح من أول مرة، ونجمتان من ثاني مرة، ونجمة للصحيح بعد أخطاء.</p>
                </div>
                <div class="rounded-[1.125rem] bg-emerald-50 p-5 ring-1 ring-emerald-100">
                    <p class="font-black text-emerald-700">الرتب والأوسمة</p>
                    <p class="mt-1 text-sm leading-7 text-slate-600">4 رتب حسب مجموع النقاط (مستكشف، مبرمج واعد، محلّل، خبير) و6 أوسمة إنجاز.</p>
                </div>
            </div>
        </article>
    </section>

    {{-- Parent journey --}}
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <article class="kody-card overflow-hidden rounded-[2rem]">
            <div class="flex items-center justify-between gap-4 bg-gradient-to-l from-blue-600 to-blue-800 bg-blue-600 px-7 py-6 text-white sm:px-10">
                <div>
                    <h2 class="text-2xl font-black sm:text-3xl">رحلة ولي الأمر</h2>
                    <p class="mt-1 text-base font-bold text-blue-50">تسجيل واحد… ومتابعة كاملة لأطفالك</p>
                </div>
                <img src="{{ asset('images/journey-parent-320.webp') }}" srcset="{{ asset('images/journey-parent-320.webp') }} 320w, {{ asset('images/journey-parent.webp') }} 1344w" sizes="92px" width="320" height="427" alt="أم تحمل جهازًا لوحيًا" class="float-slow h-[92px] w-[92px] shrink-0 rounded-[1.25rem] bg-white/20 object-cover" loading="lazy">
            </div>
            <div class="journey-steps px-7 py-4 sm:px-10">
                @php
                    $parentSteps = [
                        ['t' => 'سجّل حسابك', 'd' => 'التسجيل العام ينشئ حساب ولي أمر فقط، ببريدك الإلكتروني وكلمة مرور.'],
                        ['t' => 'أنشئ حسابات أطفالك', 'd' => 'أضف كل طفل باسم مستعار وفئته العمرية، ويحصل على اسم مستخدم وكلمة مرور مؤقتة يغيّرها عند أول دخول.'],
                        ['t' => 'تابع التقدم', 'd' => 'من لوحتك تشاهد تقدم كل طفل ونسبة إنجازه ونتائج اختباراته ومحاولاته وأوسمته وآخر نشاط له.'],
                    ];
                @endphp
                @foreach ($parentSteps as $i => $step)
                    <div class="j-step grid grid-cols-[48px_1fr] gap-4 py-[18px]">
                        <span class="z-10 flex h-12 w-12 items-center justify-center rounded-full bg-blue-600 text-xl font-black text-white">{{ $i + 1 }}</span>
                        <div>
                            <h3 class="text-lg font-black text-slate-900">{{ $step['t'] }}</h3>
                            <p class="mt-1 text-base leading-8 text-slate-600">{{ $step['d'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </article>
    </section>

    {{-- Admin journey --}}
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <article class="kody-card overflow-hidden rounded-[2rem]">
            <div class="flex items-center justify-between gap-4 bg-gradient-to-l from-violet-600 to-violet-800 bg-violet-600 px-7 py-6 text-white sm:px-10">
                <div>
                    <h2 class="text-2xl font-black sm:text-3xl">رحلة المدير</h2>
                    <p class="mt-1 text-base font-bold text-violet-100">إدارة المحتوى والنشر والتقارير</p>
                </div>
                <img src="{{ asset('images/journey-admin-320.webp') }}" srcset="{{ asset('images/journey-admin-320.webp') }} 320w, {{ asset('images/journey-admin.webp') }} 1600w" sizes="92px" width="320" height="320" alt="مدير مع حاسوب محمول" class="float-slow h-[92px] w-[92px] shrink-0 rounded-[1.25rem] bg-white/20 object-cover" loading="lazy">
            </div>
            <div class="journey-steps px-7 py-4 sm:px-10">
                @php
                    $adminSteps = [
                        ['t' => 'إدارة المحتوى', 'd' => 'إنشاء المسارات والمستويات والدروس والوسائط والتحديات وأسئلة الاختبارات من لوحة واحدة.'],
                        ['t' => 'النشر والإصدارات', 'd' => 'ينشر إصدارًا جديدًا من المسار فيُؤرشف السابق تلقائيًا — والطفل يبقى على إصداره دون تأثر.'],
                        ['t' => 'التقارير والحسابات', 'd' => 'تقارير تسجيل وتقدم مجمعة حسب الفئة والمسار والفترة، مع تفعيل الحسابات وتعطيلها.'],
                    ];
                @endphp
                @foreach ($adminSteps as $i => $step)
                    <div class="j-step grid grid-cols-[48px_1fr] gap-4 py-[18px]">
                        <span class="z-10 flex h-12 w-12 items-center justify-center rounded-full bg-violet-600 text-xl font-black text-white">{{ $i + 1 }}</span>
                        <div>
                            <h3 class="text-lg font-black text-slate-900">{{ $step['t'] }}</h3>
                            <p class="mt-1 text-base leading-8 text-slate-600">{{ $step['d'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </article>
    </section>

    {{-- Placement test explainer --}}
    <section class="mx-auto max-w-7xl px-4 pb-16 pt-4 sm:px-6 lg:px-8">
        <div class="rounded-[2rem] bg-gradient-to-l from-brand-navy to-brand-blue bg-brand-navy px-6 py-10 text-white shadow-glow sm:px-10">
            <h2 class="text-2xl font-black sm:text-3xl">اختبار تحديد المستوى — كيف يعمل؟</h2>
            <div class="mt-6 grid gap-6 md:grid-cols-3">
                <div class="rounded-3xl bg-black/25 p-6 ring-1 ring-white/20">
                    <p class="text-3xl font-black">9 أسئلة</p>
                    <p class="mt-2 text-sm leading-7 text-blue-50">3 أسئلة لكل مستوى من مستويات المسار الثلاثة، تُعرض قبل فتح أي درس.</p>
                </div>
                <div class="rounded-3xl bg-black/25 p-6 ring-1 ring-white/20">
                    <p class="text-3xl font-black">0–3 ← المستوى 1</p>
                    <p class="mt-2 text-sm leading-7 text-blue-50">4–6 ← المستوى 2، و7–9 ← المستوى 3. المستويات الأدنى تُحسب «متجاوَزة بتحديد المستوى» ولا تدخل في حساب التقدم.</p>
                </div>
                <div class="rounded-3xl bg-black/25 p-6 ring-1 ring-white/20">
                    <p class="text-3xl font-black">نتيجة واحدة</p>
                    <p class="mt-2 text-sm leading-7 text-blue-50">تُحفظ نتيجة الاختبار ويُثبَّت مستوى البداية؛ ويمكن إعادة الاختبار لاحقًا للتدرب فقط دون أن يتغير مستوى البداية.</p>
                </div>
            </div>
            <div class="mt-8 text-center">
                <a href="{{ route('placement.start') }}" class="kody-btn inline-flex rounded-full bg-white px-8 py-4 text-base font-black text-slate-900 shadow-xl hover:bg-slate-100">ابدأ اختبار تحديد المستوى</a>
            </div>
        </div>
    </section>
@endsection
