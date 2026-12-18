{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Domain Not Configured</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0b1325; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 520px; width: 100%; background: #ffffff; color: #0f172a; border-radius: 20px; padding: 36px; text-align: center; box-shadow: 0 25px 60px rgba(0,0,0,.35); }
        .code { font-size: 12px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #dc2626; margin-bottom: 10px; }
        h1 { font-size: 24px; margin: 8px 0 12px; font-weight: 900; }
        p { color: #475569; font-size: 14px; line-height: 1.6; }
        .host { display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 8px; padding: 4px 10px; font-family: monospace; font-size: 13px; color: #0f172a; margin: 6px 0; }
        .btn { display: inline-block; margin-top: 18px; padding: 11px 22px; background: #0b1325; color: #fff; text-decoration: none; font-weight: 800; font-size: 13px; border-radius: 10px; }
    </style>
</head>
<body>
    <div class="card">
        <div style="margin-bottom:18px;">@include('partials.logo', ['variant' => 'light'])</div>
        <div class="code">HTTP 404 · Multi-Tenant Routing</div>
        <h1>Domain Not Yet Configured</h1>
        <p>The domain <span class="host">{{ $host ?? request()->getHost() }}</span> is pointed to our servers, but has not been configured as a Remitova regional workspace yet.</p>
        <p>If you are the platform administrator, add and verify this domain inside the Multi-Tenant Command Center.</p>
        <a class="btn" href="{{ \App\Support\SiteUrl::primaryBaseUrl() }}">Visit Remitova</a>
    </div>
</body>
</html>
