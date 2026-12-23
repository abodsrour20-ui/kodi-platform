@extends('layouts.admin')

@section('title', 'تفاصيل الاختبار')

@section('content')
    <p><a href="{{ route('admin.quizzes.index') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ الاختبارات</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">{{ $quiz->kind === 'placement' ? 'اختبار تحديد المستوى' : 'اختبار نهاية المستوى' }}</h1>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <dl>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">المسار</dt>
                <dd class="font-semibold text-slate-700">{{ $quiz->pathVersion->pathway->title }} — الإصدار {{ $quiz->pathVersion->version_no }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">حالة الإصدار</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($quiz->pathVersion->status === 'published')
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                    @elseif ($quiz->pathVersion->status === 'archived')
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                    @endif
                </dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">نسبة النجاح</dt>
                <dd class="font-semibold text-slate-700">@if ($quiz->pass_percent !== null)<span dir="ltr">{{ $quiz->pass_percent }}%</span>@else لا توجد نسبة نجاح — يحدد مستوى البداية @endif</dd>
            </div>
        </dl>
    </div>

    <div class="mt-6 space-y-4">
        @foreach ($quiz->questions as $question)
            <section class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
                <h2 class="text-xl font-black text-[#0F2A2E]">{{ $loop->iteration }}. {{ $question->prompt }}</h2>
                <div class="mt-3 space-y-2">
                    @foreach ($question->options as $option)
                        <p class="font-semibold text-slate-700">{{ $option->label }} {{ $option->is_correct ? '(الإجابة الصحيحة)' : '' }}</p>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    @if ($quiz->pathVersion->status === 'draft')
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('admin.quizzes.edit', $quiz) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل الاختبار</a>
            <form method="POST" action="{{ route('admin.quizzes.destroy', $quiz) }}" onsubmit="return confirm(@js('هل أنت متأكد من حذف هذا الاختبار وأسئلته كلها؟ لا يمكن التراجع.'));">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex rounded-full bg-red-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">حذف الاختبار</button>
            </form>
        </div>
    @endif
@endsection
