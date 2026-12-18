@php
    /** $cards: [[icon, title, body, [bullets], href?, label?, variant?]] ; $cols: 2|3|4 ; $id, $heading, $sub, $eyebrow optional */
    $cards = $cards ?? []; $cols = $cols ?? 3; $variant = $variant ?? '';
@endphp
@if($cards)
<section class="section-wrap content-section"@if(!empty($id)) id="{{ $id }}"@endif>
  @isset($heading)<div class="section-heading">@isset($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endisset<h2>{{ $heading }}</h2>@isset($sub)<p>{{ $sub }}</p>@endisset</div>@endisset
  <div class="feature-grid @if($cols !== 3)cols-{{ $cols }}@endif @if($variant){{ $variant }}@endif">
    @foreach($cards as $card)
    <article class="feature-card @if(!empty($card['variant'])){{ $card['variant'] }}@endif">
      @if(!empty($card['icon']))<div class="feature-icon">{{ $card['icon'] }}</div>@endif
      <h3>{{ $card['title'] }}</h3>
      @if(!empty($card['body']))<p>{{ $card['body'] }}</p>@endif
      @if(!empty($card['bullets']))<ul>@foreach($card['bullets'] as $b)<li>{{ $b }}</li>@endforeach</ul>@endif
      @if(!empty($card['href']))<a class="more" href="{{ $card['href'] }}">{{ $card['label'] ?? 'Learn more' }} →</a>@endif
    </article>
    @endforeach
  </div>
</section>
@endif
