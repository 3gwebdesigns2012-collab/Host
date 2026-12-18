<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Opening ISP controls · Remitova</title>
    <link rel="stylesheet" href="/isp/assets/site.css">
</head>
<body>
<main style="max-width:480px;margin:15vh auto;padding:28px;background:#fff;border:1px solid #dce4f1;border-radius:18px;text-align:center">
    <h1 style="font:800 24px Manrope;color:#071b57">Opening ISP controls</h1>
    <p style="color:#63728f">Your Remitova administrator session is connected securely.</p>
    <a href="/isp/admin">Continue to the ISP control centre</a>
</main>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    try {
        sessionStorage.setItem('netbill_admin_token', @json($token));
        sessionStorage.removeItem('netbill_admin_enrol_token');
        location.replace('/isp/admin');
    } catch (_) {
        location.replace('/admin/remitova/isp');
    }
})();
</script>
</body>
</html>
