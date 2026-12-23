@extends('layouts.admin')

@section('title', 'تفاصيل الدرس')

@section('content')
    <p><a href="{{ route('admin.lessons.index') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ الدروس</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">{{ $lesson->title }}</h1>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <dl>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">المستوى</dt>
                <dd class="font-semibold text-slate-700">{{ $lesson->level->title }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">حالة الإصدار</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($lesson->level->pathVersion->status === 'published')
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
                    @elseif ($lesson->level->pathVersion->status === 'archived')
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
                    @endif
                </dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">لغة البرمجة</dt>
                <dd class="font-semibold text-slate-700">{{ ['none' => 'بدون كود', 'python' => 'Python', 'java' => 'Java'][$lesson->code_language] ?? $lesson->code_language }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">النقاط</dt>
                <dd class="font-semibold text-slate-700" dir="ltr">{{ $lesson->reward_xp }}</dd>
            </div>
        </dl>
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">محتوى القراءة</h2>
        <div class="mt-3 font-semibold leading-relaxed text-slate-700">{!! \App\Support\LessonBody::render($lesson->body) !!}</div>
    </div>

    @if ($lesson->media->isNotEmpty())
        <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
            <h2 class="text-xl font-black text-[#0F2A2E]">الوسائط</h2>
            <dl class="mt-3">
                @foreach ($lesson->media as $media)
                    <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                        <dt class="font-extrabold text-[#0F2A2E]">{{ ['video' => 'فيديو', 'caption' => 'ترجمة مصاحبة', 'image' => 'صورة'][$media->kind] ?? $media->kind }}</dt>
                        <dd class="font-semibold text-slate-700" dir="ltr">{{ $media->storage_key }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    @if ($lesson->level->pathVersion->status === 'draft')
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('admin.lessons.edit', $lesson) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل الدرس</a>
            @if ($lesson->challenge)
                <a href="{{ route('admin.challenges.edit', $lesson->challenge) }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">تعديل التحدي</a>
            @else
                <a href="{{ route('admin.challenges.create', ['lesson_id' => $lesson->id]) }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة تحدٍّ</a>
            @endif
            <form method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" onsubmit="return confirm(@js('هل تريد نقل درس «'.$lesson->title.'» إلى الأرشيف؟ يمكن استعادته لاحقًا.'));">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex rounded-full bg-red-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">أرشفة الدرس</button>
            </form>
        </div>
    @endif
@endsection
