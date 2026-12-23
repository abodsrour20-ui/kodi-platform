@extends('layouts.admin')

@section('title', 'تفاصيل المستخدم')

@section('content')
    <p><a href="{{ route('admin.users.index') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ المستخدمون</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">{{ $user->name }}</h1>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <dl>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">الدور</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($user->role === 'parent')
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-sm font-extrabold text-teal-700 ring-1 ring-teal-100">ولي أمر</span>
                    @else
                        <span class="rounded-full bg-sky-50 px-3 py-1 text-sm font-extrabold text-sky-700 ring-1 ring-sky-100">طفل</span>
                    @endif
                </dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">البريد الإلكتروني</dt>
                <dd class="font-semibold text-slate-700" dir="ltr">{{ $user->email ?: 'غير مسجل' }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">اسم المستخدم</dt>
                <dd class="font-semibold text-slate-700" dir="ltr">{{ $user->username ?: 'غير متاح' }}</dd>
            </div>
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-[#D9F2EB] py-3 first:pt-0 last:border-b-0 last:pb-0">
                <dt class="font-extrabold text-[#0F2A2E]">حالة الحساب</dt>
                <dd class="font-semibold text-slate-700">
                    @if ($user->is_active)
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">مفعّل</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">معطّل</span>
                    @endif
                </dd>
            </div>
        </dl>
        <div class="mt-6">
            <a href="{{ route('admin.users.edit', $user) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">تعديل حالة الحساب</a>
        </div>
    </div>

    @if ($user->isChild() && $user->childProfile?->parent)
        <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
            <h2 class="text-xl font-black text-[#0F2A2E]">ولي الأمر</h2>
            <p class="mt-3 font-semibold text-slate-700">{{ $user->childProfile->parent->name }} —
                @if ($user->childProfile->parent->is_active)
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">مفعّل</span>
                @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">معطّل</span>
                    <span class="mt-2 block font-bold text-amber-700">حساب ولي الأمر معطّل، فلا يستطيع الطفل تسجيل الدخول حتى يُفعَّل حساب ولي أمره أيضًا.</span>
                @endif
            </p>
        </div>
    @endif

    @if ($user->isParent())
        <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
            <h2 class="text-xl font-black text-[#0F2A2E]">الأطفال المرتبطون</h2>
            @if ($user->children->isEmpty())
                <p class="mt-3 font-semibold text-slate-500">لا يوجد أطفال مرتبطون بهذا الحساب.</p>
            @else
                <div class="mt-4 space-y-3">
                    @foreach ($user->children as $child)
                        <p class="font-semibold text-slate-700">{{ $child->display_name }}</p>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
@endsection
