@extends('layouts.app')

@section('title', 'تقدم الطفل')

@section('content')
    <div class="flex flex-wrap items-center gap-4">
        <img src="{{ $child->avatarUrl() }}" alt="الصورة الرمزية للطفل {{ $child->display_name }}" width="80" height="80" class="h-20 w-20 shrink-0 rounded-3xl border-2 border-teal-100 object-cover" loading="lazy">
        <h1 class="text-3xl font-black text-[#0F2A2E]">تقدم {{ $child->display_name }}</h1>
    </div>
    @if (session('temporary_password'))
        <section class="alert mt-6">
            <h2 class="text-lg font-black">بيانات الدخول المؤقتة</h2>
            <p class="mt-2">اسم المستخدم: {{ session('temporary_username') }}</p>
            <p class="mt-1">كلمة المرور المؤقتة: {{ session('temporary_password') }}</p>
            <p class="mt-1">ستظهر هذه البيانات الآن فقط. يجب على الطفل تغيير كلمة المرور عند أول دخول.</p>
        </section>
    @endif

    <section class="card mt-6">
        <div class="space-y-2 font-semibold text-slate-700">
            <p>الفئة العمرية: {{ $child->age_group }}</p>
            <p>الحساب:
                @if ($child->user->is_active)
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">مفعّل</span>
                @else
                    <span class="rounded-full bg-red-100 px-3 py-1 text-sm font-extrabold text-red-800">معطّل</span>
                @endif
            </p>
        </div>
        <div class="mt-5 flex flex-wrap gap-3">
            <a href="{{ route('parent.children.edit', $child) }}" class="button">تعديل البيانات</a>

            <form method="POST" action="{{ route('parent.children.status', $child) }}" @if ($child->user->is_active) onsubmit="return confirm('هل أنت متأكد من تعطيل حساب الطفل؟ لن يستطيع تسجيل الدخول حتى تعيد تفعيله.');" @endif>
                @csrf
                <input type="hidden" name="_method" value="PATCH">
                <input type="hidden" name="is_active" value="{{ $child->user->is_active ? '0' : '1' }}">
                <button type="submit" class="button" @if ($child->user->is_active) style="background:#DC2626" @endif>{{ $child->user->is_active ? 'تعطيل الحساب' : 'تفعيل الحساب' }}</button>
            </form>

            <form method="POST" action="{{ route('parent.children.reset-password', $child) }}" onsubmit="return confirm('هل أنت متأكد من إعادة تعيين كلمة مرور الطفل؟ ستتوقف كلمة المرور الحالية عن العمل فورًا.');">
                @csrf
                <button type="submit" class="button" style="background:#F59E0B;color:#0F2A2E">إعادة تعيين كلمة المرور</button>
            </form>
        </div>
    </section>

    @if ($enrollment)
        <section class="card">
            <h2 class="text-xl font-black text-[#0F2A2E]">المسار والتقدم</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">المسار الحالي: <span class="font-black text-[#0F2A2E]">{{ $enrollment->pathVersion->pathway->title }}</span></p>
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">الدروس المكتملة: <span class="font-black text-[#0F2A2E]">{{ $completedCount }} من {{ $totalLessons }}</span></p>
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">نسبة التقدم: <span class="font-black text-[#0F2A2E]">{{ $progressPercent }}%</span></p>
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">النقاط: <span class="font-black text-[#0F2A2E]">{{ $enrollment->xp_total }}</span></p>
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">الرتبة: <span class="font-black text-[#0F2A2E]">{{ $enrollment->rank }}</span></p>
                <p class="rounded-2xl border border-[#D9F2EB] bg-[#EAFBF6] px-4 py-3 font-semibold text-slate-700">النجوم: <span class="font-black text-[#0F2A2E]">{{ $stars }}</span></p>
            </div>
            <p class="mt-4 font-semibold text-slate-700">آخر نشاط: {{ \App\Support\KodiText::dateTime($lastActivityAt) ?? 'لا يوجد نشاط مسجل' }}</p>

            <h3 class="mt-6 text-lg font-black text-[#0F2A2E]">الدروس المكتملة</h3>
            <div class="mt-3 space-y-2 font-semibold text-slate-700">
                @forelse ($completedLessons as $progress)
                    <p class="rounded-2xl border border-[#D9F2EB] bg-white px-4 py-3">{{ $progress->lesson->title }} — {{ \App\Support\KodiText::date($progress->completed_at) }}</p>
                @empty
                    <p>لا دروس مكتملة بعد.</p>
                @endforelse
            </div>

            <h3 class="mt-6 text-lg font-black text-[#0F2A2E]">نتائج الاختبارات</h3>
            <div class="mt-3 space-y-2 font-semibold text-slate-700">
                @forelse ($assessmentAttempts as $attempt)
                    <p class="rounded-2xl border border-[#D9F2EB] bg-white px-4 py-3">
                        {{ $attempt->assessment->kind === 'placement' ? 'اختبار تحديد المستوى' : 'اختبار نهاية المستوى' }}:
                        {{ $attempt->score_percent }}%
                        — {{ $attempt->assessment->kind === 'placement' ? 'تحديد مستوى البداية' : (($attempt->is_training ?? false) ? 'محاولة تدريبية بعد الاجتياز' : ($attempt->passed ? 'ناجح' : 'يحتاج إلى المحاولة مجددًا')) }}
                    </p>
                @empty
                    <p>{{ $assessmentAttempts->total() === 0 ? 'لا توجد نتائج اختبارات بعد.' : 'لا نتائج في هذه الصفحة؛ عد إلى الصفحة الأولى من روابط التنقل.' }}</p>
                @endforelse
                @if ($assessmentAttempts instanceof \Illuminate\Contracts\Pagination\Paginator && $assessmentAttempts->hasPages())
                    <div class="pt-2">{{ $assessmentAttempts->links() }}</div>
                @endif
            </div>
        </section>
    @else
        <section class="card">
            <p class="font-semibold text-slate-700">لا يوجد مسار منشور للفئة العمرية الحالية حتى الآن.</p>
            <p class="mt-2 font-semibold text-slate-700">النقاط: 0 — النجوم: 0 — نسبة التقدم: 0%</p>
            <p class="mt-2 font-semibold text-slate-700">آخر نشاط: لا يوجد نشاط مسجل</p>
        </section>
    @endif

    <section class="card">
        <h2 class="text-xl font-black text-[#0F2A2E]">الأوسمة</h2>
        <div class="mt-3 space-y-2 font-semibold text-slate-700">
            @forelse ($badges as $badge)
                <p class="rounded-2xl border border-[#D9F2EB] bg-white px-4 py-3">{{ $badge->name }} — {{ \App\Support\KodiText::date($badge->pivot->earned_at) }}</p>
            @empty
                <p>لم يحصل الطفل على أوسمة بعد.</p>
            @endforelse
        </div>
    </section>

    <p class="mt-6"><a href="{{ route('parent.children.index') }}" class="button">العودة إلى قائمة الأطفال</a></p>
@endsection
