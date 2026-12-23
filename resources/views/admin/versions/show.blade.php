@extends('layouts.admin')

@section('title', 'تفاصيل الإصدار')

@section('content')
    <p><a href="{{ route('admin.pathways.versions.index', $pathway) }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ إصدارات {{ $pathway->title }}</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">الإصدار {{ $version->version_no }} — {{ $pathway->title }}</h1>
    <p class="mt-2 font-bold text-slate-600">
        الحالة:
        @if ($version->status === 'published')
            <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور</span>
        @elseif ($version->status === 'archived')
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">مؤرشف</span>
        @else
            <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة</span>
        @endif
    </p>
    @if ($version->status === 'draft')
        <div class="mt-4 flex flex-wrap gap-3">
            <a href="{{ route('admin.pathways.versions.edit', [$pathway, $version]) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل الإصدار</a>
            <a href="{{ route('admin.levels.create', ['path_version_id' => $version->id]) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إضافة مستوى</a>
            <a href="{{ route('admin.quizzes.create', ['path_version_id' => $version->id]) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إضافة اختبار</a>
            <form method="POST" action="{{ route('admin.pathways.versions.publish', [$pathway, $version]) }}" onsubmit="return confirm(@js($hasPublishedVersion ? 'هل تريد نشر هذا الإصدار؟ سيُؤرشف الإصدار المنشور الحالي.' : 'هل تريد نشر هذا الإصدار؟ سيصبح الإصدار المنشور للمسار.'));">
                @csrf
                <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">نشر الإصدار</button>
            </form>
        </div>
    @elseif ($version->status === 'archived')
        <p class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold text-slate-600">هذا الإصدار ثابت، وسيبقى متاحًا للأطفال المسجلين عليه.</p>
    @endif

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">المستويات</h2>
        @if ($version->levels->isEmpty())
            <p class="mt-3 font-semibold text-slate-500">لا توجد مستويات بعد في هذا الإصدار؛ أضف ثلاثة مستويات بترتيب 1 ثم 2 ثم 3 قبل النشر.</p>
        @else
            <div class="mt-4 space-y-3">
                @foreach ($version->levels as $level)
                    <p><a href="{{ route('admin.levels.show', $level) }}" class="font-bold text-teal-700 hover:text-teal-800">{{ $level->position }}. {{ $level->title }}</a></p>
                @endforeach
            </div>
        @endif
    </div>
    @if ($version->status === 'draft')
        <form method="POST" action="{{ route('admin.pathways.versions.destroy', [$pathway, $version]) }}" onsubmit="return confirm('هل أنت متأكد من حذف المسودة ومحتواها؟');" class="mt-6">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex rounded-full bg-red-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-red-600/25 transition hover:bg-red-700">حذف الإصدار</button>
        </form>
    @endif
@endsection
