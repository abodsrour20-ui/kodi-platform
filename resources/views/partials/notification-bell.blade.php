@auth
    {{-- عدّاد فقط عبر الاستعلام، دون تحميل كل الإشعارات غير المقروءة. --}}
    @php($unreadNotificationCount = auth()->user()->unreadNotifications()->count())
    <a href="{{ route('notifications.index') }}" @if(request()->routeIs('notifications.index')) aria-current="page" @endif class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-teal-100 bg-white text-teal-700 transition hover:bg-teal-50" aria-label="{{ $unreadNotificationCount ? 'الإشعارات، غير المقروءة: '.$unreadNotificationCount : 'الإشعارات، لا إشعارات غير مقروءة' }}" title="الإشعارات">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
        @if (true)
            <span id="notification-count" style="{{ $unreadNotificationCount ? '' : 'display:none' }}" class="absolute -top-1 -start-1 inline-flex min-w-5 h-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-extrabold text-white">
                {{ $unreadNotificationCount }}
            </span>
        @endif
    </a>

    {{-- Real-time: Echo/Reverb (يعمل عند ضبط REVERB_* وتشغيل خادم Reverb) --}}
    @if (config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
    <script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js" integrity="sha384-F0kpynobTwTZnUdhUu3W6P6QcdLW2hKKDTh6ECx+p/osH1JYIKlYqUjNc4ObdiTj" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.17.0/dist/echo.iife.js" integrity="sha384-lkPMaIRmBQoCsFl8kMvqz/f4fioaHa5S085Kapm6VEEfg8Pso4lalMoR3ggVLo8L" crossorigin="anonymous"></script>
    <script>
    try {
      const echo = new Echo({broadcaster:'reverb', key:@json(config('broadcasting.connections.reverb.key')),
        wsHost:@json(config('broadcasting.connections.reverb.options.host')),
        wsPort:@json((int) config('broadcasting.connections.reverb.options.port')),
        wssPort:@json((int) config('broadcasting.connections.reverb.options.port')),
        forceTLS:@json(config('broadcasting.connections.reverb.options.scheme') === 'https'),
        enabledTransports:['ws','wss']});
      echo.join('App.Models.User.{{ auth()->id() }}').notification((n) => {
        const badge=document.getElementById('notification-count');
        if(badge){var c=parseInt(badge.textContent||'0')+1;badge.textContent=c;badge.style.display='';var link=badge.closest('a');if(link)link.setAttribute('aria-label','الإشعارات، غير المقروءة: '+c);}
        const toast=document.createElement('div'); toast.setAttribute('role','status');
        toast.textContent=n.message||n.title||'إشعار جديد';
        toast.style.cssText='position:fixed;bottom:20px;inset-inline-start:20px;max-width:min(92vw,420px);overflow-wrap:anywhere;background:#0F766E;color:#fff;padding:14px 18px;border-radius:14px;z-index:9999;font-weight:700';
        document.body.appendChild(toast); setTimeout(()=>toast.remove(),5000);
      });
      echo.connector.pusher.connection.bind('error', () => {
        fetch('{{ route('broadcast.failure') }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}});
      });
    } catch(e) {
      fetch('{{ route('broadcast.failure') }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}});
    }
    </script>
    @endif
@endauth
