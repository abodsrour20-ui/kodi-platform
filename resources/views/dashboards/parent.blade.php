@extends('layouts.app')

@section('title', 'لوحة ولي الأمر')

@section('content')
    {{-- التصميم المعتمد v3: بطاقات أطفال + بطاقة إضافة + بطاقة القدرات --}}
    <section class="flex flex-wrap items-center gap-4 pt-2">
        <div class="min-w-0 flex-1">
            <h1 class="text-3xl font-black text-[#0F2A2E] sm:text-4xl">لوحة ولي الأمر</h1>
            <p class="mt-2 text-base font-bold leading-8 text-slate-600">مرحبًا {{ auth()->user()->name }}. تابع تقدم أطفالك وأدر حساباتهم من مكان واحد.</p>
        </div>
        <img src="{{ asset('images/parent-child-640.webp') }}" srcset="{{ asset('images/parent-child-320.webp') }} 320w, {{ asset('images/parent-child-640.webp') }} 640w, {{ asset('images/parent-child.webp') }} 1920w" sizes="(max-width: 640px) 144px, 168px" width="640" height="427" alt="ولي أمر يتابع تقدم طفله" class="h-24 w-auto shrink-0 sm:h-28" loading="lazy">
    </section>

    <h2 class="mt-8 text-[22px] font-black text-[#0F2A2E]">حسابات الأطفال</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($children as $child)
            <article class="rounded-3xl border border-[#D9F2EB] bg-[#EAFBF6] p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
                <div class="flex items-center gap-3">
                    <img src="{{ $child->avatarUrl() }}" alt="الصورة الرمزية للطفل {{ $child->display_name }}" width="56" height="56" class="h-14 w-14 shrink-0 rounded-2xl border-2 border-teal-100 object-cover" loading="lazy">
                    <h3 class="text-lg font-black text-[#0F2A2E]">{{ $child->display_name }}</h3>
                </div>
                <p class="mt-2 text-sm font-bold text-slate-600">الفئة العمرية: {{ $child->age_group }}</p>
                @if ($child->enrollment)
                    <p class="mt-1 text-sm font-bold text-slate-600">مسجّل في مسار «{{ $child->enrollment->pathVersion->pathway->title }}» — نقاطه: {{ $child->enrollment->xp_total }} XP</p>
                @else
                    <p class="mt-1 text-sm font-bold text-slate-600">بلا تسجيل في مسار بعد</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    <a class="button" href="{{ route('parent.children.show', $child) }}" aria-label="عرض تقدم {{ $child->display_name }}">عرض التقدم</a>
                    <a class="inline-flex items-center justify-center gap-2 rounded-full border-2 border-emerald-200 bg-white px-5 py-2.5 text-sm font-black text-slate-800 hover:border-emerald-300 hover:bg-emerald-50" href="{{ route('parent.children.preview', $child) }}" aria-label="معاينة لوحة {{ $child->display_name }}">معاينة لوحة الطفل</a>
                </div>
            </article>
        @empty
            <p class="font-semibold text-slate-600">لا توجد حسابات أطفال مرتبطة بهذا الحساب.</p>
        @endforelse
        @if ($children->count() >= \App\Http\Controllers\Parent\ChildController::MAX_CHILDREN_PER_PARENT)
            <div class="flex flex-col items-center justify-center rounded-3xl border-2 border-dashed border-slate-200 bg-slate-50 p-6 text-center" aria-disabled="true">
                <span class="text-3xl font-black text-slate-400" aria-hidden="true">＋</span>
                <h3 class="mt-2 font-black text-[#0F2A2E]">بلغت حد الأطفال الأقصى</h3>
                <p class="mt-1 text-sm font-semibold text-slate-500">تواصل مع إدارة المنصة إن احتجت أكثر</p>
            </div>
        @else
            <a href="{{ route('parent.children.create') }}" class="flex flex-col items-center justify-center rounded-3xl border-2 border-dashed border-slate-300 bg-white p-6 text-center shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:border-brand-blue hover:bg-teal-50/50">
                <span class="text-3xl font-black text-slate-500" aria-hidden="true">＋</span>
                <h3 class="mt-2 font-black text-[#0F2A2E]">إضافة طفل جديد</h3>
                <p class="mt-1 text-sm font-semibold text-slate-500">أضف طفلًا باسم مستعار وفئته العمرية</p>
            </a>
        @endif
    </div>

    <section class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">ماذا تستطيع أن تفعل من هنا؟</h2>
        <ul class="mt-3 list-disc space-y-2 pr-5 leading-8 text-slate-700">
            <li>مشاهدة تقدم كل طفل ونسبة إنجازه ونتائج اختباراته وأوسمته وآخر نشاط له</li>
            <li>إنشاء حسابات أطفال جدد وإدارتها</li>
            <li>إعادة تعيين كلمة مرور أي طفل، وتعطيل حسابه عند الحاجة (دون حذف تقدمه)</li>
        </ul>
    </section>
@endsection
