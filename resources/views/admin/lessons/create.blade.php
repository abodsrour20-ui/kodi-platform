@extends('layouts.admin')

@section('title', 'إضافة درس')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة درس</h1>
        <a href="{{ route('admin.lessons.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ الدروس</a>
    </div>

    <form method="POST" action="{{ route('admin.lessons.store') }}" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @if ($levels->isEmpty())
            <p class="alert mb-5">لا توجد مستويات في إصدارات مسودة بعد؛ أنشئ إصدارًا في حالة مسودة ومستوى أولًا ثم عد لإضافة الدرس.</p>
        @endif
        <div class="space-y-5">
            <div>
                <label for="level_id" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">المستوى</label>
                <select id="level_id" name="level_id" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    @foreach ($levels as $level)
                        <option value="{{ $level->id }}" {{ (string) old('level_id', $selectedLevelId ?? null) === (string) $level->id ? 'selected' : '' }}>
                            {{ $level->pathVersion->pathway->title }} — إصدار {{ $level->pathVersion->version_no }} — المستوى {{ $level->position }}: {{ $level->title }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="title" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">عنوان الدرس</label>
                <input id="title" name="title" value="{{ old('title') }}" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="body" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">محتوى القراءة</label>
                <textarea id="body" name="body" rows="8" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">{{ old('body') }}</textarea>
            </div>
            <div>
                <label for="code_language" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">لغة البرمجة</label>
                <select id="code_language" name="code_language" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    <option value="none" {{ old('code_language') === 'none' ? 'selected' : '' }}>بدون</option>
                    <option value="python" {{ old('code_language') === 'python' ? 'selected' : '' }}>Python</option>
                    <option value="java" {{ old('code_language') === 'java' ? 'selected' : '' }}>Java</option>
                </select>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="reward_xp" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">نقاط الإكمال</label>
                    <input id="reward_xp" type="number" min="0" name="reward_xp" value="{{ old('reward_xp', 10) }}" max="10000" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                </div>
                <div>
                    <label for="position" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الترتيب</label>
                    <input id="position" type="number" min="1" name="position" value="{{ old('position', 1) }}" max="1000" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                </div>
            </div>
            <div>
                <label for="video_url" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">رابط الفيديو</label>
                <input id="video_url" type="url" name="video_url" value="{{ old('video_url') }}" dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="duration_seconds" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">مدة الفيديو بالثواني</label>
                <input id="duration_seconds" type="number" min="1" name="duration_seconds" value="{{ old('duration_seconds') }}" dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                <p class="mt-1 text-xs font-bold text-slate-500">أدخل مدة الملف الفعلية بدقة؛ مدة أطول من الحقيقية تجعل بلوغ 90% مستحيلًا فلا يكتمل الدرس.</p>
                <p class="mt-1 text-xs font-bold text-slate-500">تُستخدم لتتبّع مشاهدة 90% من الفيديو المرفوع داخل المنصة فقط — أدخل مدته الحقيقية. فيديو يوتيوب التعليمي لا يُتتبَّع.</p>
            </div>
            <div>
                <label for="caption_url" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">رابط الترجمة النصية</label>
                <input id="caption_url" type="url" name="caption_url" value="{{ old('caption_url') }}" dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
            <div>
                <label for="image_url" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">رابط الصورة</label>
                <input id="image_url" type="url" name="image_url" value="{{ old('image_url') }}" dir="ltr" class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ الدرس</button>
            <a href="{{ route('admin.lessons.index') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
