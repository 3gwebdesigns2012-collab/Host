<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Pricing') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'packages'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @php
      $monthly = array_values(array_filter($billingPackages, fn($p) => $p->billing_period === 'monthly'));
      $annual = array_values(array_filter($billingPackages, fn($p) => $p->billing_period === 'annual'));
      $names = array_map(fn($p) => $p->name, $monthly);
      $rows = [
        ['Monthly price'] + array_map(fn($p) => $p->price_label, $monthly),
        ['Annual price'] + array_map(function ($p) use ($annual) { foreach ($annual as $a) { if (str_starts_with((string)$a->slug, (string)$p->slug)) { return $a->price_label.' (two months free)'; } } return '—'; }, $monthly),
        ['Best for'] + array_map(fn($p) => $p->headline, $monthly),
        ['MikroTik routers'] + array_map(fn($p) => isset($p->limits['routers']) ? number_format((int)$p->limits['routers']) : 'Unlimited', $monthly),
        ['Sales points / sites'] + array_map(fn($p) => isset($p->limits['sales_points']) ? number_format((int)$p->limits['sales_points']) : 'Unlimited', $monthly),
        ['Customers'] + array_map(fn($p) => isset($p->limits['clients']) ? number_format((int)$p->limits['clients']) : 'Unlimited', $monthly),
        ['SMS per month'] + array_map(fn($p) => isset($p->limits['sms_monthly']) ? number_format((int)$p->limits['sms_monthly']) : 'Unlimited', $monthly),
        ['Hotspot billing & captive portal'] + array_map(fn() => true, $monthly),
        ['WLAN / PPPoE billing & RADIUS'] + array_map(fn() => true, $monthly),
        ['M-Pesa, SnapCashPay, Airtel Money, cards, bank'] + array_map(fn() => true, $monthly),
        ['Vouchers & counter sales'] + array_map(fn() => true, $monthly),
        ['SMS & WhatsApp receipts and reminders'] + array_map(fn() => true, $monthly),
        ['Invoices & KRA eTIMS'] + array_map(fn() => true, $monthly),
        ['Team roles & campaigns'] + array_map(fn($p) => $p->sort_order >= 2 ? true : '—', $monthly),
        ['API, webhooks & custom portal'] + array_map(fn($p) => $p->sort_order >= 3 ? true : '—', $monthly),
        ['Support'] + array_map(fn($p) => ['E-mail & tickets', 'Priority tickets & WhatsApp', 'Dedicated engineer'][min(2, max(0, (int)$p->sort_order - 1))] ?? 'E-mail & tickets', $monthly),
      ];
      $featuredIndex = null; foreach ($monthly as $i => $p) { if ($p->featured) { $featuredIndex = $i + 1; break; } }
    @endphp
    @include('pages.sections.pricing-table', ['pricing' => ['eyebrow' => 'BILLING PACKAGES', 'heading' => 'Every package, side by side', 'sub' => 'Flat fees in Kenya Shillings. Customer bundle prices are set by you — RemitOva takes no share of them.', 'columns' => array_merge([''], $names), 'featured_col' => $featuredIndex, 'rows' => $rows]])
    @include('pages.sections.feature-grid', ['eyebrow' => 'HOW PRICING WORKS', 'heading' => 'Three promises behind the price list', 'cols' => 3, 'cards' => [
        ['icon' => '₣', 'title' => 'Flat fee, no revenue share', 'body' => 'Pay the package price and keep every shilling your customers pay you. No percentages, no per-transaction markup from RemitOva.', 'variant' => 'highlight'],
        ['icon' => '▣', 'title' => 'Payments settle to you', 'body' => 'M-Pesa, SnapCashPay, card and bank payments land in your own accounts. Payment-provider fees (Daraja, SnapCashPay, Paystack) are theirs, not ours.'],
        ['icon' => '♧', 'title' => 'SMS at cost', 'body' => 'SMS is billed by your provider (Africa\'s Talking or Vertext) at their rate; RemitOva adds no markup and shows the cost in the ledger.'],
    ]])
    @include('pages.sections.info-list', ['infoEyebrow' => 'TRANSPARENCY', 'infoHeading' => 'What is and is not included', 'info' => [
        ['Included: every billing service', 'Hotspot, WLAN/PPPoE, payments, vouchers, captive portal, customer portal, notifications, reports and eTIMS.', true],
        ['Included: branded captive portals', 'All 50+ templates, your logo and colours.', true],
        ['Not included: bandwidth', 'Internet comes from your upstream provider; RemitOva bills what you sell.', false],
        ['Not included: routers', 'Any MikroTik RouterOS v6/v7 works; we can advise on models.', false],
        ['Optional: installation', 'Prefer not to touch the router? Ask about our one-time installation service.', false],
    ]])
    @include('pages.sections.steps', ['eyebrow' => 'PAYING FOR YOUR PACKAGE', 'heading' => 'How operators pay RemitOva', 'cols' => 4, 'steps' => [
        ['Trial first', '14 days on Growth — no payment details needed.'],
        ['Choose a package', 'Pick monthly or annual from the console when the trial is near its end.'],
        ['Pay with M-Pesa or bank', 'STK Push, Paybill or bank transfer from the console; SnapCashPay settlement for Enterprise.'],
        ['Stay covered', 'Renewal reminders 72, 48 and 24 hours before expiry and a 72-hour grace period afterwards.'],
    ]])
    @include('pages.sections.cta-cards', ['ctas' => [['Start free for 14 days', 'Full Growth package, connect a router, sell a real bundle.', 'Create account', '/register'], ['Need more than Enterprise?', 'City-wide or multi-country networks: we tailor a package.', 'Talk to us', '/contact'], ['See every feature', 'Payments, routers, vouchers, notifications and reports.', 'See features', '/features']]])
  </main>
  @include('partials.site-footer')
</body></html>
