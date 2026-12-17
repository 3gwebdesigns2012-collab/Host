@include('hotspot.partials.head', ['brand' => $brand, 'slug' => $slug])
<div class="hs-wrap">
  <header class="hs-top">@include('hotspot.partials.logo')@include('hotspot.partials.contact')</header>
  @include('hotspot.partials.trust', ['brand' => $brand])
  <div class="hs-title-band"><h1 class="hs-title">{{ $brand['headline'] ?? 'Get Online' }}</h1></div>
  <aside class="hs-concierge"><b>Concierge</b><span>Need help connecting? Call the front desk or WhatsApp us — we answer around the clock.</span>@if(!empty($brand['phone']))<span>☎ {{ $brand['phone'] }}</span>@endif @if(!empty($brand['address']))<span>⌖ {{ $brand['address'] }}</span>@endif</aside>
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
