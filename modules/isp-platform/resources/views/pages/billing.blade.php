<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Billing & payments') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'billing'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @include('pages.sections.feature-grid', ['cards' => array_map(fn($m) => ['icon' => $m['icon'], 'title' => $m['title'], 'body' => $m['body']], $paymentMethods), 'cols' => 4, 'id' => 'methods', 'heading' => 'Payment methods', 'sub' => 'Enable the methods you have credentials for; customers only see what is active on your portal.'])
    @php $paybill = trim((string)($site['contact']['paybill'] ?? '')); $till = trim((string)($site['contact']['till'] ?? '')); @endphp
    @if($paybill !== '' || $till !== '')<section class="section-wrap content-section"><div class="billing-band"><div><p class="eyebrow">OUR OWN DETAILS</p><h2>Paying RemitOva for your package</h2><p>Operators pay their billing package from the console with M-Pesa STK Push, or manually to the numbers below using their account reference.</p></div><div class="pay-card"><div class="pay-phone">₣</div><strong>M-Pesa</strong>@if($paybill !== '')<p>Paybill <b>{{ $paybill }}</b> · account: your operator e-mail</p>@endif @if($till !== '')<p>Buy Goods / Till <b>{{ $till }}</b></p>@endif<p>Bank transfer and SnapCashPay settlement on request.</p></div></div></section>@endif
    @include('pages.sections.steps', ['eyebrow' => 'FROM PAYMENT TO CONNECTION', 'steps' => [['Customer chooses a bundle', 'Price, validity and speed are shown on the portal.'], ['Payment is initiated', 'M-Pesa STK Push, SnapCashPay, Airtel Money, card, Paybill reference, voucher or bank transfer.'], ['Payment is verified', 'Signed callbacks (Daraja, SnapCashPay, Paystack, PayHero, Kopo Kopo) and reconciliation confirm the money.'], ['Access is granted', 'The router creates the session; expiry, disconnection and the return to the portal are automatic.']], 'cols' => 4, 'heading' => 'From payment to connection in seconds'])
    @include('pages.sections.info-list', ['infoEyebrow' => 'WHY IT MATTERS', 'infoHeading' => 'Billing guarantees', 'info' => [['Instant activation', 'Access is granted within seconds of a verified payment.', true], ['Automatic disconnection', 'Sessions end exactly at expiry, with grace periods you control.', true], ['Receipts and SMS', 'Every payment produces a printable receipt and an SMS or WhatsApp confirmation.', true], ['Reconciliation export', 'Filter unresolved payments by provider, status and date, then export CSV.', true], ['Webhook inbox', 'Every payment callback is stored, signature-verified and retryable.', true], ['Never holds funds', 'Money settles to your own Paybill, Till, SnapCashPay wallet or bank account.', true]]])
    @include('pages.sections.cta-cards', ['ctas' => [['Customer?', 'View receipts, pay and renew from the portal.', 'Open customer portal', '/client/dashboard'], ['Operator?', 'Enable M-Pesa, SnapCashPay, Airtel Money, cards and bank from your dashboard.', 'Operator sign in', '/login'], ['Questions?', 'We are happy to walk you through settlement options.', 'Contact us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body></html>
