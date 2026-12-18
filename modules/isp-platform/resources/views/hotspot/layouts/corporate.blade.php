@include('hotspot.partials.head', ['brand' => $brand, 'slug' => $slug])
<div class="hs-wrap">
  <header class="hs-top">@include('hotspot.partials.logo')@include('hotspot.partials.contact')</header>
  @include('hotspot.partials.trust', ['brand' => $brand])
  <div class="hs-title-band"><h1 class="hs-title">{{ $brand['headline'] ?? 'Get Online' }}</h1></div>
  <div class="hs-kpis"><div><b>M-Pesa</b><small>STK Push</small></div><div><b>24/7</b><small>Support</small></div><div><b>Instant</b><small>Activation</small></div></div>
  <p class="hs-intro-line">Select a plan below. Payment is confirmed instantly and access starts immediately.</p>
  <section class="hs-card hs-packages-card">
    <div class="hs-section-pill"><span>Packages</span></div>
    @include('hotspot.partials.packages')
    @if(!empty($brand['advert']))<div class="hs-advert">{!! nl2br(e($brand['advert'])) !!}</div>@endif
  </section>
  <div class="hs-body hs-body-2">
    <section class="hs-card"><div id="shop"><p id="shopName" class="hs-note">Choose a package, then pay.</p><div class="hs-section-pill"><span>Pay</span></div>@include('hotspot.partials.form')</div></section>
    <section class="hs-card">@include('hotspot.partials.redeem')</section>
  </div>
  @include('hotspot.partials.active')
</div>
@include('hotspot.partials.foot', ['brand' => $brand])
