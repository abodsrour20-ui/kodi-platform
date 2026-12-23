<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>@yield('title') | كودي</title>
    <style>
        body{margin:0;font-family:'Cairo','Segoe UI',Tahoma,Arial,sans-serif;background:linear-gradient(180deg,#eafbf6,#f8fbff);color:#0f2a2e;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1rem;box-sizing:border-box}
        .box{background:#fff;border:1px solid #d9f2eb;border-radius:2rem;box-shadow:0 4px 24px rgba(13,148,136,.14);max-width:34rem;width:100%;padding:2.5rem 2rem;text-align:center;box-sizing:border-box}
        .box img{height:3.5rem;width:auto}
        .code{font-size:4rem;font-weight:900;color:#0f766e;margin:.5rem 0 0;line-height:1}
        h1{font-size:1.6rem;font-weight:900;margin:.75rem 0 .5rem}
        p{color:#475569;font-weight:600;line-height:1.9;margin:.25rem 0}
        a.btn{display:inline-block;margin-top:1.5rem;background:#0f766e;color:#fff;font-weight:800;text-decoration:none;padding:.8rem 2rem;border-radius:9999px}
        a.btn:hover{background:#115e59}
    </style>
</head>
<body>
    <main class="box">
        <img src="{{ asset('images/kodi-logo.png') }}" width="240" height="112" alt="كودي" loading="lazy">
        <p class="code">@yield('code')</p>
        <h1>@yield('heading')</h1>
        @yield('message')
        <a class="btn" href="{{ url('/') }}">العودة إلى الصفحة الرئيسية</a>
    </main>
</body>
</html>
