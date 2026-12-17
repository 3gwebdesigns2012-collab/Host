@include('hotspot.partials.head', ['brand' => $brand, 'slug' => $slug])
<div class="hs-wrap">
  <header class="hs-top">@include('hotspot.partials.logo')@include('hotspot.partials.contact')</header>
  @include('hotspot.partials.trust', ['brand' => $brand])
  <div class="hs-title-band"><h1 class="hs-title">{{ $brand['headline'] ?? 'Get Online' }}</h1></div>
  <section class="hs-voucher-box">
    <div class="hs-voucher-copy"><span class="hs-badge">Scratch card</span><h2>Already have a code?</h2><p>Enter the code from your voucher and your mobile number. Access starts immediately.</p>
      <div class="hs-steps"><div><span>1</span>Buy a card at the shop or from an agent</div><div><span>2</span>Scratch to reveal the code</div><div><span>3</span>Enter it here — you are online</div></div></div>
    <form id="redeemForm" novalidate><label for="code">Voucher code</label><input name="code" id="code" class="hs-code" required minlength="10" maxlength="24" autocomplete="one-time-code" placeholder="XXXX-XXXX-XXXX"><label for="vphone">Mobile number</label><input name="phone" id="vphone" required minlength="7" maxlength="32" autocomplete="tel" placeholder="07…"><label for="vname">Name (optional)</label><input name="name" id="vname" maxlength="120" autocomplete="name"><button class="hs-btn hs-cta" type="submit">Redeem voucher</button></form>
  </section>
  <section class="hs-card hs-packages-card">
    <div class="hs-section-pill"><span>Packages</span></div>
    @include('hotspot.partials.packages')
    @if(!empty($brand['advert']))<div class="hs-advert">{!! nl2br(e($brand['advert'])) !!}</div>@endif
  </section>
  <div class="hs-body">
    <section class="hs-card"><div id="shop"><p id="shopName" class="hs-note">Choose a package, then pay.</p><div class="hs-section-pill"><span>Pay</span></div>@include('hotspot.partials.form')</div></section>
  </div>
  @include('hotspot.partials.active')
</div>
@include('hotspot.partials.foot', ['brand' => $brand])
