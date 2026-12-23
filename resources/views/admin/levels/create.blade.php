@extends('layouts.admin')

@section('title', 'إضافة مستوى')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة مستوى</h1>
        <a href="{{ route('admin.levels.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ المستويات</a>
    </div>

    <form method="POST" action="{{ route('admin.levels.store') }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @if ($versions->isEmpty())
            <p class="alert mb-5">لا توجد إصدارات مسودة بعد؛ أنشئ إصدارًا في حالة مسودة من صفحة المسار أولًا ثم عد لإضافة المستوى.</p>
        @endif
        <div class="space-y-5">
            <div>
                <label for="path_version_id" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">المسار والإصدار</label>
                <select id="path_version_id" name="path_version_id" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach ($versions as $version)
                        <option value="{{ $version->id }}" {{ (string) old('path_version_id', $selectedVersionId ?? null) === (string) $version->id ? 'selected' : '' }}>{{ $version->pathway->title }} ({{ $version->pathway->age_group }}) — إصدار {{ $version->version_no }} (مسودة)</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="title" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">عنوان المستوى</label>
                <input id="title" name="title" value="{{ old('title') }}" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="position" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الترتيب</label>
                <input id="position" type="number" min="1" max="100" name="position" value="{{ old('position') }}" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ</button>
            <a href="{{ route('admin.levels.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
