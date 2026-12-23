@extends('layouts.admin')

@section('title', 'إدارة التحديات')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">التحديات البرمجية</h1>
        <a href="{{ route('admin.challenges.create') }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة تحدٍّ</a>
    </div>

    <div class="mt-6 overflow-x-auto rounded-3xl border border-[#D9F2EB] bg-white shadow-[0_2px_12px_rgba(15,42,46,0.07)]" tabindex="0">
        @if ($challenges->total() === 0)
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا توجد تحديات بعد؛ أضف تحديًا لدرس في إصدار مسودة من زر «إضافة تحدٍّ» أعلاه.</p>
        @elseif ($challenges->isEmpty())
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا عناصر في هذه الصفحة؛ <a href="?page=1" class="text-teal-700 underline">عد إلى الصفحة الأولى</a>.</p>
        @else
            <table class="w-full border-collapse text-start">
                <thead>
                    <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">التحدي</th>
                        <th scope="col" class="px-4 py-3 text-start font-extrabold">حالة الإصدار</th>
                    </tr>
                </thead>
                <tbody class="font-semibold text-slate-700">
                    @foreach ($challenges as $challenge)
                        <tr class="border-b border-[#D9F2EB] last:border-b-0">
                            <td class="px-4 py-4">
                                <a href="{{ route('admin.challenges.show', $challenge) }}" class="font-bold text-teal-700 hover:text-teal-800">{{ $challenge->lesson->title }}{{ $challenge->lesson->trashed() ? ' (درس مؤرشف)' : '' }} — {{ ['ordering'=>'ترتيب','maze'=>'متاهة','predict'=>'توقّع الناتج','fix'=>'إصلاح الأخطاء'][$challenge->kind] ?? $challenge->kind }}</a>
                            </td>
                            <td class="px-4 py-4">
                                @if ($challenge->lesson->level->pathVersion->status === 'published')
                                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                                @elseif ($challenge->lesson->level->pathVersion->status === 'archived')
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="mt-6">
        {{ $challenges->links() }}
    </div>
@endsection
