<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Platform features') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'services'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @include('pages.sections.feature-grid', ['eyebrow' => 'PAYMENTS', 'heading' => 'Every way your customers pay', 'sub' => 'Enable the channels you have credentials for; the rest stay hidden on the portal.', 'id' => 'payments', 'cards' => array_map(fn($m) => ['icon' => $m['icon'], 'title' => $m['title'], 'body' => $m['body']], $paymentMethods), 'cols' => 4])
    @include('pages.sections.feature-grid', ['eyebrow' => 'PLATFORM', 'heading' => 'Everything in one platform', 'sub' => 'Stop paying for separate billing, SMS, monitoring and support tools.', 'cards' => [
        ['icon' => '⌁', 'title' => 'MikroTik RouterOS v6 / v7', 'body' => 'Register any MikroTik, create hotspot users and PPPoE secrets with the right profile, rate limit and uptime — and remove them when the bundle ends.', 'bullets' => ['Hotspot and PPPoE', 'Captive redirect on connect and expiry', 'Works behind CGNAT and Starlink']],
        ['icon' => '◉', 'title' => 'Branded captive portal', 'body' => '50+ templates you pick and customise — name, logo, phone, WhatsApp, e-mail, colours and adverts.', 'bullets' => ['Live preview', 'Per-sales-point branding', 'Phones, laptops and captive prompts'], 'variant' => 'highlight'],
        ['icon' => '▧', 'title' => 'Vouchers', 'body' => 'Bulk-generate, print and track voucher codes for counter and agent sales.', 'bullets' => ['Batch generation', 'Print-ready cards', 'Used / unused inventory']],
        ['icon' => '✉', 'title' => 'SMS and WhatsApp', 'body' => 'Payment receipts, expiry reminders, suspension alerts and bulk campaigns with templates you control.', 'bullets' => ['Africa\'s Talking and Vertext SMS', 'WhatsApp gateway', 'Delivery ledger with costs']],
        ['icon' => '▥', 'title' => 'Fair Usage Policy', 'body' => 'Data caps on unlimited bundles with automatic throttling instead of disconnection.', 'bullets' => ['Per-package caps', 'Throttle profiles', 'Top downloader reports']],
        ['icon' => '⇄', 'title' => 'Roaming and multi-router', 'body' => 'Active customers connect to any of your routers; sync profiles to one or all routers.', 'bullets' => ['Cross-router sessions', 'Bulk transfer', 'Router heartbeats and snapshots']],
        ['icon' => '▤', 'title' => 'Reports and tax', 'body' => 'Daily and period revenue, usage per router, best-selling bundles, CSV exports and KRA eTIMS invoices.', 'bullets' => ['Revenue per router and provider', 'Payment-method breakdown', 'Accountant-ready CSV']],
        ['icon' => '♟', 'title' => 'Team, roles and security', 'body' => 'Managers, operators and viewers; two-factor authentication; audit trail of every change.', 'bullets' => ['Role-based access', 'Mandatory admin 2FA', 'Encrypted credentials']],
        ['icon' => '⇒', 'title' => 'API and webhooks', 'body' => 'REST API, signed payment webhooks and a RADIUS bridge for operators with their own systems.', 'bullets' => ['SnapCashPay, Paystack, PayHero, Kopo Kopo webhooks', 'RADIUS CoA disconnects', 'Scheduled exports']],
    ], 'cols' => 3])
    @include('pages.sections.steps', ['eyebrow' => 'THE FLOW', 'heading' => 'Connect → choose → pay → online', 'cols' => 4, 'steps' => [
        ['Customer connects', 'Phone or laptop joins the Wi-Fi; the browser opens your branded portal automatically.'],
        ['Chooses a bundle', 'Minutes, hours, days, GB or monthly — your prices and speed tiers.'],
        ['Pays', 'M-Pesa STK Push, SnapCashPay, Airtel Money, card, Paybill, Till or voucher.'],
        ['Is online', 'RemitOva creates the router account instantly; on expiry the customer is back on the portal to renew.'],
    ]])
    @include('pages.sections.pricing-table', ['pricing' => ['eyebrow' => 'SNAPCASHPAY & MPESA', 'heading' => 'M-Pesa and SnapCashPay, side by side', 'sub' => 'Both are first-class citizens on RemitOva; enable one or both per operator account.', 'columns' => ['', 'M-Pesa (Daraja)', 'SnapCashPay'], 'featured_col' => null, 'rows' => [
        ['How customers pay', 'STK Push prompt on the handset, Paybill or Till', 'SnapCashPay wallet, agent or linked M-Pesa'],
        ['Confirmation', 'Daraja callback (signed) with statement reconciliation', 'SnapCashPay webhook (signed) with per-transaction matching'],
        ['Settlement', 'Your Paybill / Till / M-Pesa account', 'Your SnapCashPay wallet or bank payout'],
        ['Best for', 'Walk-in hotspot customers', 'Operators settling agents, resellers and bulk collections'],
    ]]])
    @include('pages.sections.faq', ['eyebrow' => 'FEATURES', 'heading' => 'Feature questions', 'id' => 'faq', 'faqs' => [
        ['Which routers are supported?', 'MikroTik RouterOS v6 and v7 (hAP, hEX, hEX S, RB5009, CCR) over the router API for hotspot and PPPoE.'],
        ['Does the platform hold my money?', 'No. Payments settle directly to your own M-Pesa Paybill, Till, SnapCashPay wallet or bank account.'],
        ['Can I customise the captive portal?', 'Yes — choose a template, then set your business name, phone, WhatsApp, e-mail, logo and colours per sales point.'],
        ['What about notifications?', 'SMS via Africa\'s Talking or Vertext, WhatsApp via the WhatsApp gateway, and e-mail — with templates and a delivery ledger.'],
        ['Is my package price a share of my revenue?', 'No. Flat monthly or annual package pricing; your bundle revenue is yours.'],
    ]])
    @include('pages.sections.cta-cards', ['ctas' => [['See billing packages', 'Starter, Growth and Enterprise with every feature included.', 'View packages', '/packages'], ['Start free for 14 days', 'Connect a router and sell a real bundle before paying.', 'Create account', '/register'], ['Talk to an engineer', 'Tell us about your network and routers.', 'Contact us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body></html>
