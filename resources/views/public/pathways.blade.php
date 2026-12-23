@extends('layouts.public')

@section('title', 'المسارات التعليمية')

@push('styles')
    <style>
        /* التصميم المعتمد v3: ألسنة المسارات والمستويات (حالات التفعيل تُبدَّل بـ JS). */
        .pw-panel { display: none; }
        .pw-panel.on { display: block; }
        .pw-side-btn.on { border-color: #0F766E; background: #ecfdf5; box-shadow: 0 4px 24px rgba(13, 148, 136, 0.18); }
        .lv-body { display: none; }
        .lv-body.on { display: block; }
        .level-tab.on { background: #0F766E; border-color: #0F766E; }
        .level-tab.on b, .level-tab.on span { color: #fff; }
    </style>
@endpush

@section('content')
    <noscript>
        <style>.pw-panel, .lv-body { display: block !important; }</style>
        <p class="mx-auto mt-6 max-w-3xl rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-center font-bold text-amber-800">المتصفح لا يشغّل JavaScript؛ نعرض كل المسارات والمستويات هنا بالتسلسل، والألعاب التفاعلية تحتاج تفعيل JavaScript.</p>
    </noscript>
    <section class="mx-auto max-w-7xl px-4 pb-8 pt-10 sm:px-6 sm:pt-14 lg:px-8">
        <div class="mx-auto max-w-3xl text-center">
            <p class="text-sm font-black text-brand-blue">المسارات التعليمية</p>
            <h1 class="mt-3 text-4xl font-black leading-snug text-slate-900 sm:text-5xl">مسار لكل عمر… ومستوى لكل طفل</h1>
            <p class="mt-5 text-lg leading-9 text-slate-600">
                {{ \App\Support\KodiText::publishedPathways($stats['pathways']) }} حسب الفئة العمرية، بمجموع {{ \App\Support\KodiText::countOblique('levels', $stats['levels']) }} و{{ \App\Support\KodiText::countOblique('lessons', $stats['lessons']) }}.
                قبل البدء يجيب طفلك على اختبار تحديد مستوى من 9 أسئلة، وفي نهاية كل مستوى اختبار من 5 أسئلة — النجاح من 80%.
            </p>
        </div>

        <div class="mx-auto mt-10 grid max-w-3xl gap-4 text-center sm:grid-cols-2 lg:grid-cols-4">
            <div class="kody-card rounded-3xl p-5">
                <p class="text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['pathways'] }}">{{ $stats['pathways'] }}</p>
                <p class="mt-1 text-sm font-bold text-slate-600">عدد المسارات التعليمية</p>
            </div>
            <div class="kody-card rounded-3xl p-5">
                <p class="text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['levels'] }}">{{ $stats['levels'] }}</p>
                <p class="mt-1 text-sm font-bold text-slate-600">عدد المستويات</p>
            </div>
            <div class="kody-card rounded-3xl p-5">
                <p class="text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['lessons'] }}">{{ $stats['lessons'] }}</p>
                <p class="mt-1 text-sm font-bold text-slate-600">عدد الدروس</p>
            </div>
            <div class="kody-card rounded-3xl p-5">
                <p class="text-3xl font-black text-brand-blue" data-count-up data-target="{{ $stats['challenge_kinds'] }}">{{ $stats['challenge_kinds'] }}</p>
                <p class="mt-1 text-sm font-bold text-slate-600">عدد أنواع التحديات</p>
            </div>
        </div>
    </section>

    @php
        // بيانات العرض الثابتة للمنهج — حرفيًا من CurriculumSeeder (نفس مصدر
        // معاينة v3): وصف كل درس ونوع تحديه ومثال التحدي لكل مستوى.
        // عناوين الدروس وفيديوهاتها تأتي من قاعدة البيانات وconfig/kodi_videos.php
        // عبر $seededLessons — لا عناوين مكتوبة يدويًا هنا.
        $challengeKinds = ['ordering' => 'ترتيب', 'maze' => 'متاهة', 'predict' => 'توقّع الناتج', 'fix' => 'إصلاح الأخطاء'];
        $pathways = [
            [
                'slug' => 'masar-7-9',
                'id' => 'path-7-9',
                'age' => '7–9 سنوات',
                'age_group' => '7-9',
                'name' => 'المستكشف الصغير',
                'subtitle' => 'مغامرات البرمجة للصغار',
                'language' => 'لغة بصرية مبسطة',
                'gradient' => 'from-emerald-700 to-emerald-800',
                'solid' => 'bg-emerald-700',
                'chip' => 'bg-emerald-100 text-emerald-800',
                'link' => 'text-emerald-700',
                'emoji' => '🤖',
                'intro' => 'أول خطوة في عالم البرمجة دون كتابة نصوص معقدة: يتعلم طفلك التفكير المنطقي عبر التسلسل والتكرار والشرط — باللعب والتجربة.',
                'games' => [
                    ['id' => 'seq79', 'title' => 'رتّب خطوات غسل اليدين', 'desc' => 'لعبة المستوى الأول — التسلسل: اضغط الخطوات بالترتيب الصحيح.'],
                    ['id' => 'pattern79', 'title' => 'أكمل النمط', 'desc' => 'لعبة المستوى الثاني — التكرار: اكتشف النمط وأكمله.'],
                    ['id' => 'cond79', 'title' => 'إذا... فـ...', 'desc' => 'لعبة المستوى الثالث — الشروط: اختر الفعل الصحيح حسب الشرط.'],
                ],
                'levels' => [
                    [
                        'n' => 1, 'title' => 'التسلسل',
                        'desc' => 'يرتب طفلك الخطوات بالترتيب الصحيح لتنفيذ مهمة — أساس التفكير البرمجي.',
                        'code' => null,
                        'code_note' => 'مثال على نوع التحدي — يرتب طفلك خطوات مهمة يومية بالترتيب الصحيح، مثل خطوات تجهيز حقيبة المدرسة.',
                        'lessons' => [
                            1 => ['desc' => 'نتعلم ترتيب الخطوات بالترتيب الصحيح حتى ننفذ مهمة من أولها إلى آخرها.', 'kind' => 'ordering'],
                            2 => ['desc' => 'نكتشف أي خطوة تأتي أولًا ولماذا يهم ترتيب البداية.', 'kind' => 'maze'],
                            3 => ['desc' => 'نكمل سلسلة خطوات ناقصة بالخطوة المناسبة في مكانها الصحيح.', 'kind' => 'ordering'],
                        ],
                    ],
                    [
                        'n' => 2, 'title' => 'التكرار والعدّ',
                        'desc' => 'يكتشف كيف نكرر الأوامر بدل كتابتها مرة بعد مرة، مع العدّ والتكرار المنظم.',
                        'code' => null,
                        'code_note' => 'مثال على نوع التحدي — لعبة متاهة يقود فيها طفلك الشخصية إلى الهدف بأوامر الاتجاهات ضمن عدد خطوات محدد.',
                        'lessons' => [
                            1 => ['desc' => 'نتعلم تكرار أمر واحد عدة مرات بدل كتابته مرة بعد مرة.', 'kind' => 'maze'],
                            2 => ['desc' => 'نعدّ كم مرة كررنا الأمر ونربط العدد بالناتج.', 'kind' => 'ordering'],
                            3 => ['desc' => 'نختصر خطوات كثيرة متشابهة في تكرار واحد منظم.', 'kind' => 'maze'],
                        ],
                    ],
                    [
                        'n' => 3, 'title' => 'الشرط وتتبُّع الناتج',
                        'desc' => 'يتعلم اتخاذ القرار بشرط، ويتتبع ناتج البرنامج خطوة بخطوة ليفهم ما حدث.',
                        'code' => null,
                        'code_note' => 'مثال على نوع التحدي — يرتب طفلك خطوات قرار يومي يعتمد على شرط، مثل الاستعداد للخروج حسب حالة الطقس.',
                        'lessons' => [
                            1 => ['desc' => 'نتعلم اتخاذ قرار بشرط: إذا تحقق شيء نفعل كذا، وإلا نفعل شيئًا آخر.', 'kind' => 'ordering'],
                            2 => ['desc' => 'نختار بين مسارين حسب الشرط الذي نفحصه.', 'kind' => 'maze'],
                            3 => ['desc' => 'نلاحظ ما يحدث في كل خطوة لنتأكد أن برنامجنا يعمل كما نريد.', 'kind' => 'ordering'],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'masar-10-12',
                'id' => 'path-10-12',
                'age' => '10–12 سنة',
                'age_group' => '10-12',
                'name' => 'المبرمج الصاعد',
                'subtitle' => 'مسار البرمجة للمبدعين',
                'language' => 'Python',
                'gradient' => 'from-teal-700 to-teal-800',
                // احتياطي أغمق (teal-700 بدل teal-600): تباين الأبيض عليه 5.47
                // بينما teal-600 يعطي 3.74 فقط للنص الصغير في البطل.
                'solid' => 'bg-teal-700',
                'chip' => 'bg-teal-100 text-teal-800',
                'link' => 'text-brand-blue',
                'emoji' => '🐍',
                'intro' => 'يكتب طفلك أول برامجه الحقيقية بلغة Python: يعرض رسائل، يخزن المتغيرات، يتخذ قرارات، ويكرر التعليمات — مع دروس وتحديات عملية.',
                'games' => [
                    ['id' => 'print1012', 'title' => 'خمّن ناتج الكود', 'desc' => 'لعبة المستوى الأول — print والمتغيرات: خمّن ناتج الكود.'],
                    ['id' => 'if1012', 'title' => 'أي فرع سيُنفَّذ؟', 'desc' => 'لعبة المستوى الثاني — الشروط if / else: أي فرع سيُنفَّذ؟'],
                    ['id' => 'loops1012', 'title' => 'كم مرة تتكرر الحلقة؟', 'desc' => 'لعبة المستوى الثالث — التكرار for / while: احسب عدد مرات التكرار.'],
                ],
                'levels' => [
                    [
                        'n' => 1, 'title' => 'print والمتغيرات',
                        'desc' => 'عرض أول رسالة، الأرقام والعمليات، والتعرّف على المتغيرات وتخزين القيم.',
                        'code' => "age = 10\nprint(age + 2)",
                        'code_note' => 'مثال توضيحي على نوع التحدي — يخمن طفلك ناتج كود قصير يستخدم متغيرًا وعملية حسابية.',
                        'lessons' => [
                            1 => ['desc' => 'نتعلم كيف نعرض الكلمات على الشاشة باستخدام الأمر print.', 'kind' => 'predict'],
                            2 => ['desc' => 'نجرب العمليات الحسابية البسيطة ونعرض ناتجها باستخدام print.', 'kind' => 'ordering'],
                            3 => ['desc' => 'نخزن قيمة في متغير ثم نستخدمها في برنامجنا.', 'kind' => 'fix'],
                        ],
                    ],
                    [
                        'n' => 2, 'title' => 'if / else',
                        'desc' => 'اتخاذ القرار، مسار if و else، ومقارنة القيم لاختيار النتيجة الصحيحة.',
                        'code' => "temperature = 18\nif temperature > 25:\n    print('حار')\nelse:\n    print('معتدل')",
                        'code_note' => 'مثال توضيحي على نوع التحدي — يتتبع طفلك شرطًا ويخمن أي فرع سيُنفَّذ.',
                        'lessons' => [
                            1 => ['desc' => 'نتعلم كيف يفحص البرنامج شرطًا قبل تنفيذ التعليمات.', 'kind' => 'maze'],
                            2 => ['desc' => 'نجعل البرنامج يختار بين نتيجتين باستخدام if و else.', 'kind' => 'predict'],
                            3 => ['desc' => 'نقارن بين قيمتين ونستخدم نتيجة المقارنة لاتخاذ قرار.', 'kind' => 'ordering'],
                        ],
                    ],
                    [
                        'n' => 3, 'title' => 'for / while',
                        'desc' => 'التكرار باستخدام for و while، واختيار نوع التكرار المناسب لكل مهمة.',
                        'code' => "for i in range(2):\n    print(i)",
                        'code_note' => 'مثال توضيحي على نوع التحدي — يحسب طفلك كم مرة تتكرر الحلقة وما ناتجها.',
                        'lessons' => [
                            1 => ['desc' => 'نكرر مجموعة من التعليمات عددًا محددًا من المرات.', 'kind' => 'fix'],
                            2 => ['desc' => 'نكرر التعليمات ما دام الشرط الذي اخترناه صحيحًا.', 'kind' => 'maze'],
                            3 => ['desc' => 'نختار بين for و while لحل مهمة برمجية صغيرة.', 'kind' => 'predict'],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'masar-13-15',
                'id' => 'path-13-15',
                'age' => '13–15 سنة',
                'age_group' => '13-15',
                'name' => 'المبدع التقني',
                'subtitle' => 'مسار البرمجة المتقدم',
                'language' => 'Python ثم Java',
                'gradient' => 'from-violet-600 to-violet-800',
                'solid' => 'bg-violet-600',
                'chip' => 'bg-violet-100 text-violet-800',
                'link' => 'text-violet-600',
                'emoji' => '💻',
                'intro' => 'ينتقل طفلك من أساسيات Python إلى التفكير الخوارزمي ثم إلى لغة Java — يبني برامج أكبر ويقارن بين اللغتين ويفهم بنية البرامج الحقيقية.',
                'games' => [
                    ['id' => 'lists1315', 'title' => 'أكمل الكود ورتّب العناصر', 'desc' => 'لعبة المستوى الأول — قوائم ودوال: أكمل الكود ورتّب العناصر.'],
                    ['id' => 'algo1315', 'title' => 'رتّب خطوات حل المشكلة', 'desc' => 'لعبة المستوى الثاني — الخوارزميات: رتّب خطوات حل المشكلة.'],
                    ['id' => 'java1315', 'title' => 'جد الخطأ في الكود', 'desc' => 'لعبة المستوى الثالث — بنية Java: جد الخطأ في الكود وصحّحه.'],
                ],
                'levels' => [
                    [
                        'n' => 1, 'title' => 'قوائم ودوال',
                        'desc' => 'يخزن مجموعات من البيانات في القوائم، وينظم كوده في دوال يعيد استخدامها.',
                        'code' => "numbers = [3, 1, 4]\nprint(numbers[1])",
                        'code_note' => 'مثال توضيحي على نوع التحدي — يصل طفلك إلى عنصر في قائمة برقمه ويخمن الناتج.',
                        'lessons' => [
                            1 => ['desc' => 'نخزن مجموعة من القيم في قائمة واحدة ونصل إلى كل عنصر منها.', 'kind' => 'predict'],
                            2 => ['desc' => 'نستخدم رقم العنصر للوصول إليه، ونضيف عناصر جديدة إلى القائمة.', 'kind' => 'fix'],
                            3 => ['desc' => 'نكتب دالة تنفذ مهمة محددة ثم نستدعيها كلما احتجناها.', 'kind' => 'predict'],
                        ],
                    ],
                    [
                        'n' => 2, 'title' => 'خوارزميات صغيرة',
                        'desc' => 'يحل مشكلات بخطوات منظمة: يصمِّم خوارزمية صغيرة ثم ينفذها ويختبرها.',
                        'code' => "total = 0\nfor value in [2, 3]:\n    total = total + value\nprint(total)",
                        'code_note' => 'مثال توضيحي على نوع التحدي — يتتبع طفلك خوارزمية جمع صغيرة خطوة خطوة.',
                        'lessons' => [
                            1 => ['desc' => 'نقسم المشكلة الكبيرة إلى خطوات صغيرة مرتبة قبل كتابة الكود.', 'kind' => 'fix'],
                            2 => ['desc' => 'نصمم خوارزمية لحل مهمة محددة ونكتب خطواتها بوضوح.', 'kind' => 'predict'],
                            3 => ['desc' => 'نختبر الخوارزمية بأمثلة مختلفة ونتأكد أنها تعطي الناتج الصحيح.', 'kind' => 'ordering'],
                        ],
                    ],
                    [
                        'n' => 3, 'title' => 'Java: البنية والأنواع',
                        'desc' => 'يتعرف على بنية برامج Java وأنواع بياناتها، ويقارنها بما تعلمه في Python.',
                        'code' => 'int x = 4;\nSystem.out.println(x * 2);',
                        'code_note' => 'مثال توضيحي على نوع التحدي — يقرأ طفلك كود Java قصيرًا ويخمن ناتجه.',
                        'lessons' => [
                            1 => ['desc' => 'نكتب أول برنامج بلغة Java ونتعرف على بنية الصنف والدالة main.', 'kind' => 'predict'],
                            2 => ['desc' => 'نتعرف على أنواع البيانات مثل int و String ونختار النوع المناسب.', 'kind' => 'fix'],
                            3 => ['desc' => 'نقارن بين كتابة البرنامج نفسه في Python و Java ونلاحظ أوجه التشابه والاختلاف.', 'kind' => 'predict'],
                        ],
                    ],
                ],
            ],
        ];
    @endphp

    <div class="mx-auto max-w-7xl px-4 pb-16 sm:px-6 lg:px-8">
        <div class="grid items-start gap-6 lg:grid-cols-[250px_1fr]">
            {{-- الشريط الجانبي للمسارات --}}
            <nav class="flex gap-3 overflow-x-auto pb-1 lg:sticky lg:top-28 lg:flex-col lg:overflow-visible lg:pb-0" aria-label="المسارات التعليمية">
                @foreach ($pathways as $pathway)
                    <button type="button" data-pw="{{ $pathway['slug'] }}" id="pw-btn-{{ $pathway['slug'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-controls="pw-{{ $pathway['slug'] }}" class="pw-side-btn flex min-w-[220px] items-center gap-3 rounded-[1.25rem] border border-[#D9F2EB] bg-white p-4 text-right shadow-card lg:min-w-0 {{ $loop->first ? 'on' : '' }}">
                        <span class="text-2xl" aria-hidden="true">{{ $pathway['emoji'] }}</span>
                        <span>
                            <span class="block text-[15px] font-black text-[#0F2A2E]">{{ $pathway['subtitle'] }}</span>
                            <span class="text-[13px] font-bold text-slate-500">{{ $pathway['age'] }}</span>
                        </span>
                    </button>
                @endforeach
            </nav>

            <div>
                @foreach ($pathways as $pathway)
                    @php($seededGroups = $seededLessons[$pathway['age_group']] ?? [])
                    <div class="pw-panel scroll-mt-28 {{ $loop->first ? 'on' : '' }}" id="pw-{{ $pathway['slug'] }}" role="region" aria-labelledby="pw-btn-{{ $pathway['slug'] }}">
                        {{-- رأس المسار --}}
                        <div id="{{ $pathway['id'] }}" class="scroll-mt-28 rounded-[1.75rem] bg-gradient-to-l {{ $pathway['gradient'] }} {{ $pathway['solid'] }} p-7 text-white shadow-card sm:p-8">
                            <div class="grid items-center gap-5 sm:grid-cols-[1fr_160px]">
                                <div>
                                    <span class="rounded-full bg-black/25 px-3 py-1.5 text-xs font-black">{{ $pathway['age'] }} · {{ $pathway['language'] }}</span>
                                    <h2 class="mt-3 text-3xl font-black sm:text-4xl">{{ $pathway['subtitle'] }}</h2>
                                    <p class="mt-3 max-w-2xl text-base leading-8 text-white/90">{{ $pathway['intro'] }}</p>
                                    <a href="{{ route('public.booking', ['age_group' => $pathway['age_group']]) }}" aria-label="احجز في مسار {{ $pathway['subtitle'] }} ({{ $pathway['age'] }})" class="kody-btn mt-5 inline-flex rounded-full bg-white px-6 py-3 text-sm font-black text-slate-900 shadow-xl hover:bg-slate-100">احجز في هذا المسار</a>
                                </div>
                                <img src="{{ asset('images/robot-pathways-640.webp') }}" srcset="{{ asset('images/robot-pathways-320.webp') }} 320w, {{ asset('images/robot-pathways-640.webp') }} 640w, {{ asset('images/robot-pathways.webp') }} 1920w" sizes="160px" width="640" height="427" alt="روبوت كودي" class="float-slow hidden h-40 w-40 rounded-[1.25rem] object-cover sm:block" loading="lazy">
                            </div>
                        </div>

                        {{-- ألسنة المستويات --}}
                        <div class="mt-5 flex flex-wrap gap-3" role="tablist" aria-label="مستويات {{ $pathway['subtitle'] }}">
                            @foreach ($pathway['levels'] as $level)
                                <button type="button" data-lv="{{ $pathway['slug'] }}-{{ $level['n'] }}" id="lv-tab-{{ $pathway['slug'] }}-{{ $level['n'] }}" aria-controls="lv-{{ $pathway['slug'] }}-{{ $level['n'] }}" class="level-tab min-w-[140px] flex-1 rounded-[1.25rem] border border-[#D9F2EB] bg-white px-4 py-4 text-center shadow-card {{ $loop->first ? 'on' : '' }}" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">
                                    <b class="block text-[17px] font-black text-[#0F2A2E]">المستوى {{ $level['n'] }}</b>
                                    <span class="text-[13px] font-bold text-slate-500">{{ collect($seededGroups)->firstWhere('level_position', $level['n'])['level_title'] ?? $level['title'] }}</span>
                                </button>
                            @endforeach
                        </div>

                        @foreach ($pathway['levels'] as $level)
                            @php($group = collect($seededGroups)->firstWhere('level_position', $level['n']))
                            <div class="lv-body {{ $loop->first ? 'on' : '' }}" id="lv-{{ $pathway['slug'] }}-{{ $level['n'] }}" role="tabpanel" aria-labelledby="lv-tab-{{ $pathway['slug'] }}-{{ $level['n'] }}">
                                <div class="mt-5 grid items-start gap-5 lg:grid-cols-[1fr_300px]">
                                    {{-- دروس المستوى --}}
                                    <div class="kody-card rounded-[1.5rem] p-6 sm:p-7">
                                        <h3 class="text-xl font-black text-[#0F2A2E]">دروس المستوى {{ $level['n'] }} · {{ \App\Support\KodiText::count('lessons', $group ? count($group['items']) : 0) }}</h3>
                                        <p class="mt-1 text-sm font-semibold text-slate-500">فيديو كل درس: رابط يوتيوب تعليمي يفتح في تبويب جديد (لا يُضمَّن داخل الصفحة).</p>
                                        @if ($group)
                                            @foreach ($group['items'] as $lesson)
                                                @php($meta = $level['lessons'][$lesson['position']] ?? null)
                                                @php($lessonDesc = $lesson['desc'] !== '' ? $lesson['desc'] : ($meta['desc'] ?? null))
                                                @php($lessonKind = $lesson['challenge_kind'] ?? null)
                                                <div class="flex gap-3.5 border-b border-slate-200 py-5 last:border-b-0">
                                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-lg font-black text-brand-blue">{{ $lesson['position'] }}</span>
                                                    <div>
                                                        <h4 class="text-[17px] font-black text-[#0F2A2E]">{{ $lesson['position'] }}. {{ $lesson['title'] }}</h4>
                                                        @if ($lessonDesc)
                                                            <p class="mt-1 text-sm leading-7 text-slate-600">{{ $lessonDesc }}</p>
                                                        @endif
                                                        @if ($lessonKind)
                                                            <span class="mt-2 inline-block rounded-full border border-teal-200 bg-teal-50 px-2.5 py-0.5 text-xs font-black text-teal-700">تحدي: {{ $challengeKinds[$lessonKind] ?? $lessonKind }}</span>
                                                            <br>
                                                        @endif
                                                        @if (! empty($lesson['video']))
                                                            <a href="https://www.youtube.com/watch?v={{ $lesson['video']['id'] }}" target="_blank" rel="noopener" aria-label="شاهد فيديو درس «{{ $lesson['title'] }}» على يوتيوب" class="btn-yt mt-2.5 inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-[13px] font-black">
                                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M23 7.2s-.2-1.6-.9-2.3c-.9-.9-1.9-.9-2.3-1C16.6 3.6 12 3.6 12 3.6s-4.6 0-7.8.3c-.4.1-1.4.1-2.3 1-.7.7-.9 2.3-.9 2.3S.8 9.1.8 11v1.8c0 1.9.2 3.8.2 3.8s.2 1.6.9 2.3c.9.9 2 .9 2.5 1 1.8.2 7.6.3 7.6.3s4.6 0 7.8-.4c.4-.1 1.4-.1 2.3-1 .7-.7.9-2.3.9-2.3s.2-1.9.2-3.8V11c0-1.9-.2-3.8-.2-3.8zM9.7 15.1V8.4l6.1 3.4-6.1 3.3z"/></svg>
                                                                شاهد فيديو الدرس على يوتيوب
                                                            </a>
                                                            <span class="mt-2.5 inline-block rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-black text-slate-600">{{ $lesson['video']['language'] === 'ar' ? 'عربي' : 'English' }}</span>
                                                            @if (! empty($lesson['video']['general']))
                                                                <span class="mt-2.5 inline-block rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-black text-amber-800">فيديو عام للمستوى</span>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>

                                    {{-- عن المستوى --}}
                                    <div class="kody-card rounded-[1.5rem] p-6">
                                        <h3 class="text-lg font-black text-[#0F2A2E]">عن المستوى</h3>
                                        <p class="mt-2 text-sm leading-7 text-slate-600">{{ ($group && ($group['level_title'] ?? null) !== $level['title']) ? 'دروس هذا المستوى من الإصدار المنشور حاليًا: '.collect($group['items'])->pluck('title')->implode('، ').'.' : $level['desc'] }}</p>
                                        <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                                            <div>
                                                <b class="block text-[22px] font-black text-brand-blue" data-count-up data-target="{{ $group ? count($group['items']) : 0 }}">{{ $group ? count($group['items']) : 0 }}</b>
                                                <span class="text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('lessons', $group ? count($group['items']) : 0) }}</span>
                                            </div>
                                            <div>
                                                <b class="block text-[22px] font-black text-brand-blue" data-count-up data-target="{{ $group['challenges_count'] ?? 0 }}">{{ $group['challenges_count'] ?? 0 }}</b>
                                                <span class="text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('challenges', $group['challenges_count'] ?? 0) }}</span>
                                            </div>
                                            <div>
                                                <b class="block text-[22px] font-black text-brand-blue" data-count-up data-target="{{ $group['questions_count'] ?? 0 }}">{{ $group['questions_count'] ?? 0 }}</b>
                                                <span class="text-xs font-bold text-slate-500">{{ \App\Support\KodiText::label('questions_test', $group['questions_count'] ?? 0) }}</span>
                                            </div>
                                        </div>
                                        <p class="mt-4 text-sm leading-7 text-slate-600">اختبار نهاية المستوى: 5 أسئلة، والنجاح من 80% — النجاح يفتح المستوى التالي، والرسوب يعيد الاختبار.</p>
                                        <div class="mt-4 rounded-2xl bg-[#0F2A2E] p-4">
                                            @if ($level['code'])
                                                <code class="block text-[15px] text-emerald-200" dir="ltr" style="font-family: Consolas, monospace; white-space: pre-wrap; word-break: break-word;">{{ $level['code'] }}</code>
                                            @endif
                                            <p class="mt-2.5 text-[13px] leading-7 text-teal-100">{{ $level['code_note'] }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        {{-- ألعاب «العب وتعلّم» — لعبة لكل مستوى من مستويات المسار --}}
                        <div class="mt-6">
                            <h3 class="text-xl font-black text-[#0F2A2E]">العب وتعلّم — {{ $pathway['name'] }}</h3>
                            <p class="mt-1 font-semibold text-slate-500">لعبة لكل مستوى من مستويات المسار — العبها لتثبيت ما تعلمته واحصل على النجوم.</p>
                            <div class="mt-4 grid gap-4 md:grid-cols-3">
                                @foreach ($pathway['games'] as $game)
                                    <div class="min-w-0 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-card">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold text-[#0F2A2E]">العب وتعلّم</span>
                                            <h4 class="text-base font-black text-[#0F2A2E]">{{ $game['title'] }}</h4>
                                        </div>
                                        <p class="mt-2 text-sm font-semibold leading-7 text-slate-500">{{ $game['desc'] }}</p>
                                        <div id="game-{{ $game['id'] }}" class="mt-4"><noscript><p class="font-bold text-slate-500">هذه اللعبة تحتاج تفعيل JavaScript في المتصفح لتعمل.</p></noscript></div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/kodi-games.js') }}" defer></script>
    <script>
        // ألسنة المسارات والمستويات — نفس منطق معاينة v3 المعتمدة،
        // مع تفعيل المسار من رابط #path-7-9 / #path-10-12 / #path-13-15.
        (function () {
            function activatePathway(slug) {
                if (!document.querySelector('[data-pw="' + slug + '"]')) return;
                document.querySelectorAll('[data-pw]').forEach(function (b) { var on = b.getAttribute('data-pw') === slug; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
                document.querySelectorAll('.pw-panel').forEach(function (p) { p.classList.toggle('on', p.id === 'pw-' + slug); });
            }
            function activateLevel(key) {
                var slug = key.substring(0, key.lastIndexOf('-'));
                var panel = document.getElementById('pw-' + slug);
                if (!panel) return;
                panel.querySelectorAll('[data-lv]').forEach(function (b) { var on = b.getAttribute('data-lv') === key; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1; });
                panel.querySelectorAll('.lv-body').forEach(function (b) { b.classList.toggle('on', b.id === 'lv-' + key); });
            }
            document.addEventListener('keydown', function (e) {
                var tab = e.target.closest ? e.target.closest('[data-lv]') : null;
                if (!tab || ['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(e.key) === -1) return;
                var tabs = Array.prototype.slice.call(tab.closest('[role="tablist"]').querySelectorAll('[data-lv]'));
                var i = tabs.indexOf(tab);
                // RTL: السهم الأيسر يتقدم للألسنة التالية بصريًا.
                var next = e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1
                    : (i + (e.key === 'ArrowLeft' ? 1 : -1) + tabs.length) % tabs.length;
                e.preventDefault();
                activateLevel(tabs[next].getAttribute('data-lv'));
                tabs[next].focus();
            });
            document.addEventListener('click', function (e) {
                var pw = e.target.closest('[data-pw]');
                if (pw) { activatePathway(pw.getAttribute('data-pw')); return; }
                var lv = e.target.closest('[data-lv]');
                if (lv) { activateLevel(lv.getAttribute('data-lv')); }
            });
            function fromHash() {
                var m = (location.hash || '').match(/^#path-(7-9|10-12|13-15)$/);
                if (!m) return;
                activatePathway('masar-' + m[1]);
                var target = document.getElementById('path-' + m[1]);
                if (target) {
                    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    target.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
                }
            }
            window.addEventListener('hashchange', fromHash);
            fromHash();
        })();
    </script>
@endpush
