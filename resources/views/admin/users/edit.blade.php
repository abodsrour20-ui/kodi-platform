@extends('layouts.admin')

@section('title', 'تعديل حالة المستخدم')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">تعديل حالة حساب {{ $user->name }}</h1>
        <a href="{{ route('admin.users.show', $user) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">→ تفاصيل المستخدم</a>
    </div>

    <form method="POST" action="{{ route('admin.users.update', $user) }}" onsubmit="return document.getElementById('is_active').value !== '0' || {{ $user->is_active ? 'true' : 'false' }} === false || confirm(@js($user->isParent() ? 'تعطيل ولي الأمر سيُخرجه هو وأطفاله من كل الجلسات فورًا. متابعة؟' : 'تعطيل الحساب سيُخرجه من كل الجلسات فورًا. متابعة؟'));" class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        @csrf
        @method('PUT')
        <div class="space-y-5">
            <div>
                <label for="is_active" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">حالة الحساب</label>
                <select id="is_active" name="is_active" required class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500/30">
                    <option value="1" {{ (string) old('is_active', $user->is_active ? '1' : '0') === '1' ? 'selected' : '' }}>مفعّل</option>
                    <option value="0" {{ (string) old('is_active', $user->is_active ? '1' : '0') === '0' ? 'selected' : '' }}>معطّل</option>
                </select>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <button type="submit" class="inline-flex rounded-full bg-teal-700 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800">حفظ</button>
            <a href="{{ route('admin.users.show', $user) }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 px-5 py-2.5 text-sm font-black text-teal-700 transition hover:bg-teal-100">إلغاء</a>
        </div>
    </form>
@endsection
