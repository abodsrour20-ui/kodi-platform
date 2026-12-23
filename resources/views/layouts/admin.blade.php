<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'لوحة المدير') | كودي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Motion بدون Vite: ملف CSS عادي يعمل دون `npm run build`. --}}
    <link rel="stylesheet" href="{{ asset('css/kodi-motion.css') }}">
    <style>
        .admin-side-link { display: flex; align-items: center; gap: .6rem; width: 100%; text-align: start; padding: .65rem .9rem; border-radius: 1rem; font-weight: 700; color: #334155; transition: background .15s ease, color .15s ease; }
        .admin-side-link:hover { background: #CCFBF1; color: #0F766E; }
        .admin-side-link.active { background: #0F766E; color: #fff; }
        .admin-side-group { font-size: .75rem; font-weight: 800; color: #64748B; padding: 0 .9rem; margin-top: .9rem; }
        :focus-visible { outline: 3px solid #b45309; outline-offset: 2px; box-shadow: 0 0 0 6px #fbbf24; }
    </style>
    @stack('styles')
</head>
<body class="bg-[#EAFBF6] text-slate-900 antialiased">
    <a href="#main" class="skip-link">تخطَّ إلى المحتوى الرئيسي</a>
    <div class="mx-auto max-w-7xl px-4 py-6 sm:py-10">
        <div class="flex items-start gap-5">
            <div id="adminSidebarBackdrop" class="hidden fixed inset-0 bg-black/30 z-40 lg:hidden" onclick="closeAdminSidebar()"></div>

            <aside id="adminSidebar" class="hidden lg:flex fixed inset-y-0 right-0 z-50 w-72 lg:static lg:z-auto lg:w-64 shrink-0 flex-col bg-white border border-[#D9F2EB] lg:rounded-3xl shadow-[0_2px_12px_rgba(15,42,46,0.07)] p-5 overflow-y-auto" aria-label="قائمة لوحة تحكم المدير">
                <div class="flex items-center justify-between">
                    <div class="flex flex-col items-start">
                        <img src="{{ asset('images/kodi-logo.png') }}" width="240" height="112" alt="كودي" class="h-9 w-auto max-w-[5.5rem] object-contain sm:h-11 sm:max-w-none" loading="lazy">
                        <p class="mt-1 text-sm font-bold text-slate-500">برمج المستقبل بمرح</p>
                    </div>
                    <button onclick="closeAdminSidebar(true)" class="lg:hidden w-11 h-11 inline-flex items-center justify-center rounded-full border border-teal-100 text-teal-700 hover:bg-teal-50" aria-label="إغلاق القائمة">
                        <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="mt-5">
                    <input type="search" id="adminMenuSearch" placeholder="بحث سريع في القائمة..." aria-label="بحث سريع في القائمة" class="w-full bg-[#EAFBF6] border border-[#D9F2EB] rounded-full px-4 py-2.5 text-sm font-semibold placeholder:text-slate-600 focus:outline-none focus:ring-2 focus:ring-teal-700">
                    <p id="adminMenuNoResults" role="status" hidden class="mt-2 px-2 text-sm font-bold text-slate-500">لا نتائج مطابقة في القائمة.</p>
                </div>

                <nav class="mt-4 flex flex-col gap-1" aria-label="روابط لوحة المدير">
                    <a href="{{ route('admin.dashboard') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h7v7H4zM13 4h7v4h-7zM13 11h7v9h-7zM4 14h7v6H4z"/></svg>
                        لوحة التحكم الرئيسية
                    </a>

                    <p class="admin-side-group">إدارة المحتوى التعليمي</p>
                    <a href="{{ route('admin.pathways.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.pathways.*') ? 'active' : '' }}" @if(request()->routeIs('admin.pathways.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5A2.5 2.5 0 006.5 22H20V2H6.5A2.5 2.5 0 004 4.5v15z"/></svg>
                        المسارات والإصدارات
                        <span class="ms-auto bg-teal-700 text-white text-xs font-extrabold px-2 py-0.5 rounded-full">{{ \App\Models\Pathway::count() }}</span>
                    </a>
                    <a href="{{ route('admin.levels.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.levels.*') ? 'active' : '' }}" @if(request()->routeIs('admin.levels.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                        المستويات
                    </a>
                    <a href="{{ route('admin.lessons.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.lessons.*') ? 'active' : '' }}" @if(request()->routeIs('admin.lessons.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 9l-4 3 4 3M16 9l4 3-4 3M13 5l-2 14"/></svg>
                        الدروس والتحديات
                    </a>
                    <a href="{{ route('admin.challenges.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.challenges.*') ? 'active' : '' }}" @if(request()->routeIs('admin.challenges.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M12 3l7 3v5c0 5-3.5 8-7 9-3.5-1-7-4-7-9V6l7-3z"/></svg>
                        التحديات
                    </a>
                    <a href="{{ route('admin.quizzes.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.quizzes.*') ? 'active' : '' }}" @if(request()->routeIs('admin.quizzes.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M12 3l7 3v5c0 5-3.5 8-7 9-3.5-1-7-4-7-9V6l7-3z"/></svg>
                        الاختبارات والتقييم
                    </a>

                    <p class="admin-side-group">المستخدمون والتحفيز</p>
                    <a href="{{ route('admin.users.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9.5 11a4 4 0 100-8 4 4 0 000 8zM22 21v-2a4 4 0 00-3-3.87M15.5 3.13a4 4 0 010 7.75"/></svg>
                        أولياء الأمور والأطفال
                    </a>
                    <a href="{{ route('admin.reports.index') }}" onclick="closeAdminSidebar()" class="admin-side-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" @if(request()->routeIs('admin.reports.*')) aria-current="page" @endif>
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 3v18h18M7 14l4-4 3 3 5-6"/></svg>
                        التقارير والإحصائيات
                    </a>

                    <p class="admin-side-group">المنصة</p>
                    <a href="{{ route('password.change') }}" onclick="closeAdminSidebar()" class="admin-side-link">
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        تغيير كلمة المرور
                    </a>
                    <a href="{{ route('home', ['preview' => 1]) }}" class="admin-side-link">
                        <svg aria-hidden="true" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10"/></svg>
                        معاينة المنصة
                    </a>
                </nav>
            </aside>

            <div class="flex-1 min-w-0">
                <div class="bg-white rounded-3xl border border-[#D9F2EB] shadow-[0_2px_12px_rgba(15,42,46,0.07)] px-3 py-3 flex flex-wrap items-center gap-2 sm:px-4 sm:gap-3">
                    <button id="adminMenuButton" onclick="toggleAdminSidebar()" class="lg:hidden w-11 h-11 inline-flex items-center justify-center rounded-full border border-teal-100 text-teal-700 hover:bg-teal-50" aria-label="فتح قائمة لوحة المدير" aria-expanded="false" aria-controls="adminSidebar">
                        <svg aria-hidden="true" class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div class="flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-full bg-teal-700 text-white font-black flex items-center justify-center text-lg">{{ mb_substr(auth()->user()->name ?? 'م', 0, 1) }}</span>
                        <span class="max-w-[8rem] truncate font-extrabold text-[#0F2A2E] sm:max-w-none">{{ auth()->user()->name ?? 'المدير' }}</span>
                    </div>
                    <a href="{{ route('home', ['preview' => 1]) }}" class="inline-flex min-h-11 items-center font-bold text-teal-700 hover:text-teal-800 text-sm sm:text-base">معاينة المنصة</a>
                    <a href="{{ route('public.pathways') }}" class="inline-flex min-h-11 items-center font-bold text-teal-700 hover:text-teal-800 text-sm sm:text-base">المسارات التعليمية</a>
                    @include('partials.notification-bell')
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="w-11 h-11 inline-flex items-center justify-center rounded-full text-slate-500 hover:bg-red-50 hover:text-red-600 transition" aria-label="تسجيل الخروج" title="تسجيل الخروج">
                            <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4-4-4M21 12H9M13 21H5a2 2 0 01-2-2V5a2 2 0 012-2h8"/></svg>
                        </button>
                    </form>
                </div>

                @if (session('status'))
                    <div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="mt-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-800" role="alert">
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div data-error-summary class="mt-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-4 text-sm text-red-800" role="alert">
                        <ul class="list-disc space-y-1 pr-5">
                            @foreach (array_unique($errors->all()) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <main id="main" tabindex="-1" class="mt-6">
                    @yield('content')
                </main>

                <p class="mt-8 pt-5 border-t border-[#D9F2EB] text-center text-sm font-semibold text-slate-600">جميع الحقوق محفوظة © 2026 • مشروع م.عبدالله سرور &amp; م.أحمد هاشم</p>
            </div>
        </div>
    </div>

    <script>
        function setAdminSidebar(open, refocus) {
            var sb = document.getElementById('adminSidebar');
            var bd = document.getElementById('adminSidebarBackdrop');
            var btn = document.getElementById('adminMenuButton');
            if (!sb) return;
            sb.classList.toggle('hidden', !open);
            sb.classList.toggle('flex', open);
            if (bd) bd.classList.toggle('hidden', !open);
            if (btn) { btn.setAttribute('aria-expanded', String(open)); btn.setAttribute('aria-label', open ? 'إغلاق قائمة لوحة المدير' : 'فتح قائمة لوحة المدير'); }
            if (refocus && btn) btn.focus();
        }
        function toggleAdminSidebar() {
            var sb = document.getElementById('adminSidebar');
            if (!sb) return;
            setAdminSidebar(sb.classList.contains('hidden'), false);
        }
        function closeAdminSidebar(refocus) {
            if (window.innerWidth < 1024) {
                setAdminSidebar(false, !!refocus);
            }
        }
        document.addEventListener('keydown', function (event) {
            var sb = document.getElementById('adminSidebar');
            if (event.key === 'Escape' && sb && !sb.classList.contains('hidden')) closeAdminSidebar(true);
        });
        (function () {
            var search = document.getElementById('adminMenuSearch');
            if (search) {
                search.addEventListener('input', function () {
                    var q = search.value.trim();
                    var anyVisible = false;
                    document.querySelectorAll('#adminSidebar .admin-side-link').forEach(function (link) {
                        var show = !q || link.textContent.indexOf(q) !== -1;
                        link.style.display = show ? '' : 'none';
                        if (show) anyVisible = true;
                    });
                    // إخفاء عناوين المجموعات التي لا روابط ظاهرة تحتها.
                    document.querySelectorAll('#adminSidebar .admin-side-group').forEach(function (group) {
                        var el = group.nextElementSibling;
                        var hasVisible = false;
                        while (el && !el.classList.contains('admin-side-group')) {
                            if (el.classList.contains('admin-side-link') && el.style.display !== 'none') hasVisible = true;
                            el = el.nextElementSibling;
                        }
                        group.style.display = hasVisible ? '' : 'none';
                    });
                    var noResults = document.getElementById('adminMenuNoResults');
                    if (noResults) noResults.hidden = anyVisible;
                });
            }
        })();
    </script>
    {{-- Motion بدون Vite: ملف JS عادي يعمل دون `npm run build`. --}}
    <script src="{{ asset('js/kodi-motion.js') }}" defer></script>
    @stack('scripts')
    <script>
        // منع الإرسال المزدوج: تعطيل زر الإرسال بعد أول إرسال فعلي
        // (لا عند إلغاء نافذة التأكيد) حتى لا تتكرر العمليات بنقرة مزدوجة.
        // رجوع bfcache: إعادة تفعيل أزرار الإرسال ومسح حارس التكرار.
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('form[data-submitted]').forEach(function (form) {
                delete form.dataset.submitted;
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
                    btn.disabled = false;
                });
            });
        });
        document.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            var form = event.target;
            // زر تنزيل (تصدير CSV) لا يغادر الصفحة: تعطيله يجمّد
            // النموذج حتى تحديث يدوي، وحد المعدل يمنع النقر المزدوج.
            if (event.submitter && event.submitter.hasAttribute('data-no-transition')) return;
            if (form.dataset.submitted) { event.preventDefault(); return; }
            form.dataset.submitted = '1';
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
                btn.disabled = true;
            });
        });
    </script>
    @include('partials.form-errors')
</body>
</html>
