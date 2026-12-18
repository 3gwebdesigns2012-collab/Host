@php
    /** $prose: ['eyebrow','heading','html'] ; $id optional ; two-col layout if $side set */
    $prose = $prose ?? [];
@endphp
@if(!empty($prose['html']))
<section class="section-wrap content-section"@if(!empty($prose['id'])) id="{{ $prose['id'] }}"@endif>
  <div class="@if(!empty($prose['aside']))two-col @endif">
    <div class="prose">@isset($prose['eyebrow'])<p class="eyebrow" style="color:#0754e8">{{ $prose['eyebrow'] }}</p>@endisset<h2>{{ $prose['heading'] ?? '' }}</h2>{!! $prose['html'] !!}</div>
    @if(!empty($prose['aside']))<aside class="side-nav"><h2>{{ $prose['aside']['title'] ?? 'On this page' }}</h2>@foreach($prose['aside']['links'] as $link)<a href="{{ $link[1] }}"><b>›</b><span>{{ $link[0] }}</span></a>@endforeach</aside>@endif
  </div>
</section>
@endif
