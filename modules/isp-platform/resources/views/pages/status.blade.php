@php
    /** Public status page (master feature set): components, incidents, maintenance windows and live checks. $status: see PortalExtensionsController::statusData(). */
    $overall = $status['overall'] ?? 'operational';
    $labels = ['operational' => 'All systems operational', 'degraded' => 'Degraded performance', 'major' => 'Major outage'];
    $tones = ['operational' => '#17a656', 'degraded' => '#e6a117', 'major' => '#d13b3b'];
    $statusLabel = static fn(string $s): string => ['operational' => 'Operational', 'degraded' => 'Degraded', 'outage' => 'Outage', 'maintenance' => 'Maintenance', 'investigating' => 'Investigating', 'identified' => 'Identified', 'monitoring' => 'Monitoring', 'resolved' => 'Resolved'][$s] ?? ucfirst($s);
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Platform status') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.status-banner{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:16px 20px;border-radius:16px;background:#f7f9ff;border:1px solid #e3e9f4;margin-bottom:20px}.status-banner .dot{width:14px;height:14px;border-radius:50%;background:#17a656}.status-banner strong{font:800 17px Manrope}.status-banner small{color:#61708b}.status-row{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:14px 0;border-bottom:1px solid #edf1f7}.status-row b{font:800 14px Manrope;color:var(--ink)}.status-row span{font-size:12px;color:#61708b;display:block}.pill{display:inline-block;border-radius:999px;padding:3px 10px;font-size:11px;font-weight:800;background:#e8f7ee;color:#1d7a43;white-space:nowrap}.pill.warn{background:#fff4cc;color:#8a6100}.pill.bad{background:#fdecef;color:#a12d3d}.pill.info{background:#e9f1ff;color:#0754e8}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="prose">
        <div class="status-banner"><span class="dot" style="background:{{ $tones[$overall] ?? '#17a656' }}"></span><div><strong>{{ $labels[$overall] ?? ucfirst($overall) }}</strong><br><small>Checked {{ \Illuminate\Support\Carbon::parse($status['checked_at'])->format('j M Y H:i') }} · Database {{ $status['live']['database'] }} · Queue {{ $status['live']['queue'] }}</small></div></div>
        <h2>Components</h2>
        @if(count($status['services']) === 0)
          <p>No components are published yet.</p>
        @else
          @foreach($status['services'] as $service)
          <div class="status-row"><div><b>{{ $service->name }}</b><span>{{ $service->description }}</span></div><span class="pill @if($service->status !== 'operational'){{ $service->status === 'degraded' ? 'warn' : 'bad' }}@endif">{{ $statusLabel((string)$service->status) }}</span></div>
          @endforeach
        @endif
        @if(!empty($status['maintenance']))
        <h2 style="margin-top:26px">Scheduled maintenance</h2>
        <div class="table-wrap"><table><thead><tr><th>Window</th><th>What</th><th>Status</th></tr></thead><tbody>
        @foreach($status['maintenance'] as $m)<tr><td data-label="Window">{{ \Illuminate\Support\Carbon::parse($m->starts_at)->format('j M Y H:i') }} – {{ \Illuminate\Support\Carbon::parse($m->ends_at)->format('j M Y H:i') }}</td><td data-label="What"><strong>{{ $m->title }}</strong><br><span style="font-size:12px;color:#61708b">{{ $m->description }}</span></td><td data-label="Status"><span class="pill info">{{ ucfirst(str_replace('_', ' ', (string)$m->status)) }}</span></td></tr>@endforeach
        </tbody></table></div>
        @endif
        <h2 style="margin-top:26px">Incidents</h2>
        @if(count($status['incidents']) === 0)
          <p>No incidents in the last 14 days.</p>
        @else
          @foreach($status['incidents'] as $incident)
          <div class="status-row"><div><b>{{ $incident['title'] }}</b><span>{{ $incident['service'] }} · started {{ \Illuminate\Support\Carbon::parse($incident['started_at'])->format('j M Y H:i') }}@if(!empty($incident['resolved_at'])) · resolved {{ \Illuminate\Support\Carbon::parse($incident['resolved_at'])->format('j M Y H:i') }}@endif</span>@if(!empty($incident['updates']))<span>{{ $incident['updates'] }}</span>@endif</div><span class="pill @if(empty($incident['resolved_at'])){{ $incident['severity'] === 'major' ? 'bad' : 'warn' }}@endif">{{ $statusLabel((string)$incident['status']) }}</span></div>
          @endforeach
        @endif
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
