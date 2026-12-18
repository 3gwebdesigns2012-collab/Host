@php
    /** $faqs: [[q, a], ...] ; $id, $heading, $sub, $eyebrow, $grid optional */
    $faqs = $faqs ?? [];
@endphp
@if($faqs)
<section class="section-wrap content-section support-section-inner"@if(!empty($id)) id="{{ $id }}"@endif>
  @isset($heading)<div class="section-heading">@isset($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endisset<h2>{{ $heading }}</h2>@isset($sub)<p>{{ $sub }}</p>@endisset</div>@endisset
  <div class="faq-list @if(!empty($grid))faq-grid @endif">@foreach($faqs as $faq)<details @if(!empty($faq[2])) open @endif><summary>{{ $faq[0] }}</summary><p>{{ $faq[1] }}</p></details>@endforeach</div>
</section>
@endif
