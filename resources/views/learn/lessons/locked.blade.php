@extends('layouts.app')

@section('title', 'الدرس مقفل')

@section('content')
    <div class="mx-auto max-w-2xl text-center">
        <img src="{{ asset('images/locked-treasure-640.webp') }}" srcset="{{ asset('images/locked-treasure-320.webp') }} 320w, {{ asset('images/locked-treasure-640.webp') }} 640w, {{ asset('images/locked-treasure.webp') }} 1920w" sizes="216px" width="640" height="427" alt="كنز مقفل ينتظر إكمال الدرس السابق" class="mx-auto h-36 w-auto" loading="lazy">
        <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">هذا الدرس مقفل</h1>
        <p class="mt-3 text-base font-bold leading-8 text-slate-600">«{{ $lesson->title }}» — {{ $lesson->level->title }}</p>

        @if ($reason === 'placement')
            <p class="mt-4 text-base font-bold leading-8 text-slate-600">قبل فتح الدروس، أكمل اختبار تحديد المستوى لمعرفة مستوى البداية المناسب لك.</p>
            @if ($placementAssessment)
                <a class="button mt-6 inline-block" href="{{ route('learn.assessments.show', $placementAssessment) }}">ابدأ اختبار تحديد المستوى</a>
            @endif
        @elseif ($reason === 'skipped')
            <p class="mt-4 text-base font-bold leading-8 text-slate-600">هذا الدرس من مستوى قبل مستوى بدايتك — تخطيته باختبار تحديد المستوى، فلا تحتاج إليه.</p>
            @if ($pendingTest)
                <a class="button mt-6 inline-block" href="{{ route('learn.assessments.show', $pendingTest) }}">ابدأ اختبار نهاية المستوى {{ $pendingTest->level->position }}</a>
            @elseif ($nextLesson)
                <a class="button mt-6 inline-block" href="{{ route('learn.lessons.show', $nextLesson) }}">تابع درسك التالي: {{ $nextLesson->title }}</a>
            @endif
        @elseif ($reason === 'other_pathway')
            <p class="mt-4 text-base font-bold leading-8 text-slate-600">هذا الدرس من مسار آخر — أنت مسجَّل في مسار مختلف، فتابع دروس مسارك الحالي.</p>
            @if ($pendingTest)
                <a class="button mt-6 inline-block" href="{{ route('learn.assessments.show', $pendingTest) }}">ابدأ اختبار نهاية المستوى {{ $pendingTest->level->position }}</a>
            @elseif ($nextLesson)
                <a class="button mt-6 inline-block" href="{{ route('learn.lessons.show', $nextLesson) }}">تابع درسك التالي: {{ $nextLesson->title }}</a>
            @endif
        @elseif ($reason === 'level_test')
            <p class="mt-4 text-base font-bold leading-8 text-slate-600">لفتح هذا الدرس، اجتز أولًا اختبار نهاية المستوى السابق.</p>
            @if ($pendingTest)
                <a class="button mt-6 inline-block" href="{{ route('learn.assessments.show', $pendingTest) }}">ابدأ اختبار نهاية المستوى {{ $pendingTest->level->position }}</a>
            @endif
        @else
            <p class="mt-4 text-base font-bold leading-8 text-slate-600">أكمل دروسك السابقة أولًا لفتح هذا الدرس.</p>
            @if ($nextLesson)
                <a class="button mt-6 inline-block" href="{{ route('learn.lessons.show', $nextLesson) }}">تابع درسك التالي: {{ $nextLesson->title }}</a>
            @endif
        @endif

        <div class="mt-4">
            <a class="button inline-block" href="{{ route('learn.dashboard') }}">العودة إلى لوحتي</a>
        </div>
    </div>
@endsection
