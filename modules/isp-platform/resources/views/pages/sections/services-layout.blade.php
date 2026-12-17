@php
    /** Wraps inner content in the home page's two-column services layout (left menu + right cards). */
@endphp
<section class="services-layout section-wrap">
  <aside class="services-menu"><h2>Billing services</h2><p>Everything an operator needs to sell internet.</p>@foreach($serviceMenu as $item)<a href="{{ $item['href'] }}"@if(!empty($activeService) && $item['href'] === $activeService) aria-current="page"@endif><b>{{ $item['icon'] }}</b><span><strong>{{ $item['label'] }}</strong><small>{{ $item['small'] }}</small></span>›</a>@endforeach</aside>
  <div class="service-grid">@yield('servicesContent')</div>
</section>
