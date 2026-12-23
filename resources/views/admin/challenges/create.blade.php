@extends('layouts.admin')

@section('title', 'إضافة تحدٍّ')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة تحدٍّ برمجي</h1>
        <a href="{{ route('admin.challenges.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ التحديات</a>
    </div>

    <form method="POST" action="{{ route('admin.challenges.store') }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @if ($lessons->isNotEmpty() && $lessons->every(fn ($l) => $l->challenge))
            <p class="alert mb-5">كل دروس الإصدارات المسودة لها تحدٍّ أصلًا؛ عدّل التحدي الموجود من قائمة التحديات، أو أضف درسًا جديدًا أولًا.</p>
        @endif
        @if ($lessons->isEmpty())
            <p class="alert mb-5">لا توجد دروس في إصدارات مسودة بعد؛ أنشئ مسارًا وإصدارًا في حالة مسودة ومستوى ودرسًا أولًا ثم عد لإضافة التحدي.</p>
        @endif
        <div class="space-y-5">
            <div>
                <label for="lesson_id" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الدرس</label>
                <select id="lesson_id" name="lesson_id" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach ($lessons as $lesson)
                        <option value="{{ $lesson->id }}"{{ (string) old('lesson_id', $selectedLessonId ?? null) === (string) $lesson->id ? ' selected' : '' }} @disabled($lesson->challenge)>{{ $lesson->level->pathVersion->pathway->title }} — إصدار {{ $lesson->level->pathVersion->version_no }} — المستوى {{ $lesson->level->position }}: {{ $lesson->level->title }} — الدرس {{ $lesson->position }}: {{ $lesson->title }}{{ $lesson->trashed() ? ' (مؤرشف)' : '' }}{{ $lesson->challenge ? ' (له تحدٍّ أصلًا)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="kind" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نوع التحدي</label>
                <select id="kind" name="kind" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    <option value="predict" {{ old('kind') === 'predict' ? 'selected' : '' }}>توقّع الناتج</option>
                    <option value="ordering" {{ old('kind') === 'ordering' ? 'selected' : '' }}>ترتيب</option>
                    <option value="fix" {{ old('kind') === 'fix' ? 'selected' : '' }}>إصلاح الأخطاء</option>
                    <option value="maze" {{ old('kind') === 'maze' ? 'selected' : '' }}>متاهة</option>
                </select>
            </div>
            <div>
                <label for="prompt" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">السؤال</label>
                <textarea id="prompt" name="prompt" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('prompt') }}</textarea>
            </div>
            <div>
                <label for="hint" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">التلميح</label>
                <textarea id="hint" name="hint" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('hint') }}</textarea>
            </div>
            <div>
                <label for="config" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الإعداد بصيغة JSON</label>
                <textarea id="config" name="config" rows="10" required dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('config', '{"code":"print(2 + 3)","language":"python","options":[{"id":"o1","text":"23"},{"id":"o2","text":"5"}]}') }}</textarea>
            </div>
            <div>
                <label for="grading_key" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">مفتاح التصحيح (للمدير فقط)</label>
                <textarea id="grading_key" name="grading_key" rows="5" required dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('grading_key', '{"option_id":"o2"}') }}</textarea>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ التحدي</button>
            <a href="{{ route('admin.challenges.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
