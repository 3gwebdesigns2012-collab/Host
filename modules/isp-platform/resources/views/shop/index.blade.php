<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title($seoTitle ?? 'Shop routers and accessories') }}</title>
  @include('partials.seo-meta')
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] ?? '/assets/remitova-logo.svg' }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css"><link rel="stylesheet" href="/isp/assets/shop/shop.css">
  <script src="/isp/assets/shop/storefront.js" defer></script>
</head>
<body class="shop-page">
  @include('partials.site-header', ['active' => 'shop'])
  <main>
    <section class="shop-hero">
      <div class="shop-hero-inner">
        <div><p class="shop-eyebrow">REMITOVA SHOP · KENYA</p><h1>Wi-Fi gear that<br><em>gets you connected.</em></h1><p class="shop-lead">Routers, 4G modems and practical network accessories selected for home, work and travel.</p><div class="shop-hero-actions"><a class="shop-button shop-button-yellow" href="#shop-products">Browse products</a><a class="shop-button shop-button-outline" href="/isp/shop/cart">View cart <span data-shop-cart-count>0</span></a></div><div class="shop-trust"><span>✓ Guest checkout</span><span>✓ Secure provider payments</span><span>✓ Official receipt after payment</span></div></div>
        <div class="shop-hero-card"><span class="shop-hero-icon" aria-hidden="true">⌁</span><strong>Right equipment.<br>Clear pricing.</strong><p>Each listing links to its Jumia Kenya reference price. New listings start at reference + KES 1,000.</p><a href="#shop-products">See all {{ number_format($products->total()) }} products →</a></div>
      </div>
    </section>
    <section class="shop-benefit-row" aria-label="Shop information"><div><b>01</b><span><strong>Real product listings</strong><small>Product pages include their market-price source.</small></span></div><div><b>02</b><span><strong>No account required</strong><small>Place an order with your contact and delivery details.</small></span></div><div><b>03</b><span><strong>Local support</strong><small>Ask us before ordering if you need help choosing.</small></span></div></section>
    <section class="shop-section" id="shop-products">
      <div class="shop-section-heading"><div><p class="shop-eyebrow">SHOP THE RANGE</p><h2>Routers, modems & accessories</h2><p>Prices are shown in Kenya shillings. Market prices can change; always check the linked listing.</p></div><a class="shop-cart-link" href="/isp/shop/cart">Cart <span data-shop-cart-count>0</span> <b aria-hidden="true">→</b></a></div>
      <form class="shop-filter-bar" method="get" action="/isp/shop" role="search" aria-label="Search shop products">
        <label for="shopCategoryFilter">Category</label><select id="shopCategoryFilter" name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category }}" @selected($selectedCategory === $category)>{{ $category }}</option>@endforeach</select>
        <label class="shop-search-label" for="shopSearch">Search products</label><input id="shopSearch" name="q" type="search" value="{{ $search }}" maxlength="120" placeholder="Router, modem, extender…" autocomplete="off">
        <button type="submit" class="shop-button shop-button-blue">Search</button>@if($search !== '' || $selectedCategory !== '')<a class="shop-filter-reset" href="/isp/shop">Clear</a>@endif
        <span class="shop-result-count" id="shopResultCount" aria-live="polite">
          @if($products->total() > 0)
            Showing {{ number_format($products->firstItem()) }}–{{ number_format($products->lastItem()) }} of {{ number_format($products->total()) }} products
          @else
            0 products
          @endif
        </span>
      </form>
      @if($products->isEmpty() && $products->total() === 0 && $search === '' && $selectedCategory === '')<div class="shop-empty"><h2>No products yet</h2><p>Contact us if you are looking for a particular router or modem.</p><a class="shop-button shop-button-blue" href="/isp/contact">Contact the team</a></div>
      @elseif($products->isEmpty())<div class="shop-empty"><h2>No matching products</h2><p>Try a different name, SKU, brand or category.</p><a class="shop-button shop-button-outline-dark" href="/isp/shop">Clear search</a></div>@else
      <div class="shop-grid" id="shopProductGrid">
        @foreach($products as $product)
          @php $productHref = '/shop/products/'.rawurlencode((string)$product->slug); $primaryImage = $product->images[0] ?? ''; @endphp
          <article class="shop-card" data-shop-product-card data-product-id="{{ $product->id }}" data-category="{{ $product->category }}" data-name="{{ $product->name }} {{ $product->brand }} {{ $product->sku }}">
            <a class="shop-card-image" href="{{ $productHref }}" aria-label="View {{ $product->name }}">
              @if($primaryImage !== '')<img src="{{ $primaryImage }}" data-shop-main-image alt="{{ $product->name }} product image 1" loading="lazy" width="600" height="600">@else<span class="shop-image-fallback">⌁</span>@endif
              <span class="shop-sale-badge">ON SALE</span>
            </a>
            <div class="shop-thumbnails" aria-label="{{ $product->name }} product photos">
              @foreach($product->images as $imageIndex => $image)<button type="button" class="shop-thumb {{ $imageIndex === 0 ? 'is-active' : '' }}" data-shop-image-button data-src="{{ $image }}" data-alt="{{ $product->name }} product image {{ $imageIndex + 1 }}" aria-label="Show product image {{ $imageIndex + 1 }}"><img src="{{ $image }}" alt="" loading="lazy" width="72" height="72"></button>@endforeach
            </div>
            <div class="shop-card-body">
              <p class="shop-card-category">{{ $product->category }} <span>·</span> {{ $product->brand }}</p>
              <h3><a href="{{ $productHref }}">{{ $product->name }}</a></h3>
              <p class="shop-card-summary">{{ $product->summary }}</p>
              <div class="shop-pricing"><strong>KES {{ number_format($product->price_minor / 100) }}</strong><span>Jumia reference: KES {{ number_format(($product->reference_price_minor ?? 0) / 100) }}</span></div>
              <a class="shop-source-link" href="{{ $product->price_source_url }}" target="_blank" rel="noopener noreferrer">Check Jumia listing ↗</a>
              @if(!$product->stock_verified)<p class="shop-stock-unverified"><span aria-hidden="true">!</span> Starter inventory is unverified; you can save the item, but checkout stays locked until stock confirmation.</p>@elseif($product->stock_on_hand > 0)<p class="shop-stock-available">In stock · {{ $product->stock_on_hand }} confirmed</p>@else<p class="shop-stock-unavailable">Currently out of stock</p>@endif
              <div class="shop-card-actions"><a class="shop-details-link" href="{{ $productHref }}">Details</a>@if(!$product->stock_verified || $product->stock_on_hand > 0)<button type="button" class="shop-button shop-button-blue" data-shop-add data-product-id="{{ $product->id }}" data-name="{{ $product->name }}" data-price="{{ $product->price_minor }}" data-image="{{ $primaryImage }}">Add to cart</button>@else<a class="shop-button shop-button-muted" href="/isp/contact">Ask about stock</a>@endif</div>
            </div>
          </article>
        @endforeach
      </div>
      @if($products->lastPage() > 1)
        <nav class="shop-pagination" aria-label="Shop product pages">
          @if($products->onFirstPage())<span class="shop-page-link is-disabled" aria-disabled="true">← Previous</span>@else<a class="shop-page-link" href="{{ $products->previousPageUrl() }}" rel="prev">← Previous</a>@endif
          <span class="shop-page-status">Page {{ number_format($products->currentPage()) }} of {{ number_format($products->lastPage()) }}</span>
          @if($products->hasMorePages())<a class="shop-page-link" href="{{ $products->nextPageUrl() }}" rel="next">Next →</a>@else<span class="shop-page-link is-disabled" aria-disabled="true">Next →</span>@endif
        </nav>
      @endif
      @endif
    </section>
    <section class="shop-purchase-note"><div><p class="shop-eyebrow">BEFORE YOU BUY</p><h2>We will confirm delivery before checkout.</h2><p>Delivery fee and covered locations are set by the shop administrator. Checkout stays closed until both are configured. Starter stock is marked unverified and cannot be ordered until physically confirmed.</p></div><a class="shop-button shop-button-outline-dark" href="/isp/contact">Ask a product question</a></section>
  </main>
  @include('partials.site-footer')
</body>
</html>
