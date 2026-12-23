@extends('layouts.admin')

@section('title', 'إدارة الدروس')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">الدروس</h1>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('admin.lessons.archive') }}" class="inline-flex rounded-full bg-amber-500 px-5 py-2.5 text-sm font-black text-amber-950 shadow-lg shadow-amber-500/25 transition hover:bg-amber-600">صفحة الأرشيف</a>
            <a href="{{ route('admin.lessons.create') }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة درس</a>
        </div>
    </div>

    <div class="mt-6 overflow-x-auto rounded-3xl border border-[#D9F2EB] bg-white shadow-[0_2px_12px_rgba(15,42,46,0.07)]" tabindex="0">
        @if ($lessons->total() === 0)
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا توجد دروس بعد؛ أضف درسًا لمستوى في إصدار مسودة من زر الإضافة أعلاه.</p>
        @elseif ($lessons->isEmpty())
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا عناصر في هذه الصفحة؛ <a href="?page=1" class="text-teal-700 underline">عد إلى الصفحة الأولى</a>.</p>
        @else
            <table class="w-full border-collapse text-start">
                <thead>
                    <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">الدرس</th>
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">المسار / المستوى</th>
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">حالة الإصدار</th>
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="font-semibold text-slate-700">
                    @foreach ($lessons as $lesson)
                        <tr class="border-b border-[#D9F2EB] last:border-b-0">
                            <td class="px-4 py-4">
                                <a href="{{ route('admin.lessons.show', $lesson) }}" class="font-bold text-teal-700 hover:text-teal-800">{{ $lesson->position }}. {{ $lesson->title }}</a>
                            </td>
                            <td class="px-4 py-4">{{ $lesson->level->pathVersion->pathway->title }} / {{ $lesson->level->title }}</td>
                            <td class="px-4 py-4">
                                @if ($lesson->level->pathVersion->status === 'published')
                                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                                @elseif ($lesson->level->pathVersion->status === 'archived')
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if ($lesson->level->pathVersion->status === 'draft')
                                    <form action="{{ route('admin.lessons.destroy', $lesson) }}" method="POST" onsubmit="return confirm(@js('هل تريد نقل درس «'.$lesson->title.'» إلى الأرشيف؟ يمكن استعادته لاحقًا.'));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" aria-label="أرشفة درس {{ $lesson->title }}" class="inline-flex rounded-full bg-red-600 min-h-11 px-4 py-2 text-xs font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">أرشفة</button>
                                    </form>
                                @else
                                    <span class="text-xs font-bold text-slate-500">لا أرشفة لإصدار منشور/مؤرشف</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="mt-6">
        {{ $lessons->links() }}
    </div>
@endsection
