@php
    /** Investor / partner view (AP.230): read-only takings and growth for one operator, reached through a revocable token link.
        $view: see App\Services\Extension\PublicTrust::investor(). */
    $money = static fn ($minor): string => $view['currency'].' '.number_format(((int) $minor) / 100, 2);
    $growth = (int) $view['growth_bps'];
    $max = max([1, ...array_map(static fn ($d): int => (int) $d->minor, $view['by_day'])]); // array form: max(1) alone is a TypeError on an empty month
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Partner view · '.$view['business']) }}</title>
  @include('partials.seo-meta')
  <meta name="robots" content="noindex,nofollow">

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.inv-bars{display:flex;align-items:flex-end;gap:3px;height:120px;margin:12px 0 6px;overflow-x:auto;padding-bottom:4px}.inv-bars div{flex:1 0 6px;min-width:6px;background:linear-gradient(180deg,#0754e8,#9db7ff);border-radius:4px 4px 0 0;min-height:3px}.prose table td,.prose table th{font-size:13px}.fine{font-size:12px;color:#61708b}.stat-strip{grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="stat-strip">
        <div><b>{{ $money($view['takings_30d_minor']) }}</b><small>Takings, last 30 days</small></div>
        <div><b>{{ $growth >= 0 ? '+' : '' }}{{ number_format($growth / 100, 1) }}%</b><small>vs previous 30 days</small></div>
        <div><b>{{ number_format($view['payments_30d']) }}</b><small>Payments ({{ number_format($view['payments_prev_30d']) }} before)</small></div>
        <div><b>{{ number_format($view['active_clients']) }}</b><small>Active clients</small></div>
        <div><b>{{ $view['routers']['online'] }}/{{ $view['routers']['total'] }}</b><small>Routers online</small></div>
      </div>
      <div class="prose">
        <h2>Takings by day</h2>
        @if(count($view['by_day']) === 0)
          <p>No successful payment in the selected period.</p>
        @else
          <div class="inv-bars" aria-hidden="true">@foreach($view['by_day'] as $d)<div style="height:{{ max(3, (int) round(((int) $d->minor) / $max * 110)) }}px" title="{{ $d->day }}: {{ $money($d->minor) }}"></div>@endforeach</div>
          <div class="table-wrap"><table><thead><tr><th>Day</th><th>Takings</th><th>Payments</th></tr></thead><tbody>
          @foreach($view['by_day'] as $d)<tr><td data-label="Day">{{ $d->day }}</td><td data-label="Takings">{{ $money($d->minor) }}</td><td data-label="Payments">{{ (int) $d->payments }}</td></tr>@endforeach
          </tbody></table></div>
        @endif
        <h3>Period</h3>
        <p>{{ $view['period']['from'] }} to {{ $view['period']['to'] }} · average ticket {{ $money($view['average_ticket_minor']) }} · {{ number_format($view['buyers_30d']) }} distinct buyers · sections shared: {{ implode(', ', $view['link']['sections']) ?: 'takings' }}</p>
        <p class="fine">Generated {{ \Illuminate\Support\Carbon::parse($view['generated_at'])->format('j M Y H:i') }}@if($view['link']['expires_at']) · link valid until {{ \Illuminate\Support\Carbon::parse($view['link']['expires_at'])->format('j M Y') }}@endif. Aggregate figures only - no customer names, numbers or devices are shown. The operator can revoke this link at any time.</p>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
