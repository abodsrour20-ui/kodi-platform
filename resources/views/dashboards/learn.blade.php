@extends('layouts.app')

@section('title', 'رحلتي التعليمية')

@section('content')
    @if ($previewChild ?? false)
        {{-- معاينة للعرض فقط: ولي الأمر يشاهد لوحة طفله دون أي إجراء تعديل. --}}
        <div class="alert" role="status">
            <p class="font-black">أنت تعاين لوحة طفلك {{ $previewChild->display_name }} — معاينة للعرض فقط</p>
            <a class="button mt-3" href="{{ route('parent.dashboard') }}">العودة إلى لوحتي</a>
        </div>
    @endif

    @php
        // تسميات عربية لأنواع التحديات (القيم المخزنة إنجليزية: ordering/maze/predict/fix).
        $challengeKinds = ['ordering' => 'ترتيب', 'maze' => 'متاهة', 'predict' => 'توقّع الناتج', 'fix' => 'إصلاح الأخطاء'];
        $progressPercent = $totalLessons ? (int) floor($completedLessons / max(1, $totalLessons) * 100) : 0;
    @endphp

    {{-- التصميم المعتمد v3: رأس اللوحة + 3 بطاقات إحصاء + شريط تقدم --}}
    <section class="flex flex-wrap items-center gap-4 pt-2">
        <div class="min-w-0 flex-1">
            <h1 class="text-3xl font-black text-[#0F2A2E] sm:text-4xl">مرحبًا {{ ($previewChild ?? null) ? $previewChild->display_name : auth()->user()->childProfile->display_name }} <span aria-hidden="true">👋</span></h1>
            <p class="mt-2 text-base font-bold leading-8 text-slate-600">مسارك: {{ $enrollment->pathVersion->pathway->title }}</p>
        </div>
        <img src="{{ ($previewChild ?? auth()->user()->childProfile)->avatarUrl() }}" alt="الصورة الرمزية للطفل" width="96" height="96" class="h-24 w-24 shrink-0 rounded-3xl border-2 border-teal-100 object-cover sm:h-28 sm:w-28" loading="lazy">
        <img src="{{ asset('images/child-celebrate-640.webp') }}" srcset="{{ asset('images/child-celebrate-320.webp') }} 320w, {{ asset('images/child-celebrate-640.webp') }} 640w, {{ asset('images/child-celebrate.webp') }} 1920w" sizes="168px" width="640" height="427" alt="طفل يحتفل بإنجازه في كودي" class="hidden h-24 w-auto shrink-0 sm:block sm:h-28" loading="lazy">
    </section>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <span class="text-sm font-bold text-slate-500">نقاطك</span>
            <b class="mt-1 block text-3xl font-black text-[#0F2A2E]" dir="ltr">{{ $enrollment->xp_total }} XP</b>
            <span class="mt-1 block text-sm font-bold text-slate-500">رتبتك: {{ $enrollment->rank }}</span>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <span class="text-sm font-bold text-slate-500">إنجاز الدروس</span>
            <b class="mt-1 block text-3xl font-black text-[#0F2A2E]">{{ $completedLessons }} من {{ $totalLessons }}</b>
            <span class="mt-1 block text-sm font-bold text-slate-500">في مسارك الحالي</span>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <span class="text-sm font-bold text-slate-500">أوسمتك</span>
            <b class="mt-1 block text-3xl font-black text-[#0F2A2E]">{{ $badges->count() }}</b>
            <span class="mt-1 block text-sm font-bold text-slate-500">من أصل {{ \App\Support\KodiText::countOblique('badges', ($allBadges ?? collect())->count()) }}</span>
        </div>
    </div>

    <section class="mt-4 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
        <div class="flex items-center justify-between text-sm font-black text-slate-700">
            <span>التقدم في التعلم</span>
            <span>{{ $progressPercent }}%</span>
        </div>
        <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-200">
            <div class="h-full rounded-full bg-gradient-to-l from-teal-600 to-emerald-500" style="width: {{ $progressPercent }}%"></div>
        </div>
        <progress value="{{ $completedLessons }}" max="{{ max(1, $totalLessons) }}" aria-label="تقدم الدروس" class="sr-only"></progress>
    </section>

    <section id="pathways" class="mt-8 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-2xl font-black text-[#0F2A2E]">رحلة التعلم</h2>
        @if (! $enrollment->start_level_id && ! $placementAssessment)
            <div class="alert mt-4" role="status">
                <h3>اختبار تحديد المستوى غير متاح بعد</h3>
                <p>مسارك قيد التجهيز من إدارة المنصة؛ عد قريبًا وسيظهر اختبار تحديد المستوى هنا فور إتاحته.</p>
            </div>
        @endif
        @if (! ($previewChild ?? false) && ! $enrollment->start_level_id && $placementAssessment)
            <div class="alert mt-4">
                <h3>لنبدأ بتحديد مستواك</h3>
                <p>أكمل اختبار تحديد المستوى لفتح الدروس المناسبة لك.</p>
                <a class="button mt-3" href="{{ route('learn.assessments.show', $placementAssessment) }}">
                    ابدأ اختبار تحديد المستوى
                </a>
            </div>
        @endif
        @foreach ($enrollment->pathVersion->levels as $level)
            @if (! $enrollment->start_level_id)
                @continue
            @endif
            @if ($enrollment->startLevel && $level->position < $enrollment->startLevel->position)
                {{-- مستوى متجاوز بتحديد المستوى: يظهر بحالته كما في SRS. --}}
                <section class="mt-6 rounded-3xl border border-[#D9F2EB] bg-slate-50 p-5 sm:p-6">
                    <h3 class="text-xl font-black text-[#0F2A2E]">المستوى {{ $level->position }}: {{ $level->title }}</h3>
                    <p class="mt-2 font-bold text-slate-600">متجاوز بتحديد المستوى — بدأت من مستوى أعلى، فلا تحتاج إلى دروسه.</p>
                    <ul class="mt-3 space-y-1 font-semibold text-slate-500">
                        @foreach ($level->lessons as $lesson)
                            <li>{{ $lesson->title }} — متجاوز</li>
                        @endforeach
                    </ul>
                </section>
                @continue
            @endif
            <section class="mt-6 rounded-3xl border border-[#D9F2EB] bg-[#EAFBF6]/60 p-5 sm:p-6">
                <h3 class="text-xl font-black text-[#0F2A2E]">المستوى {{ $level->position }}: {{ $level->title }}</h3>
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($level->lessons as $lesson)
                        @php
                            $progress = $lesson->progress->first();
                        @endphp
                        <article class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
                            <h4 class="text-lg font-black text-[#0F2A2E]">{{ $lesson->title }}</h4>
                            @if ($lesson->challenge)
                                <p class="mt-2 text-sm font-bold text-slate-600">تحدي: {{ $challengeKinds[$lesson->challenge->kind] ?? $lesson->challenge->kind }}</p>
                            @endif
                            @php
                                $isNextLesson = ($nextLesson ?? null) && $nextLesson->id === $lesson->id;
                            @endphp
                            @if ($progress?->completed_at)
                                <p class="status mt-3">أكملت هذا الدرس ✓</p>
                            @elseif ($isNextLesson)
                                <p class="muted mt-3">جاهز للبدء</p>
                            @else
                                {{-- مقفل حسب LessonPolicy: لا زر فعّال، بل قفل ورسالة. --}}
                                <p class="mt-3 font-bold text-slate-500"><span aria-hidden="true">🔒</span> مقفل — {{ ($nextLesson ?? null) ? 'أكمل «'.$nextLesson->title.'» أولًا' : 'اجتز اختبار نهاية المستوى أولًا' }}</p>
                            @endif
                            @unless ($previewChild ?? false)
                                @if ($progress?->completed_at)
                                    <a class="button mt-4" href="{{ route('learn.lessons.show', $lesson) }}">راجع الدرس</a>
                                @elseif ($isNextLesson)
                                    <a class="button mt-4" href="{{ route('learn.lessons.show', $lesson) }}">ابدأ الدرس</a>
                                @else
                                    <button type="button" disabled class="button mt-4 cursor-not-allowed opacity-50"><span aria-hidden="true">🔒</span> مقفل</button>
                                @endif
                            @endunless
                        </article>
                    @endforeach
                </div>
                {{-- اختبار نهاية المستوى: يظهر زرّه فقط عند اكتمال كل دروس
                     المستوى؛ بدونه لا طريق للطفل إلى الاختبار أصلًا. --}}
                @php
                    $levelTest = ($levelEndTests ?? [])[$level->id] ?? null;
                    $levelComplete = $level->lessons->isNotEmpty() && $level->lessons->every(fn ($l) => $l->progress->first()?->completed_at);
                @endphp
                @if (! $levelTest && $levelComplete)
                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4" role="status">
                        <p class="font-bold text-amber-800">أكملت دروس هذا المستوى، واختبار نهايته غير متاح بعد من إدارة المنصة؛ سيظهر هنا فور إتاحته.</p>
                    </div>
                @endif
                @if ($levelTest && $levelComplete)
                    <div class="mt-5 rounded-2xl border border-[#D9F2EB] bg-white p-4">
                        @if ($levelTest['passed'])
                            <p class="status">✓ اجتزت اختبار نهاية هذا المستوى</p>
                        @else
                            <p class="font-bold text-slate-700">أكملت كل دروس هذا المستوى — حان وقت اختبار نهايته (5 أسئلة، النجاح من 80%).</p>
                            @unless ($previewChild ?? false)
                                <a class="button mt-3" href="{{ route('learn.assessments.show', $levelTest['assessment']) }}">ابدأ اختبار نهاية المستوى {{ $level->position }}</a>
                            @else
                                <p class="muted mt-3">اختبار نهاية المستوى — يظهر للطفل هنا.</p>
                            @endunless
                        @endif
                    </div>
                @endif
            </section>
        @endforeach
    </section>

    @if (($otherPathways ?? collect())->isNotEmpty())
        <section class="mt-8 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
            <h2 class="text-2xl font-black text-[#0F2A2E]">مسارات أخرى</h2>
            <p class="mt-2 font-semibold text-slate-500">أنت مسجّل في مسار «{{ $enrollment->pathVersion->pathway->title }}». هذه المسارات الأخرى للاطلاع فقط.</p>
            <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($otherPathways as $other)
                    @php
                        $otherVersion = $other->publishedVersion;
                        $otherLevels = $otherVersion?->levels ?? collect();
                        $otherLessons = $otherLevels->flatMap(fn ($lv) => $lv->lessons);
                    @endphp
                    <article class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
                        <h3 class="text-lg font-black text-[#0F2A2E]">{{ $other->title }}</h3>
                        <p class="mt-2 text-sm font-bold text-slate-600">الفئة العمرية: {{ $other->age_group }} سنوات</p>
                        <p class="mt-1 text-sm font-bold text-slate-600">{{ \App\Support\KodiText::count('levels', $otherLevels->count()) }} • {{ \App\Support\KodiText::count('lessons', $otherLessons->count()) }}</p>
                        @if ($otherVersion)
                            <p class="muted mt-3">مسار آخر — للاطلاع فقط</p>
                        @else
                            <p class="muted mt-3">لا يوجد إصدار منشور بعد</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mt-8 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-2xl font-black text-[#0F2A2E]">العب وتعلّم</h2>
        <p class="mt-2 font-semibold text-slate-500">ثلاث ألعاب قصيرة من مسارك لتثبيت ما تعلمته — العبها واحصل على النجوم. الألعاب تعمل في متصفحك فقط ولا تغيّر أي بيانات.</p>
        @php
            // ألعاب مسار الطفل فقط (نفس معرّفات game-<id> وسكربت صفحة
            // المسارات)؛ تظهر هنا أيضًا في معاينة ولي الأمر لأنها
            // للعرض فقط ولا تعدّل أي حالة في الخادم.
            // ألعاب المسار المسجَّل فيه فعليًا، لا فئة العمر الحالية
            // (تغيير الفئة لا ينقل التسجيل).
            $gamesAgeGroup = $enrollment->pathVersion->pathway->age_group;
            $gamesSuffix = ['7-9' => '79', '10-12' => '1012', '13-15' => '1315'][$gamesAgeGroup] ?? '1012';
            $learnGames = [
                ['id' => 'seq79', 'title' => 'رتّب خطوات غسل اليدين', 'desc' => 'لعبة المستوى الأول — التسلسل: اضغط الخطوات بالترتيب الصحيح.'],
                ['id' => 'pattern79', 'title' => 'أكمل النمط', 'desc' => 'لعبة المستوى الثاني — التكرار: اكتشف النمط وأكمله.'],
                ['id' => 'cond79', 'title' => 'إذا... فـ...', 'desc' => 'لعبة المستوى الثالث — الشروط: اختر الفعل الصحيح حسب الشرط.'],
                ['id' => 'print1012', 'title' => 'خمّن ناتج الكود', 'desc' => 'لعبة المستوى الأول — print والمتغيرات: خمّن ناتج الكود.'],
                ['id' => 'if1012', 'title' => 'أي فرع سيُنفَّذ؟', 'desc' => 'لعبة المستوى الثاني — الشروط if / else: أي فرع سيُنفَّذ؟'],
                ['id' => 'loops1012', 'title' => 'كم مرة تتكرر الحلقة؟', 'desc' => 'لعبة المستوى الثالث — التكرار for / while: احسب عدد مرات التكرار.'],
                ['id' => 'lists1315', 'title' => 'أكمل الكود ورتّب العناصر', 'desc' => 'لعبة المستوى الأول — قوائم ودوال: أكمل الكود ورتّب العناصر.'],
                ['id' => 'algo1315', 'title' => 'رتّب خطوات حل المشكلة', 'desc' => 'لعبة المستوى الثاني — الخوارزميات: رتّب خطوات حل المشكلة.'],
                ['id' => 'java1315', 'title' => 'جد الخطأ في الكود', 'desc' => 'لعبة المستوى الثالث — بنية Java: جد الخطأ في الكود وصحّحه.'],
            ];
        @endphp
        <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach (collect($learnGames)->filter(fn ($g) => str_ends_with($g['id'], $gamesSuffix)) as $game)
                <div class="min-w-0 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-amber-400 px-3 py-1 text-xs font-extrabold text-[#0F2A2E]">العب وتعلّم</span>
                        <h3 class="text-base font-black text-[#0F2A2E]">{{ $game['title'] }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold leading-7 text-slate-500">{{ $game['desc'] }}</p>
                    <div id="game-{{ $game['id'] }}" class="mt-4"><noscript><p class="font-bold text-slate-500">هذه اللعبة تحتاج تفعيل JavaScript في المتصفح لتعمل.</p></noscript></div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-2xl font-black text-[#0F2A2E]">أوسمتي — كيف أحصل عليها؟</h2>
        <p class="mt-2 font-semibold text-slate-500">@if ($badges->count() === 0)لم تحصل على أي وسام بعد — توجد {{ \App\Support\KodiText::countOblique('badges', ($allBadges ?? collect())->count()) }} يمكنك الحصول عليها.@else حصلت على {{ \App\Support\KodiText::countOblique('badges', $badges->count()) }} من {{ \App\Support\KodiText::countOblique('badges', ($allBadges ?? collect())->count()) }}.@endif اختبار تحديد المستوى لا يمنح وسامًا ولا نقاطًا — مهمته تحديد مستوى البداية فقط.</p>
        <div class="mt-5 grid gap-4 md:grid-cols-2">
            @foreach (($allBadges ?? collect()) as $badge)
                @php($earned = $badges->firstWhere('badge_id', $badge->id))
                <article class="rounded-2xl border p-4 {{ $earned ? 'border-amber-200 bg-amber-50' : 'border-slate-200 bg-slate-50' }}">
                    <h3 class="font-black text-[#0F2A2E]"><span aria-hidden="true">{{ $earned ? '🏅' : '🔒' }}</span> {{ $badge->name }}</h3>
                    <p class="mt-1 text-sm font-bold text-slate-600">{{ $badge->conditionText() }}</p>
                    @if ($earned)
                        <p class="status mt-2">حصلت عليه ✓</p>
                    @else
                        <p class="muted mt-2">لم تحصل عليه بعد</p>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/kodi-games.js') }}" defer></script>
@endpush
