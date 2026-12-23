@extends('layouts.app')

@section('title', 'حسابات أطفالي')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">حسابات أطفالي</h1>
        <div class="flex flex-wrap gap-3">
            @if ($childrenLimitReached ?? false)
                <span class="inline-flex min-h-11 items-center rounded-full bg-slate-100 px-5 py-2.5 text-sm font-black text-slate-600" aria-disabled="true">بلغت حد الأطفال الأقصى</span>
            @else
                <a href="{{ route('parent.children.create') }}" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">إضافة حساب طفل</a>
            @endif
            <a href="{{ route('parent.dashboard') }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">لوحة ولي الأمر</a>
        </div>
    </div>

    @forelse ($children as $child)
        <section class="card mt-6">
            <div class="flex items-center gap-3">
                <img src="{{ $child->avatarUrl() }}" alt="الصورة الرمزية للطفل {{ $child->display_name }}" width="64" height="64" class="h-16 w-16 shrink-0 rounded-2xl border-2 border-teal-100 object-cover" loading="lazy">
                <h2 class="text-xl font-black text-[#0F2A2E]">{{ $child->display_name }}</h2>
            </div>
            <div class="mt-4 space-y-2 font-semibold text-slate-700">
                <p>اسم المستخدم: {{ $child->user->username }}</p>
                <p>الفئة العمرية: {{ $child->age_group }}</p>
                <p>حالة الحساب:
                    @if ($child->user->is_active)
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">مفعّل</span>
                    @else
                        <span class="rounded-full bg-red-100 px-3 py-1 text-sm font-extrabold text-red-800">معطّل</span>
                    @endif
                </p>
            </div>
            <p class="mt-5">
                <a href="{{ route('parent.children.show', $child) }}" class="button">عرض التقدم</a>
            </p>
        </section>
    @empty
        <div class="card mt-6">
            <p class="text-center text-lg font-black text-slate-700">لا توجد حسابات أطفال بعد.</p>
        </div>
    @endforelse
@endsection
