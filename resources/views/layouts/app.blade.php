<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'منصة تعليم البرمجة للأطفال') | كودي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Motion بدون Vite: ملف CSS عادي يعمل دون `npm run build`. --}}
    <link rel="stylesheet" href="{{ asset('css/kodi-motion.css') }}">
    <style>
        /* روابط التنقل في التصميم المعتمد: تحويم قوي + حبّة نشطة ممتلئة. */
        .nav-link { position: relative; transition: background .2s ease, color .2s ease, transform .2s ease, font-weight .2s ease; }
        .nav-link.active-link { background: #0F766E !important; color: #fff !important; font-weight: 800; }
        .nav-link:hover { background: #CCFBF1 !important; color: #0F766E !important; font-weight: 800; transform: translateY(-1px); }
        .nav-link.active-link:hover { background: #115E59 !important; color: #fff !important; }
        :focus-visible { outline: 3px solid #b45309; outline-offset: 2px; box-shadow: 0 0 0 6px #fbbf24; }
    </style>
    @stack('styles')
</head>
<body class="bg-[#EAFBF6] text-slate-900 antialiased">
    <a href="#main" class="skip-link">تخطَّ إلى المحتوى الرئيسي</a>
    <div class="flex min-h-screen flex-col">
        <header class="sticky top-0 z-40 border-b border-[#D9F2EB] bg-white/90 backdrop-blur-md shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <div class="mx-auto flex h-[4.5rem] max-w-7xl items-center justify-between gap-2 px-3 sm:gap-3 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="shrink-0 rounded-2xl p-1 transition hover:scale-[1.03]" aria-label="كودي — الصفحة الرئيسية">
                    <img src="{{ asset('images/kodi-logo.png') }}" width="240" height="112" alt="كودي" class="h-9 w-auto max-w-[5.5rem] object-contain sm:h-11 sm:max-w-none" loading="lazy">
                </a>

                <nav aria-label="التنقل الرئيسي" class="relative hidden items-center gap-1 rounded-full border border-[#D9F2EB] bg-white/80 px-1.5 py-1.5 text-[15px] font-semibold text-slate-600 shadow-[0_4px_24px_rgba(13,148,136,0.14)] lg:flex">
                    <a href="{{ route('home') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('home') ? 'active-link' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>الرئيسية</a>
                    @if (auth()->check() && auth()->user()->isChild())
                        {{-- الطفل يبقى داخل لوحته: المسارات قسم فيها، لا صفحة عامة. --}}
                        <a href="{{ route('learn.dashboard') }}#pathways" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800">المسارات التعليمية</a>
                    @else
                        <a href="{{ route('public.pathways') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.pathways') ? 'active-link' : '' }}" @if(request()->routeIs('public.pathways')) aria-current="page" @endif>المسارات التعليمية</a>
                    @endif
                    <a href="{{ route('public.how-it-works') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.how-it-works') ? 'active-link' : '' }}" @if(request()->routeIs('public.how-it-works')) aria-current="page" @endif>كيف نتعلم</a>
                    @guest
                        <a href="{{ route('login') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('login') ? 'active-link' : '' }}" @if(request()->routeIs('login')) aria-current="page" @endif>تسجيل الدخول</a>
                    @else
                        @if (Auth::user()->role === 'admin')
                            <a href="{{ route('admin.dashboard') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('admin.*') ? 'active-link' : '' }}" @if(request()->routeIs('admin.*')) aria-current="page" @endif>لوحة المدير</a>
                        @elseif (Auth::user()->role === 'parent')
                            <a href="{{ route('parent.dashboard') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('parent.*') ? 'active-link' : '' }}" @if(request()->routeIs('parent.*')) aria-current="page" @endif>لوحة ولي الأمر</a>
                        @else
                            <a href="{{ route('learn.dashboard') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('learn.*') ? 'active-link' : '' }}" @if(request()->routeIs('learn.*')) aria-current="page" @endif>لوحتي</a>
                        @endif
                    @endguest
                </nav>

                <div class="flex shrink-0 items-center gap-1.5 sm:gap-3">
                    @guest
                        <a href="{{ route('login') }}" class="hidden rounded-full border border-teal-100 bg-teal-50 px-4 py-2 text-sm font-bold text-teal-700 transition hover:bg-teal-100 sm:inline-flex" @if(request()->routeIs('login')) aria-current="page" @endif>دخول</a>
                        <a href="{{ route('parent.register') }}" class="inline-flex rounded-full bg-teal-700 px-4 py-2 text-sm font-bold text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-800" @if(request()->routeIs('parent.register')) aria-current="page" @endif>ابدأ التعلم</a>
                    @else
                        <a href="{{ route('password.change') }}" class="hidden rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 xl:inline-flex" @if(request()->routeIs('password.change')) aria-current="page" @endif>تغيير كلمة المرور</a>
                        @unless (auth()->user()->must_change_password) @include('partials.notification-bell') @endunless
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="hidden rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 min-[480px]:inline-flex">تسجيل الخروج</button>
                        </form>
                    @endguest
                    <button type="button" id="app-menu-button" class="inline-flex h-11 w-11 items-center justify-center rounded-full border border-teal-100 text-teal-700 hover:bg-teal-50 lg:hidden" aria-expanded="false" aria-controls="app-mobile-menu" aria-label="فتح القائمة">
                        <svg id="app-menu-icon-open" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"></line><line x1="4" y1="12" x2="20" y2="12"></line><line x1="4" y1="17" x2="20" y2="17"></line></svg>
                        <svg id="app-menu-icon-close" class="hidden" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>
            </div>

            <div id="app-mobile-menu" class="hidden border-t border-[#D9F2EB] bg-white px-4 py-3 lg:hidden">
                <nav aria-label="قائمة الجوال" class="flex flex-col gap-1 font-semibold text-slate-700">
                @auth
                <a href="{{ route('password.change') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50" @if(request()->routeIs('password.change')) aria-current="page" @endif>تغيير كلمة المرور</a>
                <form method="POST" action="{{ route('logout') }}" class="min-[480px]:hidden">
                    @csrf
                    <button type="submit" class="w-full rounded-full px-3 py-3 text-start font-bold text-red-600 hover:bg-red-50 hover:text-red-700">تسجيل الخروج</button>
                </form>
                @endauth
                    <a href="{{ route('home') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('home') ? 'active-link' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>الرئيسية</a>
                    @if (auth()->check() && auth()->user()->isChild())
                        <a href="{{ route('learn.dashboard') }}#pathways" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800">المسارات التعليمية</a>
                    @else
                        <a href="{{ route('public.pathways') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.pathways') ? 'active-link' : '' }}" @if(request()->routeIs('public.pathways')) aria-current="page" @endif>المسارات التعليمية</a>
                    @endif
                    <a href="{{ route('public.how-it-works') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.how-it-works') ? 'active-link' : '' }}" @if(request()->routeIs('public.how-it-works')) aria-current="page" @endif>كيف نتعلم</a>
                    @guest
                        <a href="{{ route('login') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50" @if(request()->routeIs('login')) aria-current="page" @endif>تسجيل الدخول</a>
                    @else
                        @if (Auth::user()->role === 'admin')
                            <a href="{{ route('admin.dashboard') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50 {{ request()->routeIs('admin.*') ? 'active-link' : '' }}"  @if(request()->routeIs('admin.*')) aria-current="page" @endif>لوحة المدير</a>
                        @elseif (Auth::user()->role === 'parent')
                            <a href="{{ route('parent.dashboard') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50 {{ request()->routeIs('parent.*') ? 'active-link' : '' }}"  @if(request()->routeIs('parent.*')) aria-current="page" @endif>لوحة ولي الأمر</a>
                        @else
                            <a href="{{ route('learn.dashboard') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50 {{ request()->routeIs('learn.*') ? 'active-link' : '' }}"  @if(request()->routeIs('learn.*')) aria-current="page" @endif>لوحتي</a>
                        @endif
                    @endguest
                </nav>
            </div>
        </header>

        <main id="main" tabindex="-1" class="mx-auto max-w-7xl flex-1 px-4 pb-16 pt-8 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div data-error-summary class="mb-6 rounded-2xl border border-red-200 bg-red-50 px-4 py-4 text-sm text-red-800" role="alert">
                    <ul class="list-disc space-y-1 pr-5">
                        @foreach (array_unique($errors->all()) as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="border-t border-[#D9F2EB] bg-white">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 py-5 text-xs font-bold text-slate-500 sm:flex-row sm:px-6 lg:px-8">
                <p>جميع الحقوق محفوظة © 2026 • مشروع م.عبدالله سرور &amp; م.أحمد هاشم</p>
                <p>مشروع تخرج — دبلوم برمجة وتطوير الويب</p>
            </div>
        </footer>
    </div>

    <script>
        (function () {
            var button = document.getElementById('app-menu-button');
            var menu = document.getElementById('app-mobile-menu');
            var iconOpen = document.getElementById('app-menu-icon-open');
            var iconClose = document.getElementById('app-menu-icon-close');
            if (button && menu) {
                button.addEventListener('click', function () {
                    var isOpen = !menu.classList.contains('hidden');
                    menu.classList.toggle('hidden');
                    iconOpen.classList.toggle('hidden', !isOpen);
                    iconClose.classList.toggle('hidden', isOpen);
                    button.setAttribute('aria-expanded', String(!isOpen));
                    button.setAttribute('aria-label', isOpen ? 'فتح القائمة' : 'إغلاق القائمة');
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && !menu.classList.contains('hidden')) {
                        menu.classList.add('hidden');
                        iconOpen.classList.remove('hidden');
                        iconClose.classList.add('hidden');
                        button.setAttribute('aria-expanded', 'false');
                        button.setAttribute('aria-label', 'فتح القائمة');
                        button.focus();
                    }
                });
                menu.querySelectorAll('a').forEach(function (link) {
                    link.addEventListener('click', function () {
                        menu.classList.add('hidden');
                        iconOpen.classList.remove('hidden');
                        iconClose.classList.add('hidden');
                        button.setAttribute('aria-expanded', 'false');
                        button.setAttribute('aria-label', 'فتح القائمة');
                    });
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
