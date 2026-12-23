@extends('layouts.admin')

@section('title', 'إضافة مسار')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة مسار</h1>
        <a href="{{ route('admin.pathways.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ المسارات</a>
    </div>

    @if (count($takenAgeGroups) >= 3)
        <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
            <h2 class="text-xl font-black text-[#0F2A2E]">المسارات الثلاثة موجودة أصلًا</h2>
            <p class="mt-2 font-semibold leading-8 text-slate-600">في كودي مسار واحد لكل فئة عمرية (7-9، 10-12، 13-15) حتى يعرف كل طفل مساره من عمره مباشرة. لتحديث المحتوى أنشئ <b>إصدارًا جديدًا</b> للمسار المطلوب ثم انشره، وسيؤرشف الإصدار السابق تلقائيًا دون كسر تقدم الأطفال.</p>
            <div class="mt-5 grid gap-3">
                @foreach ($pathways as $existing)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3">
                        <span class="font-black text-[#0F2A2E]">{{ $existing->title }} — الفئة {{ $existing->age_group }} ({{ \App\Support\KodiText::count('versions', $existing->versions_count) }})</span>
                        <a href="{{ route('admin.pathways.versions.create', $existing) }}" class="inline-flex rounded-full bg-teal-700 px-4 py-2 text-sm font-black text-white transition hover:bg-teal-800">إنشاء إصدار جديد</a>
                    </div>
                @endforeach
            </div>
        </div>
    @else
    <form method="POST" action="{{ route('admin.pathways.store') }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        <div class="space-y-5">
            <div>
                <label for="age_group" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الفئة العمرية</label>
                <select id="age_group" name="age_group" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach (['7-9', '10-12', '13-15'] as $ageGroup)
                        <option value="{{ $ageGroup }}" {{ old('age_group') === $ageGroup ? 'selected' : '' }} @disabled(in_array($ageGroup, $takenAgeGroups, true))>{{ $ageGroup }}{{ in_array($ageGroup, $takenAgeGroups, true) ? ' — يوجد مسار لهذه الفئة' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="title" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">العنوان</label>
                <input id="title" name="title" value="{{ old('title') }}" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="slug" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الرابط المختصر</label>
                <input id="slug" name="slug" value="{{ old('slug') }}" required dir="ltr" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                <p class="mt-1 text-xs font-bold text-slate-500">أحرف إنجليزية صغيرة وأرقام وشرطات فقط، مثل masar-7-9. لا يمكن تغييره بعد نشر إصدار لأنه مفتاح فيديوهات الدروس.</p>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ</button>
            <a href="{{ route('admin.pathways.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
    @endif
@endsection
