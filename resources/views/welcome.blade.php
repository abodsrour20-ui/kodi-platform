@extends('layouts.public')

@section('title', 'منصة تعليم البرمجة للأطفال')

@section('content')
    {{-- Hero --}}
    <section class="mx-auto max-w-7xl px-4 pb-10 pt-10 sm:px-6 sm:pt-16 lg:px-8">
        <div class="grid items-center gap-10 lg:grid-cols-[1.3fr_0.7fr]">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-4 py-2 text-xs font-black text-emerald-700 ring-1 ring-emerald-200 sm:text-sm">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8L12 2z"/></svg>
                    منصة عربية لتعليم البرمجة للأطفال من 7 إلى 15 سنة
                </span>

                <h1 class="mt-6 text-4xl font-black leading-[1.25] text-slate-900 sm:text-5xl lg:text-5xl">
                    <span class="block">حوّل شغف طفلك بالشاشات</span>
                    <span class="block">إلى <span class="text-brand-blue">إبداع برمجي</span> حقيقي</span>
                </h1>

                <p class="mt-6 max-w-2xl text-lg leading-9 text-slate-600">
                    في كودي، يتعلم طفلك التفكير المنطقي وأساسيات البرمجة خطوة بخطوة — فيديو تعليمي، شرح مكتوب بأمثلة، ثم تحدٍّ عملي — ويتقدّم عبر النقاط والنجوم والأوسمة، وأنت تتابع كل خطوة من لوحتك.
                </p>

                <div class="mt-8 flex flex-wrap gap-4">
                    <a href="{{ route('public.booking') }}" class="kody-btn inline-flex items-center gap-2 rounded-2xl bg-brand-blue px-7 py-4 text-base font-black text-white shadow-xl shadow-brand-blue/30 hover:bg-brand-deep">
                        احجز الآن
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                    </a>
                    <a href="{{ route('public.pathways') }}" class="kody-btn inline-flex items-center gap-2 rounded-2xl border-2 border-emerald-200 bg-white px-7 py-4 text-base font-black text-slate-800 hover:border-emerald-300 hover:bg-emerald-50">
                        اكتشف المسارات التعليمية
                    </a>
                    <a href="{{ route('placement.start') }}" class="kody-btn inline-flex items-center gap-2 rounded-2xl border-2 border-emerald-200 bg-white px-7 py-4 text-base font-black text-slate-800 hover:border-emerald-300 hover:bg-emerald-50">
                        اختبار تحديد المستوى
                    </a>
                </div>

                <dl class="mt-10 grid max-w-xl grid-cols-3 gap-4 text-center">
                    <div class="flex flex-col rounded-3xl bg-white/80 p-4 shadow-soft ring-1 ring-slate-100">
                        <dt class="order-2 mt-1 text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('pathways', $stats['pathways']) }}</dt>
                        <dd class="order-1 mt-1 text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['pathways'] }}">{{ $stats['pathways'] }}</dd>
                    </div>
                    <div class="flex flex-col rounded-3xl bg-white/80 p-4 shadow-soft ring-1 ring-slate-100">
                        <dt class="order-2 mt-1 text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('levels', $stats['levels']) }}</dt>
                        <dd class="order-1 mt-1 text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['levels'] }}">{{ $stats['levels'] }}</dd>
                    </div>
                    <div class="flex flex-col rounded-3xl bg-white/80 p-4 shadow-soft ring-1 ring-slate-100">
                        <dt class="order-2 mt-1 text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('lessons', $stats['lessons']) }}</dt>
                        <dd class="order-1 mt-1 text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['lessons'] }}">{{ $stats['lessons'] }}</dd>
                    </div>
                </dl>
            </div>

            {{-- التصميم المعتمد v3: رسمة البطل بدل بطاقة تحدي الكود --}}
            <div class="rounded-[3rem] p-6 text-center shadow-glow" style="background: radial-gradient(circle at 50% 40%, #ccfbf1 0%, #a7f3d0 55%, #99f6e4 100%)">
                <img src="{{ asset('images/hero-boy-960.webp') }}" srcset="{{ asset('images/hero-boy-960.webp') }} 960w, {{ asset('images/hero-boy.webp') }} 1920w" sizes="(max-width: 1024px) 90vw, 560px" width="960" height="640" fetchpriority="high" alt="طفل يتعلم البرمجة على الحاسوب" class="float-slow mx-auto max-h-[420px] rounded-[2rem] object-cover">
            </div>
        </div>
    </section>

    {{-- Features --}}
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="text-center">
            <p class="text-sm font-black text-brand-blue">لماذا كودي؟</p>
            <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">تعلّم ممتع… وتقدّم حقيقي</h2>
            <p class="mx-auto mt-4 max-w-2xl text-base leading-8 text-slate-600">كل درس في كودي مبني على ثلاث خطوات: شاهد، اقرأ، جرّب — ولا يُفتح الدرس التالي قبل إكمال قراءة الدرس الحالي ومحاولة تحديه.</p>
        </div>

        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @php
                $features = [
                    ['title' => 'تعلّم تفاعلي', 'text' => 'فيديو تعليمي وشرح مكتوب بأمثلة ثم تحدٍّ عملي في كل درس — الطفل يرتّب ويتوقع ويصلح بنفسه لا يشاهد فقط.', 'bg' => 'bg-blue-50 text-brand-blue', 'icon' => '<polygon points="6 3 20 12 6 21 6 3"></polygon>'],
                    ['title' => 'تحديات برمجية', 'text' => 'أربعة أنواع تحديات: ترتيب، متاهة، توقّع الناتج، وإصلاح الأخطاء — مع تغذية راجعة عربية فورية.', 'bg' => 'bg-emerald-50 text-brand-green', 'icon' => '<rect x="3" y="3" width="18" height="18" rx="2"></rect><path d="M9 9h6v6H9z"></path>'],
                    ['title' => 'نقاط وأوسمة', 'text' => 'نقاط XP بحسب مكافأة كل درس مكتمل و30 نقطة لاجتياز اختبار نهاية المستوى، مع نجوم ورتب وأوسمة تحفّز طفلك.', 'bg' => 'bg-amber-50 text-brand-amber', 'icon' => '<path d="M12 2l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 7.7l5.4-.8L12 2z"/>'],
                    ['title' => 'اختبار تحديد المستوى', 'text' => '9 أسئلة قصيرة قبل البدء تحدد مستوى طفلك الصحيح — فيبدأ من حيث يناسبه لا من الصفر.', 'bg' => 'bg-sky-50 text-brand-sky', 'icon' => '<circle cx="12" cy="12" r="10"></circle><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line>'],
                    ['title' => 'متابعة ولي الأمر', 'text' => 'لوحة خاصة بك تعرض تقدم كل طفل ونتائجه ومحاولاته وأوسمته وآخر نشاط له — لحظة بلحظة.', 'bg' => 'bg-violet-50 text-violet-600', 'icon' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>'],
                    ['title' => 'شرح بالعربية', 'text' => 'واجهة عربية RTL بخط واضح وأزرار كبيرة، وشرح الدروس بالعربية مع مصطلحات البرمجة الإنجليزية كما تُكتب في الكود.', 'bg' => 'bg-rose-50 text-rose-500', 'icon' => '<path d="M4 7V5h16v2"></path><path d="M9 20h6"></path><path d="M12 5v15"></path>'],
                ];
            @endphp
            @foreach ($features as $feature)
                <article class="kody-card kody-card-hover rounded-[1.75rem] p-7">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl {{ $feature['bg'] }} shadow-sm">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $feature['icon'] !!}</svg>
                    </div>
                    <h3 class="mt-5 text-xl font-black text-slate-900">{{ $feature['title'] }}</h3>
                    <p class="mt-3 text-base leading-8 text-slate-600">{{ $feature['text'] }}</p>
                </article>
            @endforeach
        </div>
    </section>

    {{-- Pathways preview --}}
    <section id="paths" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="text-center">
            <p class="text-sm font-black text-brand-blue">المسارات التعليمية</p>
            <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">مسار لكل عمر… ومستوى لكل طفل</h2>
            <p class="mx-auto mt-4 max-w-2xl text-base leading-8 text-slate-600">{{ \App\Support\KodiText::publishedPathways($stats['pathways']) }} بمجموع {{ \App\Support\KodiText::countOblique('levels', $stats['levels']) }} و{{ \App\Support\KodiText::countOblique('lessons', $stats['lessons']) }} — مع اختبار تحديد مستوى قبل البدء واختبار نهاية لكل مستوى.</p>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            <article class="kody-card kody-card-hover overflow-hidden rounded-[1.75rem]">
                <div class="bg-gradient-to-l from-emerald-700 to-emerald-800 bg-emerald-700 px-7 py-5 text-white">
                    <span class="rounded-full bg-black/25 px-3 py-1 text-xs font-black">7–9 سنوات</span>
                    <h3 class="mt-3 text-2xl font-black">المستكشف الصغير</h3>
                    <p class="mt-1 text-sm font-bold text-emerald-50">مغامرات البرمجة للصغار — لغة بصرية</p>
                </div>
                <div class="p-7">
                    <ul class="space-y-3 text-sm font-bold text-slate-700">
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-black text-emerald-700">1</span> المستوى الأول: التسلسل</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-black text-emerald-700">2</span> المستوى الثاني: التكرار والعدّ</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-black text-emerald-700">3</span> المستوى الثالث: الشرط وتتبُّع الناتج</li>
                    </ul>
                    <a href="{{ route('public.pathways') }}#path-7-9" aria-label="تعرّف على مسار المستكشف الصغير (7–9 سنوات)" class="mt-6 inline-flex font-black text-brand-green hover:underline">تعرّف على المسار ←</a>
                </div>
            </article>

            <article class="kody-card kody-card-hover overflow-hidden rounded-[1.75rem]">
                <div class="bg-gradient-to-l from-brand-blue to-brand-deep bg-brand-blue px-7 py-5 text-white">
                    <span class="rounded-full bg-black/25 px-3 py-1 text-xs font-black">10–12 سنة</span>
                    <h3 class="mt-3 text-2xl font-black">المبرمج الصاعد</h3>
                    <p class="mt-1 text-sm font-bold text-blue-50">مسار البرمجة للمبدعين — Python</p>
                </div>
                <div class="p-7">
                    <ul class="space-y-3 text-sm font-bold text-slate-700">
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-black text-teal-800">1</span> المستوى الأول: print والمتغيرات</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-black text-teal-800">2</span> المستوى الثاني: if / else</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-black text-teal-800">3</span> المستوى الثالث: for / while</li>
                    </ul>
                    <a href="{{ route('public.pathways') }}#path-10-12" aria-label="تعرّف على مسار المبرمج الصاعد (10–12 سنة)" class="mt-6 inline-flex font-black text-brand-blue hover:underline">تعرّف على المسار ←</a>
                </div>
            </article>

            <article class="kody-card kody-card-hover overflow-hidden rounded-[1.75rem]">
                <div class="bg-gradient-to-l from-violet-600 to-violet-700 bg-violet-600 px-7 py-5 text-white">
                    <span class="rounded-full bg-black/25 px-3 py-1 text-xs font-black">13–15 سنة</span>
                    <h3 class="mt-3 text-2xl font-black">المبدع التقني</h3>
                    <p class="mt-1 text-sm font-bold text-violet-100">مسار البرمجة المتقدم — Python ثم Java</p>
                </div>
                <div class="p-7">
                    <ul class="space-y-3 text-sm font-bold text-slate-700">
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-black text-violet-700">1</span> المستوى الأول: قوائم ودوال</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-black text-violet-700">2</span> المستوى الثاني: خوارزميات صغيرة</li>
                        <li class="flex items-center gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-black text-violet-700">3</span> المستوى الثالث: Java — البنية والأنواع</li>
                    </ul>
                    <a href="{{ route('public.pathways') }}#path-13-15" aria-label="تعرّف على مسار المبدع التقني (13–15 سنة)" class="mt-6 inline-flex font-black text-violet-600 hover:underline">تعرّف على المسار ←</a>
                </div>
            </article>
        </div>
    </section>

    {{-- How it works --}}
    <section id="how-it-works" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="text-center">
            <p class="text-sm font-black text-brand-blue">كيف تبدأ رحلتك؟</p>
            <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">أربع خطوات… ويبدأ طفلك البرمجة</h2>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
            @php
                $steps = [
                    ['n' => '1', 'title' => 'سجّل كولي أمر', 'text' => 'أنشئ حسابك ببريد إلكتروني وكلمة مرور — التسجيل العام ينشئ حساب ولي أمر فقط.', 'grad' => 'from-brand-blue to-brand-green', 'solid' => 'bg-brand-blue'],
                    ['n' => '2', 'title' => 'أنشئ حساب طفلك', 'text' => 'أضف طفلك باسم مستعار وفئته العمرية، ويحصل على اسم مستخدم وكلمة مرور مؤقتة.', 'grad' => 'from-brand-deep to-brand-blue', 'solid' => 'bg-brand-deep'],
                    ['n' => '3', 'title' => 'اختبار تحديد المستوى', 'text' => '9 أسئلة قصيرة تحدد مستوى البداية الصحيح لطفلك: 0–3 للمستوى الأول، 4–6 للثاني، 7–9 للثالث.', 'grad' => 'from-brand-green to-brand-deep', 'solid' => 'bg-brand-green'],
                    ['n' => '4', 'title' => 'تعلّم وتقدّم', 'text' => 'شاهد، اقرأ، جرّب — أكمل الدروس واجتز اختبارات نهاية المستويات واجمع النقاط والأوسمة.', 'grad' => 'from-amber-700 to-brand-green', 'solid' => 'bg-amber-700'],
                ];
            @endphp
            @foreach ($steps as $step)
                <article class="kody-card kody-card-hover rounded-[1.75rem] p-7 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br {{ $step['grad'] }} {{ $step['solid'] }} text-2xl font-black text-white shadow-lg">{{ $step['n'] }}</div>
                    <h3 class="mt-5 text-xl font-black text-slate-900">{{ $step['title'] }}</h3>
                    <p class="mt-3 text-base leading-8 text-slate-600">{{ $step['text'] }}</p>
                </article>
            @endforeach
        </div>
    </section>

    {{-- Gamification --}}
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid items-center gap-8 lg:grid-cols-[0.9fr_1.1fr]">
            <div>
                <p class="text-sm font-black text-brand-blue">التعلّم باللعب</p>
                <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">نقاط ونجوم وأوسمة تحفّز طفلك</h2>
                <p class="mt-4 text-base leading-8 text-slate-600">كل إنجاز يُحتسب: نقاط XP بحسب مكافأة كل درس مكتمل، و30 نقطة إضافية لأول اجتياز لاختبار نهاية المستوى. النجوم تُمنح حسب المحاولة: 3 نجوم للصحيح من أول مرة، ونجمتان من ثاني مرة، ونجمة للصحيح بعد أخطاء.</p>
                <div class="mt-6 grid grid-cols-2 gap-3">
                    <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4 text-center">
                        <p class="text-sm font-bold text-blue-700">رتبة مستكشف</p>
                        <p class="mt-1 text-2xl font-black text-slate-900">0–99 XP</p>
                    </div>
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-center">
                        <p class="text-sm font-bold text-emerald-700">مبرمج واعد</p>
                        <p class="mt-1 text-2xl font-black text-slate-900">100–249 XP</p>
                    </div>
                    <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-center">
                        <p class="text-sm font-bold text-sky-700">محلّل</p>
                        <p class="mt-1 text-2xl font-black text-slate-900">250–499 XP</p>
                    </div>
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-center">
                        <p class="text-sm font-bold text-amber-700">خبير</p>
                        <p class="mt-1 text-2xl font-black text-slate-900">500+ XP</p>
                    </div>
                </div>
            </div>

            <div class="kody-card rounded-[2rem] p-5 sm:p-6">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-bold text-slate-500">لوحة الطفل</p>
                        <h3 class="text-2xl font-black text-slate-900">تابع التعلّم</h3>
                    </div>
                    <span class="rounded-full bg-amber-100 px-3 py-1.5 text-xs font-black text-amber-800 ring-1 ring-amber-300">بيانات تجريبية للمعاينة</span>
                </div>
                <div class="mt-6 space-y-4">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <div class="mb-3 flex items-center justify-between gap-3 text-sm font-black text-slate-700">
                            <span>التقدم في التعلم</span>
                            <span>66%</span>
                        </div>
                        <div class="h-3 overflow-hidden rounded-full bg-slate-200">
                            <div class="h-full w-[66%] rounded-full bg-gradient-to-l from-brand-blue to-brand-green"></div>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4">
                            <p class="text-sm font-bold text-blue-700">المستوى الحالي</p>
                            <h4 class="mt-2 text-2xl font-black text-slate-900">المستوى 3</h4>
                        </div>
                        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
                            <p class="text-sm font-bold text-emerald-700">الأوسمة</p>
                            <h4 class="mt-2 text-2xl font-black text-slate-900">6 أوسمة</h4>
                        </div>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white p-4">
                        <p class="text-sm font-black text-slate-500">الدروس القادمة</p>
                        <ul class="mt-3 list-disc space-y-2 pr-5 text-slate-700">
                            <li>حل تحدي المتاهة</li>
                            <li>تجربة بايثون العملية</li>
                            <li>اختبار نهاية المستوى</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Parent dashboard --}}
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid items-center gap-8 rounded-[2rem] bg-gradient-to-l from-brand-navy to-brand-blue bg-brand-navy px-6 py-10 text-white shadow-glow sm:px-10 lg:grid-cols-2">
            <div>
                <h2 class="text-3xl font-black leading-snug sm:text-4xl">أولياء الأمور يبقون في الصورة دائمًا</h2>
                <p class="mt-4 text-base leading-8 text-blue-50">لوحة ولي الأمر تعرض لك تقدم كل طفل: الدروس المكتملة، ونتائج الاختبارات، والمحاولات، والأوسمة، وآخر نشاط — ويمكنك إنشاء حسابات أطفالك وإدارتها وإعادة تعيين كلمات مرورهم من مكان واحد.</p>
                <a href="{{ route('public.booking') }}" class="kody-btn mt-6 inline-flex rounded-full bg-white px-6 py-3 text-sm font-black text-slate-900 shadow-xl hover:bg-slate-100">أنشئ حساب ولي الأمر</a>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <span class="col-span-2 inline-flex w-fit items-center rounded-full bg-amber-300 px-3 py-1.5 text-xs font-black text-amber-900 ring-1 ring-amber-400">بيانات تجريبية للمعاينة</span>
                <div class="rounded-3xl bg-black/25 p-5 ring-1 ring-white/20 backdrop-blur">
                    <p class="text-sm font-bold text-blue-50">تقدم الطفل</p>
                    <p class="mt-2 text-3xl font-black">66%</p>
                </div>
                <div class="rounded-3xl bg-black/25 p-5 ring-1 ring-white/20 backdrop-blur">
                    <p class="text-sm font-bold text-blue-50">دروس مكتملة</p>
                    <p class="mt-2 text-3xl font-black">6 دروس</p>
                </div>
                <div class="rounded-3xl bg-black/25 p-5 ring-1 ring-white/20 backdrop-blur">
                    <p class="text-sm font-bold text-blue-50">اختبارات ناجحة</p>
                    <p class="mt-2 text-3xl font-black">اختباران</p>
                </div>
                <div class="rounded-3xl bg-black/25 p-5 ring-1 ring-white/20 backdrop-blur">
                    <p class="text-sm font-bold text-blue-50">أوسمة محققة</p>
                    <p class="mt-2 text-3xl font-black">3 أوسمة</p>
                </div>
            </div>
        </div>
    </section>

    {{-- FAQ --}}
    <section id="faq" class="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
        <noscript><style>.faq-answer { display: block !important; max-height: none !important; }</style></noscript>
        <div class="text-center">
            <p class="text-sm font-black text-brand-blue">الأسئلة الشائعة</p>
            <h2 class="mt-3 text-3xl font-black text-slate-900 sm:text-4xl">عندك سؤال؟ عندنا الجواب</h2>
        </div>

        <div class="mt-10 grid gap-4 md:grid-cols-2">
            @php
                $faqs = [
                    ['q' => 'ما العمر المناسب للبدء في كودي؟', 'a' => 'المنصة مصممة للأطفال من 7 إلى 15 سنة، ومقسمة إلى ثلاثة مسارات حسب العمر: 7–9 سنوات بلغة بصرية مبسطة، و10–12 سنة بلغة Python، و13–15 سنة بلغة Python ثم Java.'],
                    ['q' => 'كيف يُحدَّد مستوى طفلي؟', 'a' => 'قبل فتح الدروس، يجيب طفلك على اختبار تحديد مستوى من 9 أسئلة (3 أسئلة لكل مستوى). النتيجة من 0 إلى 3 تبدأ من المستوى الأول، ومن 4 إلى 6 من المستوى الثاني، ومن 7 إلى 9 من المستوى الثالث، وتُحسب المستويات الأدنى «متجاوَزة بتحديد المستوى».'],
                    ['q' => 'هل يحتاج طفلي خبرة سابقة في البرمجة؟', 'a' => 'لا، أبدًا. اختبار تحديد المستوى يضعه في المكان الصحيح، وكل درس يبدأ من الصفر بفيديو تعليمي وشرح مكتوب بأمثلة قبل التحدي العملي.'],
                    ['q' => 'كيف يكمل طفلي الدرس؟', 'a' => 'يكمل الدرس بقراءة الشرح (زر «قرأت الدرس») وتجربة التحدي العملي، ومشاهدة 90% من فيديو الدرس المرفوع داخل المنصة إن وُجد. فيديو يوتيوب التعليمي المرتبط بالدرس للمشاهدة والدعم ولا يُتتبَّع. بعد الإكمال يفتح الدرس التالي تلقائيًا.'],
                    ['q' => 'كيف أتابع تقدم طفلي؟', 'a' => 'من لوحة ولي الأمر تشاهد تقدم كل طفل ونسبة إنجازه ونتائج اختباراته ومحاولاته وأوسمته وآخر نشاط له، وتستطيع إنشاء حسابات أطفالك وإدارتها من مكان واحد.'],
                    ['q' => 'ماذا يحدث بعد إكمال المسار؟', 'a' => 'عند إكمال دروس المسار من مستوى البداية فصاعدًا واجتياز اختبار نهاية المستوى الأخير بنجاح (80% فأعلى)، يُسجَّل المسار مكتملًا ويحصل طفلك على وسام «خريج المسار».'],
                ];
            @endphp
            @foreach ($faqs as $faq)
                <div class="faq-item kody-card overflow-hidden rounded-3xl">
                    <button type="button" id="faq-question-{{ $loop->index }}" class="faq-toggle flex w-full items-center justify-between gap-4 px-6 py-5 text-right" aria-expanded="false" aria-controls="faq-answer-{{ $loop->index }}">
                        <span class="text-base font-black text-slate-900 sm:text-lg">{{ $faq['q'] }}</span>
                        <svg class="faq-chevron h-5 w-5 shrink-0 text-brand-blue" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </button>
                    <div class="faq-answer px-6" id="faq-answer-{{ $loop->index }}" role="region" aria-labelledby="faq-question-{{ $loop->index }}" hidden>
                        <p class="pb-6 text-base leading-8 text-slate-600">{{ $faq['a'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Final CTA --}}
    <section class="mx-auto max-w-7xl px-4 pb-16 sm:px-6 lg:px-8">
        <div class="rounded-[2rem] bg-gradient-to-l from-slate-900 via-brand-blue to-brand-green bg-slate-900 px-5 py-12 text-center text-white shadow-2xl shadow-brand-blue/20 sm:px-8">
            <p class="text-sm font-black text-blue-50">كل مبرمج محترف بدأ بسطر كود واحد!</p>
            <h2 class="mx-auto mt-4 max-w-3xl text-3xl font-black leading-tight sm:text-5xl">ابدأ رحلة طفلك مع كودي اليوم</h2>
            <p class="mx-auto mt-4 max-w-xl text-base leading-8 text-blue-50">سجّل كولي أمر، أنشئ حساب طفلك، ودعه يكتشف مستواه ويبدأ التعلم.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-4">
                <a href="{{ route('public.booking') }}" class="kody-btn rounded-full bg-white px-8 py-4 text-base font-black text-slate-900 shadow-xl hover:bg-slate-100">احجز الآن</a>
                <a href="{{ route('public.pathways') }}" class="kody-btn rounded-full border-2 border-white/60 px-8 py-4 text-base font-black text-white hover:bg-black/25">استكشف المسارات</a>
            </div>
        </div>
    </section>
@endsection
