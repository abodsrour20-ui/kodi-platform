@extends('layouts.admin')

@section('title', 'إدارة المستخدمين')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E]">إدارة أولياء الأمور والأطفال</h1>
    </div>


    @if (session('success'))<p class="mt-4 rounded-2xl bg-emerald-50 px-4 py-3 font-bold text-emerald-800">{{ session('success') }}</p>@endif
    @error('file')<p id="file-error" data-field-error="file" class="mt-4 rounded-2xl bg-rose-50 px-4 py-3 font-bold text-rose-700" role="alert">{{ $message }}</p>@enderror

    <form id="users-filter-form" method="GET" class="mt-6 flex flex-wrap items-center gap-3">
        <label for="users-search" class="sr-only">بحث بالاسم أو البريد أو اسم المستخدم</label>
        <input id="users-search" name="search" maxlength="100" value="{{ $filter->search }}" placeholder="بحث بالاسم أو البريد أو اسم المستخدم" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-semibold">
        <label for="users-role" class="sr-only">الدور</label>
        <select id="users-role" name="role" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-bold">
            <option value="">كل الأدوار</option>
            <option value="parent" @selected(request('role') === 'parent')>أولياء الأمور</option>
            <option value="child" @selected(request('role') === 'child')>الأطفال</option>
        </select>
        <label for="users-status" class="sr-only">حالة الحساب</label>
        <select id="users-status" name="is_active" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-bold">
            <option value="">كل الحالات</option>
            <option value="1" @selected(request('is_active') === '1')>مفعّل</option>
            <option value="0" @selected(request('is_active') === '0')>معطّل</option>
        </select>
        <label for="users-date-from" class="font-bold text-slate-600">التسجيل من</label>
        <input id="users-date-from" type="date" name="date_from" value="{{ $filter->dateFrom }}" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-semibold">
        <label for="users-date-to" class="font-bold text-slate-600">إلى</label>
        <input id="users-date-to" type="date" name="date_to" value="{{ $filter->dateTo }}" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-semibold">
        <label for="users-sort" class="sr-only">الفرز والترتيب</label>
        <select id="users-sort" name="sort" class="rounded-full border border-[#D9F2EB] bg-white px-4 py-2 font-bold">
            <option value="">الترتيب الافتراضي</option>
            <option value="newest" @selected($filter->sort === 'newest')>الأحدث تسجيلًا</option>
            <option value="oldest" @selected($filter->sort === 'oldest')>الأقدم تسجيلًا</option>
            <option value="name_asc" @selected($filter->sort === 'name_asc')>الأبجدي (أ - ي)</option>
            <option value="name_desc" @selected($filter->sort === 'name_desc')>الأبجدي العكسي (ي - أ)</option>
            <option value="id_desc" @selected($filter->sort === 'id_desc')>الأعلى رقمًا</option>
            <option value="id_asc" @selected($filter->sort === 'id_asc')>الأقل رقمًا</option>
        </select>
        <button class="rounded-full bg-teal-700 px-5 py-2 font-black text-white">فلترة</button>
        <a href="{{ route('admin.users.index') }}" class="rounded-full border border-[#D9F2EB] bg-white px-5 py-2 font-black text-slate-600">إعادة تعيين</a>
        <button type="submit" formaction="{{ route('admin.users.export') }}" data-no-transition class="rounded-full bg-[#0F2A2E] px-5 py-2 font-black text-white">تصدير البيانات إلى CSV</button>
    </form>

    <form method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-3 rounded-3xl border border-[#D9F2EB] bg-white p-4">
        @csrf
        <label for="users-import-file" class="font-black text-[#0F2A2E]">استيراد أولياء أمور (CSV أو Excel xlsx بالعناوين: name, email, password — حتى 1000 صف، وكلمة المرور تُقصّ مسافاتها الطرفية)</label>
        <input id="users-import-file" type="file" name="file" accept=".csv,.xlsx" required class="min-w-0 max-w-full font-semibold" @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
        <button class="rounded-full bg-amber-500 px-5 py-2 font-black text-[#0F2A2E]">استيراد</button>
        <p class="w-full text-xs font-bold text-slate-500">إن ظهر خطأ وأعدت الإرسال، اختر الملف مجددًا لأن المتصفح لا يحتفظ به.</p>
    </form>

    <div id="users-results" aria-live="polite">
        @include('admin.users._results')
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('users-filter-form');
    var results = document.getElementById('users-results');
    if (!form || !results || !window.fetch) return; // تدهور رشيق: النموذج العادي يعمل وحده
    var timer = null, controller = null;

    function load(url) {
        if (controller) controller.abort();
        controller = ('AbortController' in window) ? new AbortController() : null;
        fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, signal: controller ? controller.signal : undefined})
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                results.innerHTML = html;
                history.replaceState(null, '', url); // الفلاتر تبقى في الرابط
            })
            .catch(function () { /* فشل الشبكة: تبقى النتائج الحالية وزر الفلترة يعمل */ });
    }
    function currentUrl() {
        var params = new URLSearchParams(new FormData(form));
        [...params.keys()].forEach(function (k) { if (!params.get(k)) params.delete(k); });
        var qs = params.toString();
        return location.pathname + (qs ? '?' + qs : '');
    }
    // بحث نصي: Debounce 300ms حتى لا يُرسل طلب مع كل حرف
    document.getElementById('users-search').addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { load(currentUrl()); }, 300);
    });
    // القوائم والتواريخ: تحديث فوري عند التغيير
    ['users-role', 'users-status', 'users-date-from', 'users-date-to', 'users-sort'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', function () { load(currentUrl()); });
    });
    // روابط الترقيم داخل النتائج: AJAX أيضًا، والفلاتر محفوظة في الرابط نفسه
    results.addEventListener('click', function (e) {
        var link = e.target.closest('a[href*="page="]');
        if (!link) return;
        e.preventDefault();
        load(link.href);
    });
})();
</script>
@endpush
