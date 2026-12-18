<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Opening reseller workspace · Remitova</title>
    <link rel="stylesheet" href="/isp/assets/site.css">
</head>
<body>
<main style="max-width:480px;margin:15vh auto;padding:28px;background:#fff;border:1px solid #dce4f1;border-radius:18px;text-align:center">
    <h1 style="font:800 24px Manrope;color:#071b57">Opening reseller workspace</h1>
    <p style="color:#63728f">Your verified Remitova account is connected to your ISP reseller membership.</p>
    <a href="/isp/reseller/assistant">Continue to the reseller console</a>
</main>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    try {
        sessionStorage.setItem('netbill_token', @json($token));
        sessionStorage.removeItem('netbill_admin_token');
        sessionStorage.removeItem('netbill_admin_enrol_token');
        sessionStorage.removeItem('active_reseller_id');
        location.replace('/isp/reseller/assistant');
    } catch (_) {
        location.replace('/portal/isp');
    }
})();
</script>
</body>
</html>
