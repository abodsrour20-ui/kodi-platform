@extends('layouts.admin')

@section('title', 'أرشيف الدروس')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">أرشيف الدروس المحذوفة مؤقتًا</h1>
        <a href="{{ route('admin.lessons.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">العودة إلى قائمة الدروس</a>
    </div>

    @if (session('success'))
        <div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    <div class="mt-6 overflow-x-auto rounded-3xl border border-[#D9F2EB] bg-white shadow-[0_2px_12px_rgba(15,42,46,0.07)]" tabindex="0">
        <table class="w-full border-collapse text-start">
            <thead>
                <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">العنوان</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">المسار / الإصدار / المستوى</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">الترتيب</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">تاريخ الحذف المؤقت</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="font-semibold text-slate-700">
                @forelse($trashedLessons as $lesson)
                    <tr class="border-b border-[#D9F2EB] last:border-b-0">
                        <td class="px-4 py-4 font-bold text-slate-800">{{ $lesson->title }}</td>
                        <td class="px-4 py-4">{{ $lesson->level->pathVersion->pathway->title }} — إصدار {{ $lesson->level->pathVersion->version_no }} — المستوى {{ $lesson->level->position }}: {{ $lesson->level->title }}</td>
                        <td class="px-4 py-4">{{ $lesson->position }}</td>
                        <td class="px-4 py-4">{{ \App\Support\KodiText::dateTime($lesson->deleted_at) }}</td>
                        <td class="px-4 py-4">
                            <div class="flex flex-wrap gap-2">
                                <form action="{{ route('admin.lessons.restore', $lesson->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" aria-label="استعادة درس {{ $lesson->title }}" class="inline-flex rounded-full bg-teal-700 min-h-11 px-4 py-2 text-xs font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">استعادة</button>
                                </form>
                                <form action="{{ route('admin.lessons.forceDelete', $lesson->id) }}" method="POST" onsubmit="return confirm(@js('حذف درس «'.$lesson->title.'» نهائيًا من قاعدة البيانات؟ لا يمكن التراجع أو الاستعادة بعدها.'));">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" aria-label="حذف درس {{ $lesson->title }} نهائيًا" class="inline-flex rounded-full bg-red-600 min-h-11 px-4 py-2 text-xs font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">حذف نهائي</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-lg font-black text-slate-700">@if ($trashedLessons->total() === 0) لا توجد عناصر في الأرشيف حاليًا. @else لا عناصر في هذه الصفحة. <a href="{{ route('admin.lessons.archive') }}" class="text-teal-700 underline">العودة إلى الصفحة الأولى</a> @endif</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $trashedLessons->links() }}</div>
@endsection
