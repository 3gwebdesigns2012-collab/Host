@include('hotspot.partials.head', ['brand' => $brand, 'slug' => $slug])
<div class="hs-wrap">
  <header class="hs-top">@include('hotspot.partials.logo')@include('hotspot.partials.contact')</header>
  @include('hotspot.partials.trust', ['brand' => $brand])
  <div class="hs-title-band"><h1 class="hs-title">{{ $brand['headline'] ?? 'Get Online' }}</h1></div>
  <div class="hs-advert hs-advert-lead"><b>{{ $brand['advert'] ?: 'Welcome to '.$brand['business_name'].' — fast Wi-Fi, fair prices.' }}</b><small>{{ $brand['tagline'] }}@if(!empty($brand['address'])) · {{ $brand['address'] }}@endif</small></div>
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
