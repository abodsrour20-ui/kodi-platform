<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <meta name="description" content="كودي — منصة عربية تفاعلية لتعليم البرمجة للأطفال من 7 إلى 15 سنة: مسارات حسب العمر، اختبار تحديد مستوى، دروس فيديو وتحديات ونقاط وأوسمة.">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="كودي">
    <meta property="og:title" content="كودي | منصة تعليم البرمجة للأطفال">
    <meta property="og:description" content="منصة عربية تفاعلية لتعليم البرمجة للأطفال من 7 إلى 15 سنة.">
    <meta property="og:image" content="{{ asset('images/kodi-logo.png') }}">
    <title>@yield('title', 'منصة تعليم البرمجة للأطفال') | كودي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    {{-- الأنماط من بناء Vite المحلي فقط (بلا CDN خارجي): كل الكلاسات
         — ومنها ألوان brand وكلاسات الظل — في resources/css/app.css. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Motion بدون Vite: ملف CSS عادي يعمل دون `npm run build`. --}}
    <link rel="stylesheet" href="{{ asset('css/kodi-motion.css') }}">
    <style>
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            background:
                radial-gradient(circle at top, rgba(13, 148, 136, 0.08), transparent 32%),
                linear-gradient(180deg, #EAFBF6 0%, #F8FBFF 100%);
        }
        .kody-card {
            background: rgba(255, 255, 255, 0.9);
            border: 1px solid #D9F2EB;
            box-shadow: 0 2px 12px rgba(15, 42, 46, 0.07);
        }
        .kody-btn { transition: transform .2s ease, box-shadow .2s ease, background-color .2s ease; }
        /* NFR-04: مؤشر تركيز مرئي للتنقل بلوحة المفاتيح (نفس نمط لوحة التحكم). */
        :focus-visible { outline: 3px solid #b45309; outline-offset: 2px; box-shadow: 0 0 0 6px #fbbf24; }
        .kody-btn:hover { transform: translateY(-2px) scale(1.02); }
        .kody-btn:active { transform: translateY(0) scale(0.99); }
        .kody-card-hover { transition: transform .25s ease, box-shadow .25s ease; }
        .kody-card-hover:hover { transform: translateY(-4px) scale(1.01); box-shadow: 0 14px 30px rgba(13, 148, 136, 0.18); }
        /* روابط التنقل في التصميم المعتمد: تحويم قوي + حبّة نشطة ممتلئة. */
        .nav-link { position: relative; transition: background .2s ease, color .2s ease, transform .2s ease, font-weight .2s ease; }
        .nav-link.active-link { background: #0F766E !important; color: #fff !important; font-weight: 800; }
        .nav-link:hover { background: #CCFBF1 !important; color: #0F766E !important; font-weight: 800; transform: translateY(-1px); }
        .nav-link.active-link:hover { background: #115E59 !important; color: #fff !important; }
        .kody-nav-link { transition: color .2s ease; }
        .kody-nav-link:hover { color: #0F766E; }
        .kody-nav-link.active { color: #0F766E; font-weight: 800; }
        .faq-answer { max-height: 0; overflow: hidden; transition: max-height .3s ease; }
        .faq-item.open .faq-answer { max-height: none; }
        .faq-item.open .faq-chevron { transform: rotate(180deg); }
        .faq-chevron { transition: transform .3s ease; }
        .btn-yt { background: #D90000; color: #fff; transition: background .18s ease, transform .18s ease, box-shadow .18s ease; }
        .btn-yt:hover { background: #B30000; transform: translateY(-2px); box-shadow: 0 10px 24px rgba(217, 0, 0, 0.28); }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; }
        }
    </style>
    @stack('styles')
</head>
<body class="flex min-h-screen flex-col bg-[#EAFBF6] text-slate-900 antialiased">
    <a href="#main" class="skip-link">تخطَّ إلى المحتوى الرئيسي</a>
    <header class="sticky top-0 z-40 border-b border-[#D9F2EB] bg-white/90 backdrop-blur-md shadow-card">
        <div class="mx-auto flex h-[4.5rem] max-w-7xl items-center justify-between gap-2 px-3 sm:gap-3 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}" class="shrink-0 rounded-2xl p-1 transition hover:scale-[1.03]" aria-label="كودي — الصفحة الرئيسية">
                <img src="{{ asset('images/kodi-logo.png') }}" width="240" height="112" alt="كودي" class="h-9 w-auto max-w-[5.5rem] object-contain sm:h-11 sm:max-w-none" loading="lazy">
            </a>

            <nav aria-label="التنقل الرئيسي" class="relative hidden items-center gap-1 rounded-full border border-[#D9F2EB] bg-white/80 px-1.5 py-1.5 text-[15px] font-semibold text-slate-600 shadow-soft lg:flex">
                <a href="{{ route('home') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('home') ? 'active-link' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>الرئيسية</a>
                <a href="{{ route('public.pathways') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.pathways') ? 'active-link' : '' }}" @if(request()->routeIs('public.pathways')) aria-current="page" @endif>المسارات</a>
                <a href="{{ route('public.how-it-works') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.how-it-works') ? 'active-link' : '' }}" @if(request()->routeIs('public.how-it-works')) aria-current="page" @endif>كيف نتعلم</a>
                <a href="{{ route('placement.start') }}" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('placement.*') ? 'active-link' : '' }}" @if(request()->routeIs('placement.*')) aria-current="page" @endif>اختبار تحديد المستوى</a>
                <a href="{{ route('home') }}#faq" data-nav-link class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800">الأسئلة الشائعة</a>
                @auth
                    <a href="{{ Auth::user()->role === 'admin' ? route('admin.dashboard') : (Auth::user()->role === 'parent' ? route('parent.dashboard') : route('learn.dashboard')) }}" data-nav-link @if(request()->routeIs('admin.dashboard', 'parent.dashboard', 'learn.dashboard')) aria-current="page" @endif class="nav-link px-4 py-2 rounded-full hover:bg-teal-100 hover:text-teal-800">لوحتي</a>
                @endauth
            </nav>

            <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                @guest
                    <a href="{{ route('login') }}" class="hidden rounded-full border border-teal-100 bg-teal-50 px-4 py-2 text-sm font-bold text-teal-700 transition hover:bg-teal-100 sm:inline-flex" @if(request()->routeIs('login')) aria-current="page" @endif>تسجيل الدخول</a>
                @else
                    @unless (auth()->user()->must_change_password || ! auth()->user()->is_active) @include('partials.notification-bell') @endunless
                @endguest
                <a href="{{ route('public.booking') }}" @if(request()->routeIs('public.booking')) aria-current="page" @endif class="kody-btn inline-flex items-center gap-1.5 rounded-full bg-amber-400 px-3 py-2.5 sm:gap-2 sm:px-4 text-sm font-black text-[#0F2A2E] shadow-soft hover:bg-amber-300 sm:px-5">
                    احجز الآن
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                </a>
                <button type="button" id="mobile-menu-button" class="inline-flex h-11 w-11 items-center justify-center rounded-full border border-teal-100 text-teal-700 hover:bg-teal-50 lg:hidden" aria-expanded="false" aria-controls="mobile-menu" aria-label="فتح القائمة">
                    <svg id="menu-icon-open" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"></line><line x1="4" y1="12" x2="20" y2="12"></line><line x1="4" y1="17" x2="20" y2="17"></line></svg>
                    <svg id="menu-icon-close" class="hidden" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>
        </div>

        <div id="mobile-menu" class="hidden border-t border-[#D9F2EB] bg-white px-4 py-3 lg:hidden">
            <nav aria-label="قائمة الجوال" class="flex flex-col gap-1 font-semibold text-slate-700">
                <a href="{{ route('home') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('home') ? 'active-link' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>الرئيسية</a>
                <a href="{{ route('public.pathways') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.pathways') ? 'active-link' : '' }}" @if(request()->routeIs('public.pathways')) aria-current="page" @endif>المسارات</a>
                <a href="{{ route('public.how-it-works') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('public.how-it-works') ? 'active-link' : '' }}" @if(request()->routeIs('public.how-it-works')) aria-current="page" @endif>كيف نتعلم</a>
                <a href="{{ route('placement.start') }}" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800 {{ request()->routeIs('placement.*') ? 'active-link' : '' }}" @if(request()->routeIs('placement.*')) aria-current="page" @endif>اختبار تحديد المستوى</a>
                <a href="{{ route('home') }}#faq" class="nav-link rounded-full px-3 py-3 text-start hover:bg-teal-100 hover:text-teal-800">الأسئلة الشائعة</a>
                @guest
                    <a href="{{ route('login') }}" class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50" @if(request()->routeIs('login')) aria-current="page" @endif>تسجيل الدخول</a>
                @else
                    <a href="{{ Auth::user()->role === 'admin' ? route('admin.dashboard') : (Auth::user()->role === 'parent' ? route('parent.dashboard') : route('learn.dashboard')) }}" @if(request()->routeIs('admin.dashboard', 'parent.dashboard', 'learn.dashboard')) aria-current="page" @endif class="rounded-full px-3 py-3 text-start font-bold text-teal-700 hover:bg-teal-50">لوحتي</a>
                @endguest
            </nav>
        </div>
    </header>

    <main id="main" tabindex="-1" class="flex-1">
        @if (session('status'))
            <div class="mx-auto mt-6 max-w-7xl px-4 sm:px-6 lg:px-8" role="status">
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-800">
                    {{ session('status') }}
                </div>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="mt-16 border-t border-[#D9F2EB] bg-white">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-4 lg:px-8">
            <div>
                <a href="{{ route('home') }}" class="flex items-center gap-3">
                    <img src="{{ asset('images/kodi-logo.png') }}" width="240" height="112" alt="كودي" class="h-11 w-auto" loading="lazy">
                </a>
                <p class="mt-4 max-w-xs text-sm leading-7 text-slate-600">منصة عربية تفاعلية لتعليم البرمجة للأطفال من 7 إلى 15 سنة — تعلّم باللعب، وتقدّم خطوة بخطوة.</p>
            </div>
            <div>
                <h3 class="text-base font-black text-[#0F2A2E]">روابط سريعة</h3>
                <ul class="mt-4 space-y-3 text-sm font-bold text-slate-600">
                    <li><a href="{{ route('home') }}" class="inline-flex min-h-11 items-center hover:text-brand-blue">الرئيسية</a></li>
                    <li><a href="{{ route('public.pathways') }}" class="inline-flex min-h-11 items-center hover:text-brand-blue">المسارات التعليمية</a></li>
                    <li><a href="{{ route('public.how-it-works') }}" class="inline-flex min-h-11 items-center hover:text-brand-blue">كيف نتعلم</a></li>
                    <li><a href="{{ route('public.booking') }}" class="inline-flex min-h-11 items-center hover:text-brand-blue">احجز الآن</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-base font-black text-[#0F2A2E]">المسارات حسب العمر</h3>
                <ul class="mt-4 space-y-3 text-sm font-bold text-slate-600">
                    <li><a href="{{ route('public.pathways') }}#path-7-9" class="inline-flex min-h-11 items-center hover:text-brand-blue">7–9 سنوات: مغامرات البرمجة للصغار</a></li>
                    <li><a href="{{ route('public.pathways') }}#path-10-12" class="inline-flex min-h-11 items-center hover:text-brand-blue">10–12 سنة: مسار البرمجة للمبدعين</a></li>
                    <li><a href="{{ route('public.pathways') }}#path-13-15" class="inline-flex min-h-11 items-center hover:text-brand-blue">13–15 سنة: مسار البرمجة المتقدم</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-base font-black text-[#0F2A2E]">ابدأ الآن</h3>
                <p class="mt-4 text-sm leading-7 text-slate-600">سجّل كولي أمر، أنشئ حساب طفلك، ودعه يبدأ باختبار تحديد المستوى.</p>
                <a href="{{ route('public.booking') }}" class="kody-btn mt-4 inline-flex rounded-full bg-brand-green px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-brand-green/30 hover:bg-emerald-800">احجز مقعد طفلك</a>
            </div>
        </div>
        <div class="border-t border-slate-100">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 py-5 text-xs font-bold text-slate-500 sm:flex-row sm:px-6 lg:px-8">
                <p>جميع الحقوق محفوظة © 2026 • مشروع م.عبدالله سرور &amp; م.أحمد هاشم</p>
                <p>مشروع تخرج — دبلوم برمجة وتطوير الويب</p>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var button = document.getElementById('mobile-menu-button');
            var menu = document.getElementById('mobile-menu');
            var iconOpen = document.getElementById('menu-icon-open');
            var iconClose = document.getElementById('menu-icon-close');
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
            document.querySelectorAll('.faq-toggle').forEach(function (toggle) {
                toggle.addEventListener('click', function () {
                    var item = toggle.closest('.faq-item');
                    if (item) {
                        var isOpen = item.classList.toggle('open');
                        toggle.setAttribute('aria-expanded', String(isOpen));
                        var answer = document.getElementById(toggle.getAttribute('aria-controls'));
                        if (answer) {
                            // إخفاء فعلي عند الإغلاق، وبلا سقف ارتفاع عند
                            // الفتح حتى لا تُقص إجابة طويلة أبدًا.
                            answer.hidden = !isOpen;
                            answer.style.maxHeight = isOpen ? 'none' : '';
                        }
                    }
                });
            });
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
