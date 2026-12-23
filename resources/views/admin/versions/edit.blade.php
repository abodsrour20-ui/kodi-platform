@extends('layouts.admin')

@section('title', 'تعديل إصدار')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">تعديل الإصدار {{ $version->version_no }} لمسار {{ $pathway->title }}</h1>
        <a href="{{ route('admin.pathways.versions.show', [$pathway, $version]) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ تفاصيل الإصدار</a>
    </div>

    <form method="POST" action="{{ route('admin.pathways.versions.update', [$pathway, $version]) }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @method('PUT')
        <div class="space-y-5">
            <div>
                <label for="version_no" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">رقم الإصدار</label>
                <input id="version_no" type="number" min="1" name="version_no" value="{{ old('version_no', $version->version_no) }}" max="1000" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ</button>
            <a href="{{ route('admin.pathways.versions.show', [$pathway, $version]) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
