<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Billing services') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'services'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'actions' => $actions ?? [], 'crumb' => $crumb ?? ''])
    @include('pages.sections.feature-grid', ['cards' => $cards, 'cols' => 4, 'heading' => 'One connected experience', 'sub' => 'Every service below is part of the same billing platform — switch on what you sell today, add more later.'])
    @include('pages.sections.steps', ['eyebrow' => 'UP AND RUNNING IN UNDER AN HOUR', 'steps' => [
        ['Create your operator account', 'Register in a minute — no code to wait for — and start a 14-day free trial of the Growth package.'],
        ['Connect your MikroTik router', 'Add the RouterOS v6 or v7 API details of your hotspot or PPPoE router. RemitOva prepares profiles, the walled garden and the portal redirect.'],
        ['Create your bundles', 'Price minutes, hours, days, GB caps or monthly plans in KES, with speed tiers and fair-usage limits.'],
        ['Get paid automatically', 'Customers pay by M-Pesa STK Push, Paybill, Till, SnapCashPay, Airtel Money, card or voucher. Access is granted instantly and ends on expiry.'],
    ], 'heading' => 'From sign-up to first paid bundle', 'sub' => 'No technical team required — most operators are live the same day.'])
    @include('pages.sections.info-list', ['infoEyebrow' => 'WHAT OPERATORS ASK FIRST', 'infoHeading' => 'Built for how Kenyan networks really work', 'info' => [
        ['Money settles to your own accounts', 'M-Pesa goes to your Paybill, Till or SnapCashPay wallet; cards and bank to your bank account. RemitOva never holds your funds.', true],
        ['Works with the routers you already own', 'MikroTik RouterOS v6 and v7, hotspot and PPPoE, including hAP, RB and CCR series.', true],
        ['Payments on every channel your customers use', 'M-Pesa, SnapCashPay, Airtel Money, Visa, Mastercard, bank transfer and vouchers.', true],
        ['Your brand in front of the customer', 'Portal, receipts and SMS carry your name — not ours.', true],
        ['No per-customer charges from RemitOva', 'You pay a flat package fee; what you charge your customers is yours.', true],
    ]])
    @include('pages.sections.cta-cards', ['ctas' => [['Running a hotspot?', 'Branded captive portal, vouchers and M-Pesa or SnapCashPay collections for your venue.', 'Explore hotspot billing', '/services/hotspot-billing'], ['Running a WLAN?', 'Monthly PPPoE plans, invoices, RADIUS and renewal reminders.', 'See WLAN billing', '/services/wlan-pppoe-billing'], ['Not sure where to start?', 'Tell us about your network and we will recommend a setup and package.', 'Talk to us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body>
</html>
