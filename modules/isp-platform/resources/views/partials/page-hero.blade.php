@php
    /** Compact inner-page hero built from the existing .hero design: eyebrow, title, lead, optional actions. */
    $eyebrow = $eyebrow ?? '';
    $title = $title ?? '';
    $lead = $lead ?? '';
    $actions = $actions ?? []; // [[label, href, class]]
@endphp
    <section class="hero page-hero" aria-labelledby="page-title"><div class="hero-shade"></div><div class="hero-copy"><p class="eyebrow">{{ $eyebrow }}</p><h1 id="page-title">{{ $title }}</h1><p class="hero-lead">{{ $lead }}</p>@if($actions)<div class="hero-actions">@foreach($actions as $action)<a class="button {{ $action[2] ?? 'yellow' }}" href="{{ $action[1] }}">{{ $action[0] }}@if(($action[2] ?? 'yellow') === 'yellow') <b>→</b>@endif</a>@endforeach</div>@endif<div class="trusted"><span class="shield">✓</span> <a href="/isp/" class="crumb">Home</a> @isset($crumb) · {{ $crumb }} @endisset</div></div></section>
