{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @php
        try { $__errBrand = \App\Support\BrandingConfig::site()['trade_name'] ?? ''; } catch (\Throwable) { $__errBrand = ''; }
        $__errBrand = $__errBrand ?: (request()->getHost() ?: config('app.name', 'Remitova'));
    @endphp
    <title>500 Server Error — {{ $__errBrand }}</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(135deg,#070d1b,#0f172a);color:#f8fafc}
        .card{width:100%;max-width:540px;background:rgba(15,23,42,.92);border:1px solid rgba(148,163,184,.25);border-radius:20px;padding:36px 28px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.45)}
        .bar{height:4px;border-radius:99px;background:linear-gradient(90deg,#000 0 30%,#fff 30% 34%,#b91c1c 34% 66%,#fff 66% 70%,#15803d 70% 100%);margin-bottom:24px}
        .code{font-size:clamp(3rem,10vw,4.5rem);font-weight:900;letter-spacing:-.04em;color:#ef4444;line-height:1;margin:0}
        h1{font-size:1.35rem;margin:14px 0 10px;color:#fff}
        p{color:#94a3b8;line-height:1.6;margin:0 0 24px;font-size:.95rem}
        .actions{display:flex;flex-wrap:wrap;gap:12px;justify-content:center}
        a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;font-weight:700;text-decoration:none;font-size:.92rem}
        .primary{background:#dc2626;color:#fff}
        .secondary{background:#1e293b;color:#e2e8f0;border:1px solid #334155}
    </style>
</head>
<body>
    <main class="card">
        <div class="bar"></div>
        <p class="code">500</p>
        <div class="kad-error-logo" style="margin-bottom:14px;display:flex;justify-content:center;">@includeIf('partials.logo', ['variant' => 'dark', 'compact' => true])</div>
        <h1>Something Went Wrong</h1>
        <p>We encountered an unexpected issue while completing your request. Our team logs all errors in <code>storage/logs/laravel.log</code>. Please try again in a moment.</p>
        <div class="actions">
            <a class="primary" href="/">Return Home</a>
            @if(auth()->check() && auth()->user()?->isAdmin())
                <a class="secondary" href="/status">System Status</a>
            @endif
        </div>
    </main>
</body>
</html>
