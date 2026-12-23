@extends('layouts.admin')

@section('title', 'إدارة المسارات')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">المسارات العمرية</h1>
        <a href="{{ route('admin.pathways.create') }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة مسار</a>
    </div>

    @if ($pathways->total() === 0)
        <p class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white px-6 py-10 text-center text-lg font-black text-slate-700">لا توجد مسارات بعد؛ أضف أول مسار عمري من زر «إضافة مسار» أعلاه.</p>
    @endif
    @if ($pathways->isEmpty() && $pathways->total() > 0)
        <p class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white px-6 py-10 text-center text-lg font-black text-slate-700">لا مسارات في هذه الصفحة؛ <a href="?page=1" class="text-teal-700 underline">عد إلى الصفحة الأولى</a>.</p>
    @endif
    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($pathways as $pathway)
            <section class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1">
                <h2 class="text-xl font-black text-[#0F2A2E]">{{ $pathway->title }}</h2>
                <p class="mt-2 text-sm font-bold text-slate-600">الفئة: {{ $pathway->age_group }} — الإصدارات: {{ $pathway->versions_count }}</p>
                <a href="{{ route('admin.pathways.show', $pathway) }}" class="mt-4 inline-block font-extrabold text-teal-700 hover:text-teal-800">التفاصيل والإصدارات ←</a>
            </section>
        @endforeach
    </div>
    <div class="mt-6">
        {{ $pathways->links() }}
    </div>
@endsection
