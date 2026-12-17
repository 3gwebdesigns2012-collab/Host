<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ $site['seo']['home_title'] }}</title>
  @include('partials.seo-meta', ['seoTitle' => $site['seo']['home_title'], 'seoDescription' => $site['seo']['home_description']])

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'home'])
  @php
    $c = $site['content'];
    $checks = \App\Support\SiteContent::lines($c['hero_checks'] ?? [], 4);
    $ribbon = array_slice(array_values(array_filter((array)($c['ribbon'] ?? []), fn($r) => is_array($r) && count($r) >= 2)), 0, 5);
    $whyCards = array_slice(array_values(array_filter((array)($c['why_cards'] ?? []), fn($r) => is_array($r) && count($r) >= 3)), 0, 4);
    $faqs = array_slice(array_values(array_filter((array)($c['faq'] ?? []), fn($r) => is_array($r) && count($r) >= 2)), 0, 10);
    $payMethods = \App\Support\SiteContent::lines($c['pay_methods'] ?? [], 8);
    $homePlans = array_values(array_filter($billingPackages ?? [], fn($p) => $p->billing_period === 'monthly'));
    $homePlans = array_slice($homePlans, 0, 3);
  @endphp
  <main>
    <section class="hero" aria-labelledby="hero-title"><div class="hero-shade"></div><div class="hero-copy"><p class="eyebrow">{{ $c['hero_eyebrow'] }}</p><h1 id="hero-title">{{ $c['hero_title'] }}<br><em>{{ $c['hero_accent'] }}</em></h1><p class="hero-lead">{{ $c['hero_lead'] }}</p><ul class="hero-checks">@foreach($checks as $check)<li>{{ $check }}</li>@endforeach</ul><div class="hero-actions"><a class="button yellow" href="{{ $c['hero_primary_cta_href'] }}">{{ $c['hero_primary_cta_label'] }} <b>→</b></a><a class="button ghost" href="{{ $c['hero_secondary_cta_href'] }}">{{ $c['hero_secondary_cta_label'] }}</a></div><div class="trusted"><span class="shield">✓</span> Billing for hotspots, WLAN networks and small ISPs across Kenya</div></div><div class="hero-caption">{{ trim(explode('|', $c['hero_caption'], 2)[0]) }} <strong>{{ trim(explode('|', $c['hero_caption'], 2)[1] ?? '') }}</strong></div></section>
    <div class="benefit-ribbon">@foreach($ribbon as $item)<div><b @if($loop->last) class="green" @endif>{{ $item[0] }}</b><span>{{ $item[1] }}</span></div>@endforeach</div>
    <section class="services-layout section-wrap" id="services"><aside class="services-menu"><h2>{{ $c['services_title'] }}</h2><p>{{ $c['services_lead'] }}</p>@foreach($serviceMenu as $item)<a href="{{ $item['href'] }}"><b>{{ $item['icon'] }}</b><span><strong>{{ $item['label'] }}</strong><small>{{ $item['small'] }}</small></span>›</a>@endforeach</aside>
      <section class="service-grid"><div class="section-heading"><p class="eyebrow">{{ $c['services_eyebrow'] }}</p><h2>{{ $c['services_title'] }}</h2><p>{{ $c['services_lead'] }}</p></div><div class="tiles">@foreach(\App\Support\SiteMenu::SERVICES as $service)<article><b>{{ $service['icon'] }}</b><h3>{{ $service['title'] }}</h3><p>{{ $service['blurb'] }}</p><a href="/services/{{ $service['slug'] }}">Learn more →</a></article>@endforeach</div></section>
    </section>
    <section class="package-section" id="packages"><div class="section-heading"><p class="eyebrow">{{ $c['packages_eyebrow'] }}</p><h2>{{ $c['packages_title'] }}</h2><p>{{ $c['packages_lead'] }}</p></div><div class="package-cards">@foreach($homePlans as $plan)<article @if($plan->featured) class="featured-plan" @endif>@if($plan->featured)<span class="popular-label">MOST POPULAR</span>@endif<div class="plan-icon">{{ $plan->icon ?: '▣' }}</div><h3>{{ $plan->name }}</h3><div class="plan-price">{{ $plan->price_label }} <small>/ {{ $plan->period_label }}</small></div><p>{{ $plan->headline }}</p><ul>@foreach(array_slice($plan->features, 0, 4) as $feature)<li>{{ $feature }}</li>@endforeach</ul><a href="/packages/{{ $plan->slug }}" class="button @if($plan->featured) yellow @else blue @endif">See {{ $plan->name }} package →</a></article>@endforeach @if($homePlans === [])<article><div class="plan-icon">▣</div><h3>Billing packages</h3><p>Starter, Growth and Enterprise — flat monthly or annual pricing per package.</p><ul><li>No revenue share</li><li>Cancel or switch any time</li><li>14-day free trial</li></ul><a href="/isp/packages" class="button blue">See billing packages →</a></article>@endif</div><p style="text-align:center;margin-top:14px"><a href="/isp/pricing" class="more">Compare all billing packages →</a></p></section>
    <section class="billing-band" id="billing"><div><p class="eyebrow">{{ $c['billing_eyebrow'] }}</p><h2>{{ $c['billing_title'] }}</h2><p>{{ $c['billing_lead'] }}</p><a class="button yellow" href="{{ $c['billing_cta_href'] }}">{{ $c['billing_cta_label'] }} →</a></div><div class="pay-card"><div class="pay-phone">✓</div><strong>{{ $c['billing_card_title'] }}</strong><p>{{ $c['billing_card_text'] }}</p><div class="pay-methods">@foreach($payMethods as $method)<span>{{ $method }}</span>@endforeach</div></div></section>
    @include('pages.sections.steps', ['eyebrow' => 'HOW '.mb_strtoupper($site['brand']['name']).' WORKS', 'heading' => 'From first login to paid bundle in four steps', 'sub' => 'No till, no notebook, no late-night phone calls — your hotspot sells itself.', 'cols' => 4, 'steps' => [
        ['Register and connect your router', 'Create an operator account, add your MikroTik (hotspot or PPPoE) API details and let RemitOva prepare the profiles and walled garden.'],
        ['Create your bundles', 'Price minutes, hours, days, GB caps or monthly plans in KES. Add speed tiers and fair-usage limits per bundle.'],
        ['Customers pay on your portal', 'They connect to your Wi-Fi, land on your branded page, pick a bundle and pay with M-Pesa STK Push, SnapCashPay, Airtel Money, card or a voucher.'],
        ['Access switches on instantly', 'RemitOva confirms the payment, creates the router account and the customer is online. On expiry they are returned to your portal to renew.'],
    ], 'id' => 'how-it-works'])
    <section class="why-section section-wrap" id="about"><div class="section-heading"><p class="eyebrow">{{ $c['why_eyebrow'] }}</p><h2>{{ $c['why_title'] }}</h2><p>{{ $c['why_lead'] }}</p></div><div class="why-grid">@foreach($whyCards as $card)<article>{{ $card[0] }}<h3>{{ $card[1] }}</h3><p>{{ $card[2] }}</p></article>@endforeach</div></section>
    <section class="support-section" id="support"><div class="section-heading"><p class="eyebrow">HERE TO HELP</p><h2>Frequently Asked Questions</h2></div><div class="faq-list">@foreach($faqs as $faq)<details @if($loop->first) open @endif><summary>{{ $faq[0] }}</summary><p>{{ $faq[1] }}</p></details>@endforeach</div></section>
    <section class="cta-strip" id="contact"><div><h2>{{ $c['cta_title'] }}</h2><p>{{ $c['cta_lead'] }}</p></div><a class="button yellow" href="{{ $c['cta_href'] }}">{{ $c['cta_label'] }} →</a></section>
  </main>
  @include('partials.site-footer')
</body></html>
