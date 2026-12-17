@php
    /** Legal page of a reseller's own domain: who runs the service, how to reach them, and what happens with customer data. */
    $b = $tenant['brand'];
    $contact = array_values(array_filter([$b['phone'] ?? '', $b['email'] ?? '', $b['address'] ?? '']));
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{{ $kind === 'terms' ? 'Terms of service' : 'Privacy notice' }} · {{ $brand['name'] }}</title>
  <style>body{margin:0;background:#f2f6ff;color:#102757;font:16px/1.65 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}main{width:min(720px,calc(100% - 32px));margin:32px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 18px 60px #00143f22}h1{font-size:24px;margin:0 0 6px}h2{font-size:17px;margin:22px 0 6px}p,li{color:#33456f}a{color:{{ $brand['primary'] }}}.meta{color:#63728f;font-size:14px}</style>
</head>
<body>
<main>
  <h1>{{ $kind === 'terms' ? 'Terms of service' : 'Privacy notice' }}</h1>
  <p class="meta">{{ $brand['name'] }} · {{ $tenant['domain']['domain'] }} · last updated {{ now()->format('F Y') }}</p>

  @if($kind === 'terms')
    <h2>Who provides this service</h2>
    <p>{{ $brand['name'] }} sells internet access through this portal. Choosing a package, paying for it and connecting to the Wi-Fi means you accept these terms.</p>
    <h2>Payment</h2>
    <p>Prices are shown on the portal before you pay. Payment is taken by the payment providers listed on the portal (for example M-Pesa); a package starts when the payment is confirmed.</p>
    <h2>Use of the service</h2>
    <p>Access is for the device that paid for it and for the period shown. Sharing credentials, abusing the network or breaking the law ends the session without a refund.</p>
    <h2>Contact</h2>
    <p>{{ $contact ? implode(' · ', $contact) : 'Use the contact details shown on the portal.' }}</p>
  @else
    <h2>Who runs this service</h2>
    <p>{{ $brand['name'] }} is responsible for the internet service sold on this portal and for the customer data needed to provide it.</p>
    <h2>What is processed</h2>
    <ul>
      <li>Your device's network address and hardware address, to connect you and to keep one session per device.</li>
      <li>Your phone number or e-mail address when you give one, to send your receipt and session notices.</li>
      <li>Payment reference and package chosen, to confirm what you paid for.</li>
      <li>Session usage (time and data), to show your remaining balance and to enforce the package limits.</li>
    </ul>
    <h2>Why</h2>
    <p>Only to deliver the package you bought, keep the network secure and meet legal obligations. Data is not sold.</p>
    <h2>Your choices</h2>
    <p>Ask {{ $brand['name'] }} to show, correct or delete your data{{ $contact ? ' ('.implode(' · ', $contact).')' : '' }}.</p>
    @if(empty($tenant['white_label']))
      <h2>Service provider</h2>
      <p>The billing and network management for this portal is provided by RemitOva on behalf of {{ $brand['name'] }}.</p>
    @endif
  @endif

  <p class="meta"><a href="/isp/">← Back to the portal</a></p>
</main>
</body>
</html>
