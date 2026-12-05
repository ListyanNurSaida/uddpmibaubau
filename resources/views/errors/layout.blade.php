<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('code') — @yield('title') | {{ config('udd.name', 'UDD PMI') }}</title>
        <style>
            *{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#475569;font-family:'Plus Jakarta Sans',ui-sans-serif,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;padding:24px}
            .card{max-width:480px;width:100%;background:#fff;border-radius:16px;box-shadow:0 10px 30px -5px rgba(15,23,42,.12);padding:40px;text-align:center}
            .code{display:inline-block;background:#ffebee;color:#d32f2f;font-weight:700;border-radius:9999px;padding:4px 14px;font-size:14px}
            h1{color:#1e293b;font-size:24px;line-height:1.3;margin:16px 0 8px}p{margin:0;line-height:1.6}
            a{display:inline-block;margin-top:24px;background:#d32f2f;color:#fff;text-decoration:none;font-weight:600;font-size:14px;border-radius:9999px;padding:12px 24px}a:hover{background:#b71c1c}
        </style>
    </head>
    <body>
        <main class="card">
            <span class="code">@yield('code')</span>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            <a href="{{ url('/') }}">Kembali ke Beranda</a>
        </main>
    </body>
</html>
