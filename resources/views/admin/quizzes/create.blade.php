@extends('layouts.admin')

@section('title', 'إضافة اختبار')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة اختبار وأسئلته</h1>
        <a href="{{ route('admin.quizzes.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ الاختبارات</a>
    </div>

    <form method="POST" action="{{ route('admin.quizzes.store') }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @if ($versions->isEmpty())
            <p class="alert mb-5">لا توجد إصدارات مسودة بعد؛ أنشئ إصدارًا في حالة مسودة من صفحة المسار أولًا ثم عد لإضافة الاختبار.</p>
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
                <label for="kind" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نوع الاختبار</label>
                <select id="kind" name="kind" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    <option value="placement" {{ old('kind', 'placement') === 'placement' ? 'selected' : '' }}>تحديد المستوى (9 أسئلة)</option>
                    <option value="level_end" {{ old('kind') === 'level_end' ? 'selected' : '' }}>نهاية المستوى (5 أسئلة)</option>
                </select>
            </div>
            <div>
                <label for="level_id" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">المستوى (اتركه فارغًا لاختبار تحديد المستوى)</label>
                <select id="level_id" name="level_id" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    <option value="">بدون مستوى</option>
                    @foreach ($levels as $level)
                        <option value="{{ $level->id }}" {{ (string) old('level_id') === (string) $level->id ? 'selected' : '' }}>{{ $level->pathVersion->pathway->title }} — إصدار {{ $level->pathVersion->version_no }} — المستوى {{ $level->position }}: {{ $level->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="pass_percent" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نسبة النجاح</label>
                <input id="pass_percent" name="pass_percent" type="number" min="0" max="100" value="{{ old('pass_percent', 80) }}" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
        </div>

        <h2 class="mt-8 text-xl font-black text-[#0F2A2E]">الأسئلة والخيارات</h2>
        <p class="mt-1 font-semibold text-slate-500" id="quiz-question-count-note">اختبار تحديد المستوى يحتاج 9 أسئلة، واختبار نهاية المستوى 5 أسئلة. تظهر الحقول المطلوبة حسب النوع المختار.</p>
        <div class="mt-4 space-y-5">
            @foreach (range(0, 8) as $questionIndex)
                <fieldset class="quiz-question-block rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6]/60 p-5" data-question-index="{{ $questionIndex }}">
                    <legend class="px-2 text-base font-black text-[#0F2A2E]">السؤال {{ $questionIndex + 1 }}</legend>
                    <div class="space-y-4">
                        <div>
                            <label for="question-{{ $questionIndex }}" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نص السؤال</label>
                            <textarea id="question-{{ $questionIndex }}" name="questions[{{ $questionIndex }}][prompt]" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('questions.'.$questionIndex.'.prompt') }}</textarea>
                        </div>
                        @for ($optionIndex = 0; $optionIndex < 3; $optionIndex++)
                            <div>
                                <label for="option-{{ $questionIndex }}-{{ $optionIndex }}" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الخيار {{ $optionIndex + 1 }}</label>
                                <input id="option-{{ $questionIndex }}-{{ $optionIndex }}" name="questions[{{ $questionIndex }}][options][{{ $optionIndex }}]" value="{{ old('questions.'.$questionIndex.'.options.'.$optionIndex) }}" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                            </div>
                        @endfor
                        <div>
                            <label for="correct-{{ $questionIndex }}" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">رقم الخيار الصحيح</label>
                            <select id="correct-{{ $questionIndex }}" name="questions[{{ $questionIndex }}][correct]" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                                <option value="" {{ old('questions.'.$questionIndex.'.correct') === null ? 'selected' : '' }}>اختر الإجابة الصحيحة</option>
                                <option value="0" {{ (string) old('questions.'.$questionIndex.'.correct') === '0' ? 'selected' : '' }}>الخيار 1</option>
                                <option value="1" {{ (string) old('questions.'.$questionIndex.'.correct') === '1' ? 'selected' : '' }}>الخيار 2</option>
                                <option value="2" {{ (string) old('questions.'.$questionIndex.'.correct') === '2' ? 'selected' : '' }}>الخيار 3</option>
                            </select>
                        </div>
                    </div>
                </fieldset>
            @endforeach
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ الاختبار</button>
            <a href="{{ route('admin.quizzes.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
    <script>
        (function () {
            var kind = document.getElementById('kind');
            var blocks = document.querySelectorAll('.quiz-question-block');
            function sync() {
                var needed = kind.value === 'placement' ? 9 : 5;
                blocks.forEach(function (block) {
                    var show = parseInt(block.dataset.questionIndex, 10) < needed;
                    block.style.display = show ? '' : 'none';
                    block.querySelectorAll('input, textarea, select').forEach(function (el) { el.disabled = !show; });
                });
            }
            if (kind) { kind.addEventListener('change', sync); sync(); }
        })();
    </script>
@endsection
