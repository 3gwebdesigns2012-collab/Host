<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title($seoTitle ?? $product->name) }}</title>
  @include('partials.seo-meta')
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] ?? '/assets/remitova-logo.svg' }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css"><link rel="stylesheet" href="/isp/assets/shop/shop.css">
  <script src="/isp/assets/shop/storefront.js" defer></script>
</head>
<body class="shop-page">
  @include('partials.site-header', ['active' => 'shop'])
  <main class="shop-product-main">
    <nav class="shop-breadcrumb" aria-label="Breadcrumb"><a href="/isp/">Home</a><span>›</span><a href="/isp/shop">Shop</a><span>›</span><span aria-current="page">{{ $product->name }}</span></nav>
    <section class="shop-product-detail" data-product-id="{{ $product->id }}">
      <div class="shop-gallery">
        <div class="shop-gallery-main"><img id="shopGalleryMain" src="{{ $product->images[0] ?? '' }}" alt="{{ $product->name }} product image 1" width="720" height="720"></div>
        <div class="shop-gallery-thumbs" aria-label="Product photos">
          @foreach($product->images as $imageIndex => $image)<button type="button" class="shop-thumb {{ $imageIndex === 0 ? 'is-active' : '' }}" data-shop-gallery-image data-src="{{ $image }}" data-alt="{{ $product->name }} product image {{ $imageIndex + 1 }}" aria-label="Show product image {{ $imageIndex + 1 }}"><img src="{{ $image }}" alt="" loading="lazy" width="90" height="90"></button>@endforeach
        </div>
      </div>
      <div class="shop-product-copy">
        <p class="shop-card-category">{{ $product->category }} <span>·</span> {{ $product->brand }}</p>
        <p class="shop-eyebrow">REMITOVA SHOP · {{ $product->sku }}</p>
        <h1>{{ $product->name }}</h1>
        <p class="shop-product-summary">{{ $product->summary }}</p>
        <div class="shop-detail-price"><strong>KES {{ number_format($product->price_minor / 100) }}</strong><span>Shop price</span></div>
        @php $shopPriceDifference = (int) ($product->markup_minor ?? 100000); @endphp
        <div class="shop-reference-box"><div><span>Jumia Kenya reference</span><strong>KES {{ number_format(($product->reference_price_minor ?? 0) / 100) }}</strong></div><div><span>Price difference</span><strong>{{ $shopPriceDifference < 0 ? '−' : '+' }} KES {{ number_format(abs($shopPriceDifference) / 100) }}</strong></div><a href="{{ $product->price_source_url }}" target="_blank" rel="noopener noreferrer">Open reference listing ↗</a><small>Reference checked {{ $product->price_checked_at ? \Illuminate\Support\Carbon::parse($product->price_checked_at)->format('j M Y') : 'date not recorded' }}. Jumia prices may change.</small></div>
        @if(!$product->stock_verified)<div class="shop-inventory-warning" role="status"><b>Inventory confirmation pending</b><p>The starter quantity has not been physically verified. You may save the item in your cart, but we are not accepting orders until an administrator confirms availability.</p><a href="/isp/contact">Ask us about this product →</a></div>@elseif($product->stock_on_hand > 0)<p class="shop-stock-available">In stock · {{ $product->stock_on_hand }} confirmed units</p>@else<p class="shop-stock-unavailable">Currently out of stock</p>@endif
        <div class="shop-quantity-row"><label for="shopProductQuantity">Quantity</label><input id="shopProductQuantity" type="number" min="1" max="10" value="1" inputmode="numeric" {{ $product->stock_verified && $product->stock_on_hand < 1 ? 'disabled' : '' }}></div>
        @if(!$product->stock_verified || $product->stock_on_hand > 0)<button type="button" class="shop-button shop-button-blue shop-add-large" data-shop-add data-product-id="{{ $product->id }}" data-name="{{ $product->name }}" data-price="{{ $product->price_minor }}" data-image="{{ $product->images[0] ?? '' }}">Add to cart</button>@else<a class="shop-button shop-button-muted shop-add-large" href="/isp/contact">Ask about availability</a>@endif
        <p class="shop-guest-note">Guest checkout · No customer account needed · You will enter your delivery details at checkout.</p>
      </div>
    </section>
    <section class="shop-description-panel"><p class="shop-eyebrow">PRODUCT DETAILS</p><h2>About this product</h2><div class="shop-description">{!! nl2br(e($product->description)) !!}</div><p class="shop-disclaimer">Network compatibility and performance vary by carrier, equipment and location. Please confirm requirements for your setup before ordering.</p></section>
    <section class="shop-purchase-note shop-product-note"><div><p class="shop-eyebrow">DELIVERY & SUPPORT</p><h2>Have a question before ordering?</h2><p>We can help you check device compatibility and current delivery coverage.</p></div><a class="shop-button shop-button-outline-dark" href="/isp/contact">Contact the team</a></section>
  </main>
  @include('partials.site-footer')
</body>
</html>
