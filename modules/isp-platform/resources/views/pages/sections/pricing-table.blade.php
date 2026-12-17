@php
    /** $pricing: ['heading','sub','columns'=>[...],'rows'=>[[label, cell, cell, ...], ...], 'featured_col' => index] */
    $pricing = $pricing ?? []; $featured = $pricing['featured_col'] ?? null;
@endphp
@if(!empty($pricing['rows']))
<section class="section-wrap content-section"@if(!empty($pricing['id'])) id="{{ $pricing['id'] }}"@endif>
  <div class="table-wrap">
    @isset($pricing['eyebrow'])<p class="eyebrow" style="color:#0754e8">{{ $pricing['eyebrow'] }}</p>@endisset
    <h2>{{ $pricing['heading'] ?? 'Pricing' }}</h2>
    @isset($pricing['sub'])<p>{{ $pricing['sub'] }}</p>@endisset
    <table>
      <thead><tr>@foreach($pricing['columns'] as $i => $col)<th>{{ $col }}</th>@endforeach</tr></thead>
      <tbody>
      @foreach($pricing['rows'] as $row)
        <tr><td><strong>{{ $row[0] }}</strong></td>@for($i = 1; $i < count($row); $i++)@php $cell = $row[$i]; $isFeatured = $featured !== null && $i === (int)$featured; @endphp<td @if($isFeatured)class="featured-cell" @endif data-label="{{ $pricing['columns'][$i] ?? '' }}">@if($cell === true || $cell === 'yes')<span class="yes">✓ Included</span>@elseif($cell === false || $cell === 'no')<span class="no">—</span>@else{{ $cell }}@endif</td>@endfor</tr>
      @endforeach
      </tbody>
    </table>
  </div>
</section>
@endif
