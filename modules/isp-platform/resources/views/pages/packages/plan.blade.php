<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title($plan->name.' billing package') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'packages'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])

    <section class="package-section inner-packages" id="package"><div class="package-cards" style="grid-template-columns:1fr;max-width:520px;margin:0 auto">
      <article @if($plan->featured) class="featured-plan" @endif>@if($plan->featured)<span class="popular-label">MOST POPULAR</span>@endif<div class="plan-icon">{{ $plan->icon ?: '▣' }}</div><h3>{{ $plan->name }}</h3><div class="plan-price">{{ $plan->price_label }} <small>/ {{ $plan->period_label }} · excl. VAT</small></div><p>{{ $plan->summary }}</p>
        <ul>@foreach($plan->features as $feature)<li>{{ $feature }}</li>@endforeach</ul>
        <a href="/register?plan={{ rawurlencode($plan->slug) }}" class="button @if($plan->featured) yellow @else blue @endif">Choose {{ $plan->name }} →</a></article>
    </div></section>

    @include('pages.sections.pricing-table', ['pricing' => [
      'eyebrow' => 'PACKAGE LIMITS',
      'heading' => 'What the '.$plan->name.' package allows',
      'sub' => 'Limits apply to your whole operator account across all sites.',
      'columns' => ['Resource', 'Included'],
      'rows' => [
        ['MikroTik routers', isset($plan->limits['routers']) ? number_format((int)$plan->limits['routers']) : 'Unlimited'],
        ['Sales points / sites', isset($plan->limits['sales_points']) ? number_format((int)$plan->limits['sales_points']) : 'Unlimited'],
        ['Customers', isset($plan->limits['clients']) ? number_format((int)$plan->limits['clients']) : 'Unlimited'],
        ['SMS per month', isset($plan->limits['sms_monthly']) ? number_format((int)$plan->limits['sms_monthly']).' (provider charges apply)' : 'Unlimited'],
        ['Billing services', 'All eight — hotspot, WLAN/PPPoE, payments, vouchers, portal, customer portal, notifications, reports'],
        ['Payment channels', 'M-Pesa STK, Paybill, Till, SnapCashPay, Airtel Money, Visa / Mastercard, bank, vouchers'],
        ['Support', $plan->billing_period === 'annual' ? 'Priority support on WhatsApp and e-mail' : 'E-mail and ticket support'],
      ],
    ]])

    @include('pages.sections.steps', ['eyebrow' => 'GETTING STARTED', 'heading' => 'Live on '.$plan->name.' in four steps', 'cols' => 4, 'steps' => [
        ['Create your account', 'Register as an operator — your 14-day trial starts immediately.'],
        ['Connect your router', 'Add the MikroTik API details for your hotspot or PPPoE router; profiles and the portal redirect are prepared for you.'],
        ['Set your bundles', 'Create bundles and prices in KES; brand the captive portal with your logo and contacts.'],
        ['Pay for the package', 'When the trial ends, pay for '.$plan->name.' from the console with M-Pesa and keep selling without interruption.'],
    ]])

    @include('pages.sections.info-list', ['infoEyebrow' => 'TERMS', 'infoHeading' => 'What you can count on', 'info' => [
        ['No revenue share', 'Keep 100% of what your customers pay — RemitOva charges the package fee only.', true],
        ['72-hour grace period', 'After expiry you keep working for 72 hours while we remind you by SMS and e-mail; nothing is deleted.', true],
        ['Switch packages any time', 'Upgrade or downgrade from the console; the change applies from the next invoice.', true],
        ['Your data stays yours', 'Customers, payments and reports can be exported at any time.', true],
    ]])

    @include('pages.sections.faq', ['eyebrow' => 'QUESTIONS', 'heading' => $plan->name.' package questions', 'id' => 'faq', 'faqs' => [
        ['Is '.$plan->name.' a bundle of internet?', 'No. RemitOva sells billing packages: the software that bills your customers for the internet you provide. Bandwidth comes from your upstream provider.'],
        ['What happens after the 14-day trial?', 'You choose a package and pay from the console. If you do nothing, we remind you and after a 72-hour grace period the account is suspended — never deleted — until you pay.'],
        ['Can I pay annually?', $plan->billing_period === 'annual' ? 'You already are — annual packages give two months free compared with twelve monthly payments.' : 'Yes, the annual version of this package gives two months free.'],
        ['Do I need a MikroTik router?', 'For automatic access, yes — any RouterOS v6 or v7 router. You can also start with vouchers and manual payments while you source one.'],
    ]])

    @include('pages.sections.cta-cards', ['ctas' => [['Start your free trial', 'No card, no commitment — pick a package, verify your account and pay when you are ready.', 'Create account', '/register?plan='.rawurlencode($plan->slug)], ['Compare packages', 'See every limit side by side.', 'See pricing', '/pricing'], ['Talk to us', 'Not sure which package fits? Tell us about your network.', 'Contact us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body></html>
