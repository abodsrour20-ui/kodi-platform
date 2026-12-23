@extends('layouts.app')

@section('title', $assessment->kind === 'placement' ? 'اختبار تحديد المستوى' : 'اختبار نهاية المستوى')

@section('content')
    <div class="mx-auto max-w-3xl">
        @if ($assessment->kind === 'placement')
            <img src="{{ asset('images/placement-robot-640.webp') }}" srcset="{{ asset('images/placement-robot-320.webp') }} 320w, {{ asset('images/placement-robot-640.webp') }} 640w, {{ asset('images/placement-robot.webp') }} 1920w" sizes="192px" width="640" height="427" alt="روبوت كودي يرحب بك في اختبار تحديد المستوى" class="mx-auto mb-4 h-32 w-auto" loading="lazy">
        @endif
        <h1 class="text-3xl font-black text-[#0F2A2E] sm:text-4xl">{{ $assessment->kind === 'placement' ? 'اختبار تحديد المستوى' : 'اختبار نهاية المستوى' }}</h1>
        @if ($assessment->kind === 'placement')
            <p class="mt-2 font-bold text-slate-600">عدد الأسئلة: {{ \App\Support\KodiText::count('questions', $assessment->questions->count()) }} — أجب عن كل سؤال قبل الإرسال، وستحدد النتيجة مستوى البداية الصحيح.</p>
        @endif

        @if (session('assessment_result'))
            <div class="{{ $assessment->kind === 'placement' || session('assessment_result.passed') ? 'status' : 'error' }} mt-6" role="status">
                @if ($assessment->kind === 'placement')
                    @if (session('assessment_result.start_level_unchanged'))
                        <p>
                            نتيجتك في هذه المحاولة: {{ session('assessment_result.score_percent') }}%.
                            مستوى بدايتك يبقى المستوى {{ session('assessment_result.start_level_position') }}
                            — {{ session('assessment_result.start_level_title') }}،
                            ولا يتغير بإعادة اختبار تحديد المستوى.
                        </p>
                    @else
                        <p>
                            النتيجة: {{ session('assessment_result.score_percent') }}%.
                            مستوى البداية: المستوى {{ session('assessment_result.start_level_position') }}
                            — {{ session('assessment_result.start_level_title') }}
                        </p>
                    @endif
                    {{-- زر الانتقال إلى دروس مستوى البداية المحدَّد: أول درس في
                         المستوى نفسه، أو لوحة التعلم إن لم يوجد درس بعد. --}}
                    @php
                        $startLevel = $enrollment->startLevel;
                        $firstStartLesson = $startLevel?->lessons()->orderBy('position')->first();
                    @endphp
                    @if ($firstStartLesson)
                        <a href="{{ route('learn.lessons.show', $firstStartLesson) }}" class="mt-4 inline-block rounded-full bg-teal-700 px-8 py-3 text-base font-black text-white shadow-xl shadow-teal-700/25 transition hover:bg-teal-800">ابدأ دروس المستوى {{ session('assessment_result.start_level_position') }} ←</a>
                    @elseif ($startLevel)
                        <a href="{{ route('learn.dashboard') }}" class="mt-4 inline-block rounded-full bg-teal-700 px-8 py-3 text-base font-black text-white shadow-xl shadow-teal-700/25 transition hover:bg-teal-800">ابدأ دروس المستوى {{ session('assessment_result.start_level_position') }} ←</a>
                    @endif
                @else
                    <p>
                        النتيجة: {{ session('assessment_result.score_percent') }}%
                        — {{ session('assessment_result.passed') ? 'اجتزت الاختبار' : 'حاول مرة أخرى' }}
                        @if (session('assessment_result.replayed'))
                            (نتيجة محفوظة لمحاولة سابقة)
                        @endif
                    </p>
                @endif
            </div>
        @endif

        @if ($errors->any())
            <div class="error mt-6" role="alert">
                <p>لم يُرسل الاختبار بعد: أجب عن كل الأسئلة ثم اضغط «إرسال الإجابات». إجاباتك المختارة محفوظة كما هي.</p>
            </div>
        @endif
        @if ($assessment->kind === 'placement' && $enrollment->start_level_id)
            <p class="alert mt-6">مستوى بدايتك محدد أصلًا؛ إعادة الاختبار للتدرب فقط ولن تغيّر مستوى بدايتك.</p>
        @endif
        @if (($hasPassed ?? false) && ! session('assessment_result'))
            <p class="alert mt-6">اجتزت هذا الاختبار أصلًا؛ إعادته للتدرب فقط ولن تلغي اجتيازك ولا تقدّمك.</p>
        @endif

        <form method="POST" action="{{ route('learn.assessments.attempts.store', $assessment) }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
            @foreach ($assessment->questions as $question)
                <fieldset class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-6">
                    <legend class="px-2 text-lg font-black text-[#0F2A2E]">{{ $loop->iteration }}. {{ $question->prompt }}</legend>
                    <div class="mt-3 grid gap-2">
                        @foreach ($question->options as $option)
                            <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-slate-200 bg-white px-4 py-3 font-bold text-slate-700 transition hover:border-teal-600 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50 has-[:checked]:text-teal-800">
                                @php($optionToken = \App\Support\AssessmentOptionToken::for($assessment->id, $question->id, $option->id))
                                <input type="radio" name="answers[{{ $question->id }}]" value="{{ $optionToken }}" required class="h-5 w-5 shrink-0 accent-teal-700" {{ old('answers.'.$question->id) === $optionToken ? 'checked' : '' }}>
                                {{ $option->label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <button type="submit" class="w-full rounded-full bg-teal-700 px-8 py-4 text-base font-black text-white shadow-xl shadow-teal-700/25 transition hover:bg-teal-800">إرسال الإجابات</button>
        </form>
    </div>
@endsection
