<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Your shop cart') }}</title>
  @include('partials.seo-meta', ['seoRobots' => 'noindex,nofollow,noarchive'])
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] ?? '/assets/remitova-logo.svg' }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css"><link rel="stylesheet" href="/isp/assets/shop/shop.css">
  <script src="/isp/assets/shop/storefront.js" defer></script>
</head>
<body class="shop-page">
  @include('partials.site-header', ['active' => 'shop'])
  <main class="shop-narrow-main">
    <nav class="shop-breadcrumb" aria-label="Breadcrumb"><a href="/isp/">Home</a><span>›</span><a href="/isp/shop">Shop</a><span>›</span><span aria-current="page">Cart</span></nav>
    <section class="shop-page-heading"><p class="shop-eyebrow">YOUR BASKET</p><h1>Shopping cart</h1><p>Your cart is saved in this browser. No account is required to place an order.</p></section>
    <div class="shop-cart-layout">
      <section class="shop-cart-items-panel"><div id="shopCartItems" data-shop-cart-items aria-live="polite"><p class="shop-loading">Loading your cart…</p></div><p class="shop-cart-footnote">Prices are refreshed from the shop catalogue. Inventory will be checked again before an order is accepted.</p></section>
      <aside class="shop-order-summary" id="shopCartSummary"><h2>Order summary</h2><div class="shop-summary-line"><span>Items</span><strong id="shopCartSubtotal">KES 0</strong></div><div class="shop-summary-line"><span>Delivery</span><span id="shopCartDelivery">Calculated at checkout</span></div><div class="shop-summary-total"><span>Estimated total</span><strong id="shopCartTotal">KES 0</strong></div><p class="shop-summary-hint" id="shopCartGate">Delivery fee and covered areas are checked before checkout.</p><a id="shopCartCheckout" class="shop-button shop-button-checkout shop-button-full" href="/isp/shop/checkout">Proceed to checkout</a><a class="shop-continue-link" href="/isp/shop">← Continue shopping</a></aside>
    </div>
  </main>
  @include('partials.site-footer')
</body>
</html>
