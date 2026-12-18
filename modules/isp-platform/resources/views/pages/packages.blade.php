<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Internet billing packages') }}</title>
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
      $limits = ['routers' => 'MikroTik routers', 'sales_points' => 'Sales points', 'clients' => 'Customers', 'sms_monthly' => 'SMS per month'];
    @endphp
    <section class="package-section inner-packages store" id="plans">
      <div class="section-heading store-head"><p class="eyebrow">CHOOSE A PACKAGE</p><h2>Internet billing packages for your network</h2><p>Flat prices in Kenya Shillings, every billing service included — hotspot, WLAN/PPPoE, payments, vouchers, portal, notifications and reports. Start on the 14-day free trial and pay from the console with M-Pesa, card, PayPal, SnapCashPay or bank when it ends; switch packages any time.</p><p class="store-tip">Tip: start free, connect your MikroTik and sell a real bundle before you pay a shilling.</p></div>
      @if($monthly === [] && $annual === [])
      <p>Package prices are being updated — contact us for current pricing.</p>
      @else
      <div class="store-tabs" role="tablist" aria-label="Billing period">
        @if($monthly !== [])<button type="button" role="tab" class="store-tab active" data-store-tab="monthly" aria-selected="true">Monthly</button>@endif
        @if($annual !== [])<button type="button" role="tab" class="store-tab{{ $monthly === [] ? ' active' : '' }}" data-store-tab="annual" aria-selected="{{ $monthly === [] ? 'true' : 'false' }}">Annual <small>2 months free</small></button>@endif
      </div>
      @foreach(['monthly' => $monthly, 'annual' => $annual] as $period => $plans)
      @if($plans !== [])
      <div class="package-cards store-grid" data-store-panel="{{ $period }}"@if($period === 'annual' && $monthly !== []) hidden @endif>
        @foreach($plans as $plan)
        <article class="store-card{{ $plan->featured ? ' featured-plan' : '' }}>@if($plan->featured)<span class="popular-label store-badge">BEST VALUE</span>@endif<div class="store-card-top"><span class="plan-icon" aria-hidden="true">{{ $plan->icon ?: '▣' }}</span><h3>{{ $plan->name }}</h3><p class="store-desc">{{ $plan->headline }}</p></div><div class="plan-price store-price">{{ $plan->price_label }} <small>/ {{ $plan->period_label }} · excl. VAT</small></div><ul>@foreach(array_slice($plan->features, 0, 5) as $feature)<li>{{ $feature }}</li>@endforeach</ul><a href="/packages/{{ $plan->slug }}" class="button {{ $plan->featured ? 'yellow' : 'blue' }}">Choose {{ $plan->name }} →</a><div class="store-tag">{{ strtoupper($site['brand']['name'] ?? 'RemitOva') }} · billed {{ $period }}</div></article>
        @endforeach
      </div>
      @endif
      @endforeach
      @endif
    </section>

    @php
      $compareRows = [
        ['Price'] + array_map(fn($p) => $p->price_label.' / '.$p->period_label, $monthly),
        ['Best for'] + array_map(fn($p) => $p->headline, $monthly),
      ];
      foreach ($limits as $key => $label) {
          $compareRows[] = array_merge([$label], array_map(fn($p) => isset($p->limits[$key]) && $p->limits[$key] !== '' ? number_format((int)$p->limits[$key]) : 'Unlimited', $monthly));
      }
      $compareRows = array_merge($compareRows, [
        ['Payments'] + array_map(fn() => 'M-Pesa, SnapCashPay, Airtel Money, cards, bank, vouchers', $monthly),
        ['Branded captive portal'] + array_map(fn() => '50+ templates', $monthly),
        ['SMS & WhatsApp receipts'] + array_map(fn() => true, $monthly),
        ['Invoices & KRA eTIMS'] + array_map(fn() => true, $monthly),
        ['Team roles & campaigns'] + array_map(fn($p) => $p->sort_order >= 2 ? true : '—', $monthly),
        ['API, webhooks & RADIUS'] + array_map(fn($p) => $p->sort_order >= 3 ? true : '—', $monthly),
      ]);
      $featuredIndex = null;
      foreach ($monthly as $i => $p) { if ($p->featured) { $featuredIndex = $i + 1; break; } }
    @endphp
    @include('pages.sections.pricing-table', ['pricing' => [
      'eyebrow' => 'COMPARE LIMITS',
      'heading' => 'What each package includes',
      'sub' => 'Limits are generous on purpose: most operators never reach them. Need more? Enterprise is tailored to your network.',
      'columns' => array_merge(['Package'], array_map(fn($p) => $p->name, $monthly)),
      'featured_col' => $featuredIndex,
      'rows' => $compareRows,
    ]])

    @include('pages.sections.feature-grid', ['eyebrow' => 'INCLUDED IN EVERY PACKAGE', 'heading' => 'Not extra-cost add-ons — part of the package', 'cols' => 4, 'cards' => [
        ['icon' => '₣', 'title' => 'M-Pesa & SnapCashPay', 'body' => 'STK Push, Paybill, Till and SnapCashPay collections with automatic activation and reconciliation.', 'href' => '/services/payments', 'label' => 'How payments work'],
        ['icon' => '⌁', 'title' => 'Router automation', 'body' => 'Hotspot and PPPoE accounts created, throttled and removed on your MikroTik as bundles start and end.', 'href' => '/services/hotspot-billing', 'label' => 'Hotspot billing'],
        ['icon' => '◉', 'title' => 'Branded portal', 'body' => 'Your logo, colours, bundles and support line on the page customers see when they connect.', 'href' => '/services/captive-portal', 'label' => 'Captive portal'],
        ['icon' => '♧', 'title' => 'Receipts & reminders', 'body' => 'SMS and WhatsApp receipts, expiry and renewal reminders, suspension notices — templated and logged.', 'href' => '/services/notifications', 'label' => 'Notifications'],
    ]])

    @include('pages.sections.info-list', ['infoEyebrow' => 'FAIR TERMS', 'infoHeading' => 'Simple, predictable terms', 'info' => [
        ['No revenue share', 'Your bundle prices and your customers\' payments are entirely yours; RemitOva charges a flat package fee only.', true],
        ['72-hour grace period', 'If your package expires you keep working for 72 hours while we remind you by SMS and e-mail before anything is suspended.', true],
        ['Change package any time', 'Upgrade or downgrade from the console; the new package applies from the next billing date.', true],
        ['Cancel when you want', 'Monthly packages can be cancelled at any time; annual packages run to the end of the paid year.', true],
    ]])

    @include('pages.sections.faq', ['eyebrow' => 'PACKAGES', 'heading' => 'Billing package questions', 'id' => 'faq', 'faqs' => [
        ['What is an internet billing package?', 'It is the RemitOva subscription you pay to run billing for your network — hotspot, WLAN or PPPoE. It is not an internet bundle: you buy bandwidth from your upstream provider and sell it to customers in bundles you price yourself.'],
        ['Is there a free trial?', 'Yes — 14 days on the Growth package with a router connected, so you can sell real bundles before choosing a package.'],
        ['How do I pay for my package?', 'From your console with M-Pesa STK Push or Paybill, or by bank transfer. SnapCashPay settlement is available for Enterprise operators.'],
        ['What happens when my package expires?', 'We remind you 72, 48 and 24 hours before expiry. After expiry you have a 72-hour grace period to pay; only then is the account suspended. Paying reactivates it instantly and nothing is deleted.'],
        ['Can I add more routers than my package allows?', 'Move up to the next package from the console at any time; prorating is handled on the next invoice.'],
    ]])

    @include('pages.sections.cta-cards', ['ctas' => [['Start your free trial', 'Full Growth package for 14 days, no card required.', 'Create account', '/register'], ['Need a custom package?', 'City-wide network, ISP or franchise? We will size it with you.', 'Talk to sales', '/contact'], ['Compare everything', 'Full feature and limit comparison on one page.', 'See pricing', '/pricing']]])
  </main>
  @include('partials.site-footer')
  <script nonce="{{ request()->attributes->get('csp_nonce') }}">document.querySelectorAll('[data-store-tab]').forEach(function(b){b.onclick=function(){document.querySelectorAll('[data-store-tab]').forEach(function(x){var on=x===b;x.classList.toggle('active',on);x.setAttribute('aria-selected',on?'true':'false')});document.querySelectorAll('[data-store-panel]').forEach(function(p){p.hidden=p.dataset.storePanel!==b.dataset.storeTab})}});</script>
</body>
</html>
