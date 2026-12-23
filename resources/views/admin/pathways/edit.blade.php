@extends('layouts.admin')

@section('title', 'تعديل مسار')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">تعديل {{ $pathway->title }}</h1>
        <a href="{{ route('admin.pathways.show', $pathway) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ تفاصيل المسار</a>
    </div>

    <form method="POST" action="{{ route('admin.pathways.update', $pathway) }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @method('PUT')
        <div class="space-y-5">
            <div>
                <label for="age_group" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الفئة العمرية</label>
                <select id="age_group" name="age_group" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach (['7-9', '10-12', '13-15'] as $ageGroup)
                        <option value="{{ $ageGroup }}" {{ old('age_group', $pathway->age_group) === $ageGroup ? 'selected' : '' }}>{{ $ageGroup }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs font-bold text-slate-500">لا يمكن تغيير الفئة العمرية إن كان للمسار إصدارات.</p>
            </div>
            <div>
                <label for="title" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">العنوان</label>
                <input id="title" name="title" value="{{ old('title', $pathway->title) }}" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="slug" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الرابط المختصر</label>
                <input id="slug" name="slug" value="{{ old('slug', $pathway->slug) }}" pattern="[a-z0-9]+(-[a-z0-9]+)*" required dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                <p class="mt-1 text-xs font-bold text-slate-500">لا يمكن تغيير الرابط المختصر بعد نشر إصدار أو أرشفته، لأنه مفتاح فيديوهات الدروس.</p>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ</button>
            <a href="{{ route('admin.pathways.show', $pathway) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
