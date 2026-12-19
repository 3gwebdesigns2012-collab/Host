<!DOCTYPE html>
{{-- Transparent WHMCS handoff: auto-POSTs the mirrored credential to the
     root-mounted WHMCS login endpoint. No /whmcs URL is ever shown; the
     user either lands in the client area or sees this fallback. --}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Opening your billing panel…</title>
    <style>
        :root { --navy: #0b1325; --red: #dc2626; --slate: #64748b; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: #f8fafc; color: var(--navy);
            font-family: 'Plus Jakarta Sans', Inter, system-ui, -apple-system, sans-serif;
        }
        .card {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
            box-shadow: 0 8px 30px rgba(11, 19, 37, .12);
            padding: 36px 32px; max-width: 420px; text-align: center;
        }
        .dot { width: 14px; height: 14px; border-radius: 4px; background: var(--red);
               display: inline-block; margin-right: 8px; box-shadow: 18px 0 0 #15803d; }
        h1 { font-size: 19px; font-weight: 800; margin: 14px 0 8px; letter-spacing: -.01em; }
        p { color: var(--slate); font-size: 13.5px; line-height: 1.6; margin: 0 0 18px; }
        .btn {
            display: inline-block; background: var(--navy); color: #fff; font-weight: 700;
            font-size: 14px; padding: 11px 24px; border-radius: 10px; text-decoration: none;
        }
        .btn:hover { background: #1e293b; }
        .spinner {
            width: 26px; height: 26px; border: 3px solid #e2e8f0; border-top-color: var(--red);
            border-radius: 50%; margin: 0 auto 14px; animation: spin .8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        form { display: none; }
    </style>
</head>
<body>
    <div class="card">
        <div class="spinner" aria-hidden="true"></div>
        <span class="dot" aria-hidden="true"></span>
        <h1>Opening your billing panel…</h1>
        <p>You are already signed in — taking you to hosting, domains, invoices and support now.</p>
        <form id="whmcs-sso" method="post" action="{{ $action }}">
            <input type="hidden" name="username" value="{{ $email }}">
            <input type="hidden" name="password" value="{{ $password }}">
            <button type="submit" class="btn">Continue to the billing panel</button>
        </form>
        <noscript><style>form { display: block; } .spinner { display: none; }</style></noscript>
        <p style="margin-top:14px"><a class="btn" href="/portal" style="background:#fff;color:#0b1325;border:1px solid #cbd5e1">Back to my account</a></p>
    </div>
    <script>
        document.getElementById('whmcs-sso').submit();
    </script>
</body>
</html>
