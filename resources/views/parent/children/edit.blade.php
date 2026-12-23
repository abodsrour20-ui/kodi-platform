@extends('layouts.app')

@section('title', 'تعديل بيانات الطفل')

@section('content')
    <h1 class="text-3xl font-black text-[#0F2A2E]">تعديل بيانات {{ $child->display_name }}</h1>
    <form method="POST" enctype="multipart/form-data" action="{{ route('parent.children.update', $child) }}" class="card mt-6">
        @csrf
        <input type="hidden" name="_method" value="PUT">
        <div class="space-y-5">
            <div>
                <label for="display_name" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">اسم الطفل</label>
                <input id="display_name" name="display_name" value="{{ old('display_name', $child->display_name) }}" required class="kody-input">
            </div>
            <div>
                <label for="age_group" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الفئة العمرية</label>
                <select id="age_group" name="age_group" required class="kody-input">
                    @foreach ($ageGroups as $ageGroup)
                        <option value="{{ $ageGroup }}" {{ old('age_group', $child->age_group) === $ageGroup ? 'selected' : '' }}>{{ $ageGroup }}</option>
                    @endforeach
                </select>
                <small class="muted mt-1 block text-sm font-semibold">تغيير الفئة لا ينقل الطفل تلقائيًا من تسجيله التعليمي الحالي.</small>
            </div>
            <div>
                <span class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الصورة الرمزية الحالية</span>
                <img src="{{ $child->avatarUrl() }}" alt="الصورة الرمزية الحالية للطفل {{ $child->display_name }}" width="80" height="80" class="h-20 w-20 rounded-3xl border-2 border-teal-100 object-cover" loading="lazy">
            </div>
            <fieldset>
                <legend class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">أو اختر صورة جاهزة</legend>
                <div class="flex flex-wrap gap-3">
                    <label class="cursor-pointer rounded-2xl border-2 border-slate-200 bg-white p-2 text-center transition has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-600/40">
                        <input type="radio" name="avatar" value="" class="sr-only" @checked(! in_array(old('avatar'), \App\Models\Child::PRESET_AVATARS, true))>
                        <img src="{{ $child->avatarUrl() }}" alt="" width="64" height="64" class="h-16 w-16 rounded-2xl object-cover" loading="lazy">
                        <span class="mt-1 block text-xs font-extrabold text-slate-700">إبقاء الحالية</span>
                    </label>
                    @foreach (\App\Models\Child::PRESET_AVATARS as $preset)
                        <label class="cursor-pointer rounded-2xl border-2 border-slate-200 bg-white p-2 text-center transition has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-600/40">
                            <input type="radio" name="avatar" value="{{ $preset }}" class="sr-only" @checked(old('avatar') === $preset)>
                            <img src="{{ asset('images/'.$preset) }}" alt="" width="64" height="64" class="h-16 w-16 rounded-2xl object-cover" loading="lazy">
                            <span class="mt-1 block text-xs font-extrabold text-slate-700">صورة جاهزة {{ $loop->iteration }}</span>
                        </label>
                    @endforeach
                </div>
                @error('avatar')<p id="avatar-error" data-field-error="avatar" class="mt-1 text-sm font-bold text-red-600">{{ $message }}</p>@enderror
            </fieldset>
            <div>
                <label for="avatar_file" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">أو ارفع صورة (JPEG/PNG/WebP، حتى 2MB)</label>
                <input id="avatar_file" name="avatar_file" @error('avatar_file') aria-invalid="true" aria-describedby="avatar_file-error" @enderror type="file" accept=".jpg,.jpeg,.png,.webp" class="kody-input">
                <p class="mt-1 text-xs font-bold text-slate-500">إن ظهر خطأ في النموذج وأعدت الإرسال، اختر الصورة مجددًا لأن المتصفح لا يحتفظ بالملف.</p>
                @error('avatar_file')<p id="avatar_file-error" data-field-error="avatar_file" class="mt-1 text-sm font-bold text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="mt-6">
            <button type="submit" class="button">حفظ التعديلات</button>
        </div>
    </form>
@endsection
