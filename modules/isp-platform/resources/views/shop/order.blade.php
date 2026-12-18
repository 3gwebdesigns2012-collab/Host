<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57">
  <title>{{ \App\Support\SiteContent::title('Order '.$order->reference) }}</title>
  @include('partials.seo-meta', ['seoTitle' => 'Order '.$order->reference, 'seoDescription' => 'Private guest order status and payment confirmation.', 'seoRobots' => 'noindex,nofollow,noarchive'])
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] ?? '/assets/remitova-logo.svg' }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css"><link rel="stylesheet" href="/isp/assets/shop/shop.css">
  <script src="/isp/assets/shop/storefront.js" defer></script>
</head>
<body class="shop-page">
  @include('partials.site-header', ['active' => 'shop'])
  <main class="shop-narrow-main shop-order-main" data-shop-order-page data-status-url="{{ $links['status_url'] }}" data-order-reference="{{ $order->reference }}" data-retry-url="{{ $links['retry_url'] }}" data-payment-methods='@json($paymentMethods)'>
    <section class="shop-order-hero"><div class="shop-order-success-icon" aria-hidden="true">✓</div><p class="shop-eyebrow">GUEST ORDER</p><h1>Thank you, {{ $order->customer_name }}.</h1><p>Order reference <strong>{{ $order->reference }}</strong></p><span class="shop-order-status" data-order-status>{{ strtoupper(str_replace('_', ' ', $order->order_status)) }}</span><span class="shop-payment-status" data-payment-status>{{ strtoupper(str_replace('_', ' ', $order->payment_status)) }}</span></section>
    <div class="shop-order-alert" data-order-live role="status" aria-live="polite">@if($order->payment_status === 'paid')Payment confirmed. Your Official Receipt is ready below.@elseif($order->payment_status === 'cash_on_delivery')Your order is recorded. Payment is due when it is delivered; the receipt will be issued after payment is recorded.@elseif($order->payment_status === 'processing')We are waiting for the payment provider to confirm. This page checks for updates automatically.@elseYour order has been saved. Payment is pending; you can retry with an enabled method below.@endif</div>
    <div class="shop-order-layout">
      <section class="shop-order-card"><h2>Order details</h2><div class="shop-order-items" data-order-items>@foreach($items as $item)<div class="shop-order-item"><span><strong>{{ $item->quantity }} × {{ $item->product_name }}</strong><small>{{ $item->sku }}</small></span><b>KES {{ number_format($item->line_total_minor / 100) }}</b></div>@endforeach</div><div class="shop-summary-line"><span>Subtotal</span><strong>KES {{ number_format($order->subtotal_minor / 100) }}</strong></div><div class="shop-summary-line"><span>Delivery</span><strong>KES {{ number_format($order->delivery_fee_minor / 100) }}</strong></div><div class="shop-summary-total"><span>Total</span><strong>KES {{ number_format($order->total_minor / 100) }}</strong></div><div class="shop-order-customer"><h3>Delivery to</h3><p>{{ $order->customer_name }}<br>{{ $order->customer_phone }}<br>{{ $order->customer_email }}<br>{{ $order->delivery_region }}<br>{{ $order->delivery_address }}</p></div></section>
      <aside class="shop-order-actions"><div class="shop-order-card"><h2>Payment</h2><p>Amount: <strong>KES {{ number_format($order->total_minor / 100) }}</strong></p><p>Method: <strong data-order-payment-method>{{ strtoupper(str_replace('_', ' ', $order->payment_method ?? '')) }}</strong></p><p>Payment status: <strong data-payment-status-text>{{ strtoupper(str_replace('_', ' ', $order->payment_status)) }}</strong></p>
          <a class="shop-button shop-button-blue shop-button-full" data-receipt-link href="{{ $links['receipt_url'] ?: '#' }}" @if($links['receipt_url'] === '') hidden @endif>Download OFFICIAL RECEIPT (PDF)</a>
          <form class="shop-retry-form" data-shop-retry-form @if(!in_array($order->payment_status, ['pending', 'failed'], true) || $order->order_status === 'cancelled' || !$paymentMethods) hidden @endif>
            <h3>Payment not confirmed yet?</h3><p>You can request payment again using an enabled method. Do not retry if your bank or mobile provider already shows a completed charge.</p>
            <label>Payment method<select name="payment_method" required>@foreach($paymentMethods as $method)@if($method['code'] !== 'cash_on_delivery')<option value="{{ $method['code'] }}">{{ $method['label'] }}</option>@endif @endforeach</select></label>
            <label>Mobile-money phone<input name="payment_phone" type="tel" minlength="7" maxlength="40" value="{{ $order->payment_phone ?: $order->customer_phone }}" autocomplete="tel"></label>
            <button class="shop-button shop-button-blue shop-button-full" type="submit">Retry payment</button><p class="shop-form-error" data-retry-error role="alert" hidden></p>
          </form>
          <p class="shop-order-help">A confirmation and receipt link will be emailed to <strong>{{ $order->customer_email }}</strong> when payment is confirmed.</p>
        </div><a class="shop-continue-link" href="/isp/shop">← Back to the shop</a></aside>
    </div>
  </main>
  @include('partials.site-footer')
</body>
</html>
