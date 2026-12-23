@extends('layouts.admin')

@section('title', 'تفاصيل المستوى')

@section('content')
    <p><a href="{{ route('admin.levels.index') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ المستويات</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">{{ $level->position }}. {{ $level->title }}</h1>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <dl>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">المسار</dt>
                <dd class="font-semibold text-slate-700">{{ $level->pathVersion->pathway->title }} — الإصدار {{ $level->pathVersion->version_no }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">حالة الإصدار</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($level->pathVersion->status === 'published')
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                    @elseif ($level->pathVersion->status === 'archived')
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                    @endif
                </dd>
            </div>
        </dl>
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">الدروس</h2>
        @if ($level->lessons->isEmpty())
            <p class="mt-3 font-semibold text-slate-500">لا توجد دروس بعد في هذا المستوى؛ أضف دروسه من صفحة الدروس إن كان الإصدار مسودة.</p>
        @else
            <div class="mt-4 space-y-3">
                @foreach ($level->lessons as $lesson)
                    <p><a href="{{ route('admin.lessons.show', $lesson) }}" class="font-bold text-teal-700 hover:text-teal-800">{{ $lesson->position }}. {{ $lesson->title }}</a></p>
                @endforeach
            </div>
        @endif
    </div>

    @if ($level->pathVersion->status === 'draft')
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('admin.levels.edit', $level) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل المستوى</a>
            <a href="{{ route('admin.lessons.create', ['level_id' => $level->id]) }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة درس</a>
            <form method="POST" action="{{ route('admin.levels.destroy', $level) }}" onsubmit="return confirm(@js('هل أنت متأكد من حذف مستوى «'.$level->title.'» وكل دروسه وتحدياتها؟ لا يمكن التراجع.'));">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex rounded-full bg-red-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">حذف المستوى</button>
            </form>
        </div>
    @endif
@endsection
