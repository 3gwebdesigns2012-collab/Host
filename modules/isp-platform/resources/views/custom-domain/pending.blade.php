<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Not connected yet · {{ $pending['domain'] }}</title>
  <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f2f6ff;color:#102757;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}main{width:min(560px,calc(100% - 32px));background:#fff;border-radius:18px;padding:28px;box-shadow:0 18px 60px #00143f22}h1{font-size:22px;margin:0 0 10px}p{margin:8px 0;color:#4a5b82}code{background:#eef3ff;border-radius:6px;padding:2px 6px}</style>
</head>
<body>
<main>
  <h1>This domain is not connected yet</h1>
  <p><code>{{ $pending['domain'] }}</code> is pointed at this service, but it is not serving a portal.</p>
  @if($pending['state'] === 'unverified')
    <p>Its owner has not finished verifying it. In the reseller console, open <b>Custom domains</b>, add the TXT record shown there for the domain, then press <b>Verify</b>.</p>
  @elseif($pending['state'] === 'suspended')
    <p>The service provider has suspended this domain. Contact the provider for help.</p>
  @elseif($pending['state'] === 'inactive')
    <p>The account behind this domain is not active at the moment.</p>
  @else
    <p>The account behind this domain has no active portal to show yet.</p>
  @endif
</main>
</body>
</html>
