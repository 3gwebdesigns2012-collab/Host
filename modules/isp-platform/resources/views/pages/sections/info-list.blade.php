@php
    /** $info: [[title, body, good?], ...] */
    $info = $info ?? [];
@endphp
@if($info)
<section class="section-wrap content-section"@if(!empty($infoId)) id="{{ $infoId }}"@endif>
  @isset($infoHeading)<div class="section-heading">@isset($infoEyebrow)<p class="eyebrow">{{ $infoEyebrow }}</p>@endisset<h2>{{ $infoHeading }}</h2>@isset($infoSub)<p>{{ $infoSub }}</p>@endisset</div>@endisset
  <div class="info-list">@foreach($info as $item)<div class="info-item"><span class="mark @if(empty($item[2])) x @endif">@if(!empty($item[2]))✓@else✕@endif</span><div><strong>{{ $item[0] }}</strong><span>{{ $item[1] }}</span></div></div>@endforeach</div>
</section>
@endif
