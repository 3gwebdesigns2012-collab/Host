@php
    /** $ctas: [[title, body, label, href]] */
    $ctas = $ctas ?? [];
@endphp
@if($ctas)
<section class="section-wrap content-section"><div class="cta-cards">@foreach($ctas as $cta)<div class="cta-card"><h3>{{ $cta[0] }}</h3><p>{{ $cta[1] }}</p><a class="button yellow" href="{{ $cta[3] }}">{{ $cta[2] }} →</a></div>@endforeach</div></section>
@endif
