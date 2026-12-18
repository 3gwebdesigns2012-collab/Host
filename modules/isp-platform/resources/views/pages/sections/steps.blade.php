@php
    /** $steps: [[title, body]] ; $cols: 3|4|5 ; $id, $heading, $sub, $eyebrow optional */
    $steps = $steps ?? []; $cols = $cols ?? 4;
@endphp
@if($steps)
<section class="section-wrap content-section"@if(!empty($id)) id="{{ $id }}"@endif>
  @isset($heading)<div class="section-heading">@isset($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endisset<h2>{{ $heading }}</h2>@isset($sub)<p>{{ $sub }}</p>@endisset</div>@endisset
  <div class="steps @if($cols !== 4)cols-{{ $cols }}@endif">@foreach($steps as $step)<div class="step"><h3>{{ $step[0] }}</h3><p>{{ $step[1] }}</p></div>@endforeach</div>
</section>
@endif
