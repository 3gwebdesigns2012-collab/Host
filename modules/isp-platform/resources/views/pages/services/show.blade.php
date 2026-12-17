<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title($service['title']) }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'services'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'actions' => [['View billing packages', '/packages', 'yellow'], ['Talk to us', '/contact', 'ghost']], 'crumb' => $crumb])

    <section class="section-wrap content-section"><div class="two-col">
      <div class="prose">
        <p class="eyebrow" style="color:#0754e8">WHAT YOU GET</p>
        <h2>{{ $service['title'] }} on RemitOva</h2>
        <p>{{ $lead }}</p>
        <ul>
          @foreach($bullets as $bullet)<li>{{ $bullet }}</li>@endforeach
        </ul>
        <p>Every {{ strtolower($service['title']) }} feature is included in the billing packages — <a href="/isp/packages">Starter, Growth and Enterprise</a> — together with M-Pesa, SnapCashPay, Airtel Money, card and voucher collections, branded captive portals and the reports your accountant needs.</p>
      </div>
      <aside class="side-nav"><h2>Billing services</h2>@foreach($serviceMenu as $item)<a href="{{ $item['href'] }}"@if($item['href'] === '/services/'.$service['slug']) aria-current="page" @endif><b>{{ $item['icon'] }}</b><span>{{ $item['label'] }}</span></a>@endforeach</aside>
    </div></section>

    @include('pages.sections.steps', ['eyebrow' => 'HOW IT WORKS', 'heading' => 'How '.$service['title'].' works', 'sub' => 'Four steps, no manual intervention after setup.', 'cols' => 4, 'steps' => $steps])

    @include('pages.sections.feature-grid', ['eyebrow' => 'WORKS WITH', 'heading' => 'Payments and equipment', 'sub' => 'Mix and match — enable only the channels you have credentials for.', 'cols' => 4, 'cards' => [
        ['icon' => '₣', 'title' => 'M-Pesa', 'body' => 'STK Push, Paybill and Till with automatic activation on confirmation.'],
        ['icon' => 'Ⓢ', 'title' => 'SnapCashPay', 'body' => 'Wallet collections and payouts with per-transaction reconciliation.'],
        ['icon' => '◎', 'title' => 'Cards & Airtel Money', 'body' => 'Visa, Mastercard and Airtel Money through Paystack, PayHero, Kopo Kopo and IntaSend.'],
        ['icon' => '⌁', 'title' => 'MikroTik RouterOS', 'body' => 'Hotspot and PPPoE on RouterOS v6 and v7, synced over the router API.'],
    ]])

    @include('pages.sections.faq', ['eyebrow' => 'QUESTIONS', 'heading' => 'Frequently asked questions', 'faqs' => $faq, 'id' => 'faq'])

    @include('pages.sections.cta-cards', ['ctas' => [['Start free for 14 days', 'Full platform on a trial — connect a router and sell real bundles before paying.', 'Create account', '/register'], ['Compare packages', 'Limits, prices and everything included, side by side.', 'See pricing', '/pricing'], ['Talk to an engineer', 'Tell us about your sites and routers; we will recommend a setup.', 'Contact us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body>
</html>
