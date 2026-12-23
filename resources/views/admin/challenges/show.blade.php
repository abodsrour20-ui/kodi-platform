@extends('layouts.admin')

@section('title', 'تفاصيل التحدي')

@section('content')
    <p><a href="{{ route('admin.challenges.index') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ التحديات</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">{{ $challenge->lesson->title }}{{ $challenge->lesson->trashed() ? ' (درس مؤرشف)' : '' }} — {{ ['ordering'=>'ترتيب','maze'=>'متاهة','predict'=>'توقّع الناتج','fix'=>'إصلاح الأخطاء'][$challenge->kind] ?? $challenge->kind }}</h1>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <dl>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">حالة الإصدار</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($challenge->lesson->level->pathVersion->status === 'published')
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                    @elseif ($challenge->lesson->level->pathVersion->status === 'archived')
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                    @endif
                </dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">السؤال</dt>
                <dd class="font-semibold text-slate-700">{{ $challenge->prompt }}</dd>
            </div>
        </dl>
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">الإعداد</h2>
        <pre dir="ltr" class="mt-3 overflow-x-auto rounded-2xl bg-[#0F2A2E] p-4 text-sm leading-relaxed text-emerald-50" tabindex="0">{{ json_encode($challenge->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">مفتاح التصحيح (للمدير فقط)</h2>
        <pre dir="ltr" class="mt-3 overflow-x-auto rounded-2xl bg-[#0F2A2E] p-4 text-sm leading-relaxed text-emerald-50" tabindex="0">{{ json_encode($challenge->grading_key, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </div>

    @if ($challenge->lesson->level->pathVersion->status === 'draft')
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('admin.challenges.edit', $challenge) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل التحدي</a>
            <form method="POST" action="{{ route('admin.challenges.destroy', $challenge) }}" onsubmit="return confirm(@js('هل أنت متأكد من حذف تحدي درس «'.$challenge->lesson->title.'»؟ لا يمكن التراجع عن الحذف.'));">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex rounded-full bg-red-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">حذف التحدي</button>
            </form>
        </div>
    @endif
@endsection
