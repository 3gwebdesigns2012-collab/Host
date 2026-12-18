<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Guest checkout') }}</title>
  @include('partials.seo-meta', ['seoRobots' => 'noindex,nofollow,noarchive'])
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] ?? '/assets/remitova-logo.svg' }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css"><link rel="stylesheet" href="/isp/assets/shop/shop.css">
  <script src="/isp/assets/shop/storefront.js" defer></script>
</head>
<body class="shop-page">
  @include('partials.site-header', ['active' => 'shop'])
  <main class="shop-narrow-main shop-checkout-main">
    <nav class="shop-breadcrumb" aria-label="Breadcrumb"><a href="/isp/">Home</a><span>›</span><a href="/isp/shop">Shop</a><span>›</span><a href="/isp/shop/cart">Cart</a><span>›</span><span aria-current="page">Checkout</span></nav>
    <section class="shop-page-heading"><p class="shop-eyebrow">SECURE GUEST CHECKOUT</p><h1>Almost yours.</h1><p>No account or password needed. We will use your details only to process this order and contact you about delivery.</p></section>
    <div class="shop-checkout-gate" id="shopCheckoutGate" role="status" @if($checkoutReady) hidden @endif><b>Checkout is not open yet.</b><span>Delivery fee and service coverage must both be configured by the shop administrator first. Your cart will be saved here.</span></div>
    <div class="shop-checkout-layout">
      <form class="shop-checkout-form" id="shopCheckoutForm" data-checkout-ready="{{ $checkoutReady ? '1' : '0' }}" novalidate>
        <fieldset class="shop-form-section"><legend><span>1</span> Contact details</legend>
          <div class="shop-form-grid"><label>Full name<input name="customer_name" type="text" required minlength="2" maxlength="190" autocomplete="name"></label><label>Email address<input name="customer_email" type="email" required maxlength="190" autocomplete="email"></label><label>Phone number<input name="customer_phone" type="tel" required minlength="7" maxlength="40" autocomplete="tel" placeholder="07xx xxx xxx"></label></div>
        </fieldset>
        <fieldset class="shop-form-section"><legend><span>2</span> Delivery address</legend>
          <div class="shop-form-grid"><label>County / sub-county / town<select name="delivery_region" id="shopDeliveryRegion" required><option value="">Choose your delivery area</option>@foreach($deliveryRegions as $region)<option value="{{ $region }}">{{ $region }}</option>@endforeach</select></label><label class="shop-form-wide">Street, building and additional directions<textarea name="delivery_address" required minlength="5" maxlength="1500" rows="3" autocomplete="street-address" placeholder="Building, estate, street, landmark, floor or unit"></textarea></label></div>
          <p class="shop-inline-help" id="shopDeliveryFeeNote">@if($deliveryFeeMinor !== null)Delivery fee: KES {{ number_format($deliveryFeeMinor / 100) }}.@elseThe delivery fee will appear after the shop configures it.@endif Areas are available from the shop administrator settings.</p>
        </fieldset>
        <fieldset class="shop-form-section"><legend><span>3</span> Payment</legend>
          <p class="shop-inline-help shop-payment-mode-note">Choose Pay now with an enabled secure online gateway, or select payment on delivery.</p>
          <div class="shop-payment-options" id="shopPaymentOptions">
            @if($paymentMethods)
              @foreach($paymentMethods as $method)
                <label class="shop-payment-option">
                  <input type="radio" name="payment_method" value="{{ $method['code'] }}" required>
                  <span>
                    <strong>{{ $method['label'] }}</strong>
                    <small>
                      @if($method['code'] === 'cash_on_delivery')
                        Pay when your delivery arrives.
                      @elseif($method['code'] === 'mpesa_daraja' || $method['code'] === 'snapcashpay')
                        A secure payment request will be sent to your phone.
                      @else
                        Continue to the payment provider's secure page.
                      @endif
                    </small>
                  </span>
                </label>
              @endforeach
            @else
              <p class="shop-inline-help">No payment method is enabled yet. Contact the shop team.</p>
            @endif
          </div>
          <label class="shop-payment-phone" id="shopPaymentPhoneWrap" hidden>Mobile-money phone number<input name="payment_phone" type="tel" minlength="7" maxlength="40" autocomplete="tel" placeholder="07xx xxx xxx"><small>Used only for the M-Pesa or SnapCashPay prompt. Leave blank to use your contact phone.</small></label>
        </fieldset>
        <div class="shop-checkout-privacy">By placing this order, you agree to the <a href="/isp/terms">Terms of Service</a> and acknowledge our <a href="/isp/privacy">Privacy Policy</a>.</div>
        <p id="shopCheckoutError" class="shop-form-error" role="alert" hidden></p>
        <button class="shop-button shop-button-blue shop-button-full shop-place-order" type="submit" id="shopPlaceOrder" disabled>Place order</button>
        <p class="shop-checkout-account-note">No account is created. Your secure order link will be shown after submission and sent by email where available.</p>
      </form>
      <aside class="shop-order-summary shop-checkout-summary"><h2>Order summary</h2><div id="shopCheckoutItems" data-shop-checkout-items><p class="shop-loading">Loading your cart…</p></div><div class="shop-summary-line"><span>Subtotal</span><strong id="shopCheckoutSubtotal">KES 0</strong></div><div class="shop-summary-line"><span>Delivery</span><strong id="shopCheckoutDelivery">—</strong></div><div class="shop-summary-total"><span>Total</span><strong id="shopCheckoutTotal">KES 0</strong></div><a class="shop-continue-link" href="/isp/shop/cart">← Return to cart</a></aside>
    </div>
  </main>
  @include('partials.site-footer')
</body>
</html>
