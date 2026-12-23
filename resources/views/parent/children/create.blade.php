@extends('layouts.app')

@section('title', 'إضافة حساب طفل')

@section('content')
    <h1 class="text-3xl font-black text-[#0F2A2E]">إضافة حساب طفل</h1>
    @if ($childrenLimitReached ?? false)
        <section class="alert mt-6">
            <p class="font-black">وصلت إلى الحد الأقصى لعدد الأطفال في حسابك ({{ $maxChildren ?? 20 }}).</p>
            <p class="mt-2">لا يمكن إضافة حساب طفل جديد الآن؛ تواصل مع إدارة المنصة إن احتجت أكثر.</p>
            <a href="{{ route('parent.children.index') }}" class="button mt-4">العودة إلى حسابات أطفالي</a>
        </section>
    @else
    <form method="POST" enctype="multipart/form-data" action="{{ route('parent.children.store') }}" class="card mt-6">
        @csrf
        <input type="hidden" name="form_token" value="{{ $formToken ?? '' }}">
        <div class="space-y-5">
            <div>
                <label for="display_name" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">اسم الطفل</label>
                <input id="display_name" name="display_name" value="{{ old('display_name') }}" required class="kody-input">
            </div>
            <div>
                <label for="age_group" class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الفئة العمرية</label>
                <select id="age_group" name="age_group" required class="kody-input">
                    @foreach ($ageGroups as $ageGroup)
                        <option value="{{ $ageGroup }}" {{ old('age_group', $bookingAgeGroup ?? null) === $ageGroup ? 'selected' : '' }}>{{ $ageGroup }}</option>
                    @endforeach
                </select>
                @if (! empty($bookingAgeGroup))
                    <small class="muted mt-1 block text-sm font-semibold">اخترنا فئة طفلك العمرية من نموذج الحجز؛ يمكنك تغييرها إن لزم.</small>
                @endif
            </div>
            <fieldset>
                <legend class="mb-1 block text-sm font-extrabold text-[#0F2A2E]">الصورة الرمزية الجاهزة</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (\App\Models\Child::PRESET_AVATARS as $preset)
                        <label class="cursor-pointer rounded-2xl border-2 border-slate-200 bg-white p-2 text-center transition has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-600/40">
                            <input type="radio" name="avatar" value="{{ $preset }}" class="sr-only" @checked(old('avatar', 'avatar-1.png') === $preset)>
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
            <button type="submit" class="button">إنشاء الحساب</button>
        </div>
    </form>
    @endif
@endsection
