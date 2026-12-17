@php
    /** Support page of a reseller's own domain: who to contact about the internet service sold here. */
    $b = $tenant['brand'];
    $contact = array_values(array_filter([$b['phone'] ?? '', $b['email'] ?? '', $b['address'] ?? '']));
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Support · {{ $brand['name'] }}</title>
  <style>body{margin:0;background:#f2f6ff;color:#102757;font:16px/1.65 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}main{width:min(720px,calc(100% - 32px));margin:32px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 18px 60px #00143f2e}h1{margin:0 0 6px;font-size:26px}h2{font-size:17px;margin:22px 0 6px}.meta{color:#5b6b8c;font-size:14px}a{color:#0754e8}ul{padding-left:20px}</style>
</head>
<body>
<main>
  <h1>Need help?</h1>
  <p class="meta">{{ $brand['name'] }} · {{ $tenant['domain']['domain'] }}</p>

  <h2>Who to contact</h2>
  @if($contact)
    <p>{{ $brand['name'] }} runs this Wi-Fi. Reach them on:</p>
    <ul>@foreach($contact as $line)<li>{{ $line }}</li>@endforeach</ul>
  @else
    <p>{{ $brand['name'] }} runs this Wi-Fi. Use the contact details shown on the portal.</p>
  @endif

  <h2>Getting connected</h2>
  <ul>
    <li>Choose a package on the portal, pay with the method shown, and the session starts on its own.</li>
    <li>Already paid? Return to the portal — your session is tied to the device that paid for it.</li>
    <li>A voucher bought at the counter is entered on the portal, in the voucher box.</li>
  </ul>

  <p class="meta"><a href="/isp/">← Back to the portal</a></p>
</main>
</body>
</html>
