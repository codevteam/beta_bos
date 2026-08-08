<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Owner Panel')</title>
    <style>
        body { font-family: sans-serif; margin: 0; background: #f7f7f8; color: #111827; }
        .shell { max-width: 960px; margin: 0 auto; padding: 2rem 1rem 3rem; }
        .card { background: white; border-radius: 12px; padding: 1.25rem; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
        nav { display: flex; gap: .75rem; margin-bottom: 1rem; }
        nav a { text-decoration: none; color: #2563eb; font-weight: 600; }
    </style>
</head>
<body>
    <div class="shell">
        <nav>
            <a href="/owner/dashboard">داشبورد</a>
            <a href="/owner/products">محصولات</a>
            <a href="/owner/settings">تنظیمات</a>
        </nav>
        <div class="card">
            @yield('content')
        </div>
    </div>
</body>
</html>
