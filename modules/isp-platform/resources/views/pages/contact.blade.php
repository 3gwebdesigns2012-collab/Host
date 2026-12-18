<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Contact us') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'contact'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @include('pages.sections.contact-form')
    @include('pages.sections.feature-grid', ['cards' => [
        ['icon' => '⌁', 'title' => 'Hotspot billing', 'body' => 'Branded portal, bundles, vouchers and M-Pesa or SnapCashPay collections for your venue.', 'href' => '/services/hotspot-billing', 'label' => 'Hotspot billing'],
        ['icon' => '▦', 'title' => 'WLAN & PPPoE billing', 'body' => 'Monthly plans, invoices, RADIUS and renewal reminders for estates and small ISPs.', 'href' => '/services/wlan-pppoe-billing', 'label' => 'WLAN billing'],
        ['icon' => '▣', 'title' => 'Payments & SnapCashPay', 'body' => 'M-Pesa, SnapCashPay, Airtel Money, cards and bank — reconciled to every session.', 'href' => '/billing', 'label' => 'Payment methods'],
        ['icon' => '♙', 'title' => 'Become an operator', 'body' => 'Run your own hotspot or WLAN business on RemitOva with a 14-day free trial.', 'href' => '/register', 'label' => 'Create account'],
    ], 'cols' => 4, 'heading' => 'What are you looking for?'])
  </main>
  @include('partials.site-footer')
</body>
</html>
