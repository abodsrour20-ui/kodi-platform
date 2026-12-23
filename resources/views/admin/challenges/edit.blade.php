@extends('layouts.admin')

@section('title', 'تعديل تحدٍّ')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">تعديل تحدي {{ $challenge->lesson->title }}</h1>
        <a href="{{ route('admin.challenges.show', $challenge) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ تفاصيل التحدي</a>
    </div>

    <form method="POST" action="{{ route('admin.challenges.update', $challenge) }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @method('PUT')
        <div class="space-y-5">
            <div>
                <label for="lesson_id" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الدرس</label>
                <select id="lesson_id" name="lesson_id" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @if ($challenge->lesson->trashed())
                        <option value="{{ $challenge->lesson_id }}" {{ (string) old('lesson_id', $challenge->lesson_id) === (string) $challenge->lesson_id ? 'selected' : '' }}>{{ $challenge->lesson->title }} (الدرس الحالي — مؤرشف)</option>
                    @endif
                    @foreach ($lessons as $lesson)
                        <option value="{{ $lesson->id }}"{{ (string) old('lesson_id', $challenge->lesson_id) === (string) $lesson->id ? ' selected' : '' }} @disabled($lesson->challenge && $lesson->challenge->id !== $challenge->id)>{{ $lesson->level->pathVersion->pathway->title }} — إصدار {{ $lesson->level->pathVersion->version_no }} — المستوى {{ $lesson->level->position }}: {{ $lesson->level->title }} — الدرس {{ $lesson->position }}: {{ $lesson->title }}{{ $lesson->trashed() ? ' (مؤرشف)' : '' }}{{ $lesson->challenge && $lesson->challenge->id !== $challenge->id ? ' (له تحدٍّ أصلًا)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="kind" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نوع التحدي</label>
                <select id="kind" name="kind" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach (['predict' => 'توقّع الناتج', 'ordering' => 'ترتيب', 'fix' => 'إصلاح الأخطاء', 'maze' => 'متاهة'] as $value => $label)
                        <option value="{{ $value }}" {{ old('kind', $challenge->kind) === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="prompt" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">السؤال</label>
                <textarea id="prompt" name="prompt" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('prompt', $challenge->prompt) }}</textarea>
            </div>
            <div>
                <label for="hint" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">التلميح</label>
                <textarea id="hint" name="hint" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('hint', $challenge->hint) }}</textarea>
            </div>
            <div>
                <label for="config" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الإعداد بصيغة JSON</label>
                <textarea id="config" name="config" rows="10" required dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('config', $configJson) }}</textarea>
            </div>
            <div>
                <label for="grading_key" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">مفتاح التصحيح (للمدير فقط)</label>
                <textarea id="grading_key" name="grading_key" rows="5" required dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('grading_key', $gradingKeyJson) }}</textarea>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ التعديلات</button>
            <a href="{{ route('admin.challenges.show', $challenge) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
