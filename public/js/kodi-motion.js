/**
 * Kodi motion — page transitions, scroll-reveal, count-up.
 *
 * ملف عادي يُحمَّل بوسم <script> مباشرة (لا يعتمد على Vite إطلاقًا)،
 * فيعمل بمجرد نسخ المشروع دون `npm run build`.
 *
 * - بدون JS لا يُضاف أي كلاس إخفاء، فيبقى كل المحتوى ظاهرًا.
 * - مع prefers-reduced-motion تُعرض القيم النهائية مباشرة بلا حركة.
 * - لا متتبّع مؤشر إطلاقًا.
 * - حارس ضد التهيئة المزدوجة: لو حُمّل الملف مرتين (أو مع نسخة Vite
 *   قديمة) لا يعمل إلا مرة واحدة.
 */
(function () {
    'use strict';

    if (window.__kodiMotionInitialized || document.documentElement.hasAttribute('data-kodi-motion')) {
        return;
    }
    window.__kodiMotionInitialized = true;
    document.documentElement.setAttribute('data-kodi-motion', '1');

    function initMotion() {
        /* ===== Motion: page transitions, scroll-reveal, count-up ===== */
        var prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var main = document.querySelector('main');

        /* رجوع bfcache أو تنزيل attachment: لا يبقى المحتوى مخفيًا. */
        window.addEventListener('pageshow', function () {
            if (main) {
                main.classList.remove('page-hidden');
            }
        });

        /* (a) Page transitions — تلاشي للداخل عند التحميل، وللخارج عند النقر
           على رابط داخلي فقط. لا يعترض النماذج ولا زر الرجوع (popstate)
           ولا قائمة الجوال؛ يتحرك فقط عند النقر. */
        if (main && !prefersReducedMotion) {
            main.classList.add('page-transition', 'page-hidden');
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    main.classList.remove('page-hidden');
                });
            });

            document.addEventListener('click', function (event) {
                var link = event.target.closest('a[href]');
                if (!link) {
                    return;
                }
                if (event.defaultPrevented || event.button !== 0) {
                    return;
                }
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                    return;
                }
                if (link.target === '_blank' || link.hasAttribute('download')) {
                    return;
                }
                if (link.hasAttribute('data-no-transition')) {
                    return;
                }
                var href = link.getAttribute('href');
                if (!href || href.indexOf('#') === 0) {
                    return;
                }
                var url;
                try {
                    url = new URL(link.href);
                } catch (e) {
                    return;
                }
                if (url.origin !== window.location.origin) {
                    return;
                }
                if (url.pathname === window.location.pathname
                    && url.search === window.location.search
                    && url.hash) {
                    return; // رابط هاش داخل نفس الصفحة
                }
                event.preventDefault();
                main.classList.add('page-hidden');
                window.setTimeout(function () {
                    window.location.href = url.href;
                }, 220);
            });
        }

        /* (b) Scroll-reveal — تُضاف .reveal وقت التشغيل فقط، ثم .is-visible
           عند دخول العنصر للشاشة. بدون JS أو بدون IntersectionObserver
           لا يُضاف شيء ويبقى كل المحتوى ظاهرًا. */
        var revealTargets = document.querySelectorAll('main section, [data-reveal]');
        if (!prefersReducedMotion && 'IntersectionObserver' in window && revealTargets.length) {
            var revealObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        revealObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0, rootMargin: '0px 0px -5% 0px' });
            revealTargets.forEach(function (el) {
                el.classList.add('reveal');
                revealObserver.observe(el);
            });
        }

        /* (c) Count-up — من 0 إلى data-target تمامًا خلال ~900ms عند الظهور.
           القيمة النهائية هي نفس الرقم الحقيقي الموجود في HTML أصلًا. */
        var countUpElements = document.querySelectorAll('[data-count-up]');
        var runCountUp = function (el) {
            var target = parseInt(el.getAttribute('data-target'), 10);
            if (Number.isNaN(target)) {
                return;
            }
            if (prefersReducedMotion) {
                el.textContent = String(target);
                return;
            }
            var duration = 900;
            var start = performance.now();
            var tick = function (now) {
                var progress = Math.min((now - start) / duration, 1);
                el.textContent = String(Math.round(target * progress));
                if (progress < 1) {
                    requestAnimationFrame(tick);
                } else {
                    el.textContent = String(target); // نهاية دقيقة على الهدف
                }
            };
            requestAnimationFrame(tick);
        };
        if (countUpElements.length) {
            if ('IntersectionObserver' in window) {
                var countObserver = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting) {
                            runCountUp(entry.target);
                            countObserver.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.4 });
                countUpElements.forEach(function (el) {
                    countObserver.observe(el);
                });
            } else {
                countUpElements.forEach(function (el) {
                    runCountUp(el);
                });
            }
        }
    }

    /* يُحمَّل بوسم defer فتكون DOM جاهزة عادةً؛ لو تأخّر التحميل
       بعد DOMContentLoaded ننفّذ فورًا. */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMotion);
    } else {
        initMotion();
    }
})();
