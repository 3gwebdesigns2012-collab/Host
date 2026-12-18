@php
    /** Trust centre (AM.168): the public facts behind the platform - compliance evidence, regions, subprocessors, incidents, security disclosure.
        $doc: see App\Services\Extension\PublicTrust::document(). */
    $money = static fn ($minor): string => 'KES '.number_format($minor / 100, 2);
    $tone = static fn (string $s): string => match ($s) { 'active', 'live', 'valid', 'operational' => 'ok', 'planned', 'maintenance', 'degraded' => 'warn', default => '' };
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Trust centre') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.trust-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:0 0 22px}.trust-grid a,.trust-grid div.k{display:block;background:#f7f9ff;border:1px solid #e3e9f4;border-radius:14px;padding:14px 16px;color:#0c1b42;text-decoration:none;min-height:64px}.trust-grid b{display:block;font-size:13px;margin-bottom:4px}.trust-grid span{font-size:12.5px;color:#61708b}.pill{display:inline-block;padding:3px 9px;border-radius:999px;background:#eef3ff;color:#0754e8;font-size:11px;font-weight:800;white-space:nowrap}.pill.ok{background:#e6f7ec;color:#137a3a}.pill.warn{background:#fff3d6;color:#9a6a00}.pill.bad{background:#fde8e8;color:#a12d3d}.prose table td,.prose table th{font-size:13px}.fine{font-size:12px;color:#61708b}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="trust-grid">
        <div class="k"><b>{{ $doc['platform']['legal_name'] }}</b><span>Operator of the platform · {{ $doc['platform']['country'] }} · support <a href="mailto:{{ $doc['platform']['support_email'] }}">{{ $doc['platform']['support_email'] }}</a>@if($doc['platform']['support_phone'] !== '') · {{ $doc['platform']['support_phone'] }}@endif</span></div>
        <a href="/isp/status"><b>Platform status</b><span>{{ $doc['incidents_90d'] }} incident(s) in the last 90 days · live component state</span></a>
        <a href="{{ $doc['legal']['terms'] }}"><b>Terms of service</b><span>Acceptable use, service levels, refunds and the data-processing addendum</span></a>
        <a href="/isp/privacy-center"><b>Privacy centre</b><span>Retention schedule and how to exercise your data rights</span></a>
      </div>
      <div class="prose">
        <h2 id="compliance">Compliance evidence</h2>
        @if(count($doc['compliance']) === 0)
          <p>No evidence has been published yet. Controls are recorded by the operator and appear here once validated.</p>
        @else
          <div class="table-wrap"><table><thead><tr><th>Framework</th><th>Control</th><th>Evidence</th><th>Valid until</th></tr></thead><tbody>
          @foreach($doc['compliance'] as $e)<tr><td data-label="Framework">{{ $e->framework }}</td><td data-label="Control">{{ $e->control }}</td><td data-label="Evidence">{{ $e->evidence_type }}</td><td data-label="Valid until">{{ $e->expires_at ? \Illuminate\Support\Carbon::parse($e->expires_at)->format('j M Y') : '—' }}</td></tr>@endforeach
          </tbody></table></div>
        @endif

        <h2 id="regions">Where data lives</h2>
        @if(count($doc['regions']) === 0)
          <p>Region deployments are recorded by the operator; nothing is published yet.</p>
        @else
          <div class="table-wrap"><table><thead><tr><th>Region</th><th>Provider</th><th>Status</th></tr></thead><tbody>
          @foreach($doc['regions'] as $r)<tr><td data-label="Region">{{ $r->region }}</td><td data-label="Provider">{{ $r->provider }}</td><td data-label="Status"><span class="pill {{ $tone((string) $r->status) }}">{{ $r->status }}</span></td></tr>@endforeach
          </tbody></table></div>
        @endif

        <h2 id="subprocessors">Subprocessors</h2>
        @if(count($doc['subprocessors']) === 0)
          <p>No subprocessor has been listed yet.</p>
        @else
          <div class="table-wrap"><table><thead><tr><th>Company</th><th>Country</th><th>What it does</th></tr></thead><tbody>
          @foreach($doc['subprocessors'] as $s)<tr><td data-label="Company">{{ $s->name }}</td><td data-label="Country">{{ $s->country }}</td><td data-label="Service">{{ $s->services }}</td></tr>@endforeach
          </tbody></table></div>
        @endif

        <h2 id="security">Security disclosure</h2>
        <p>Found a weakness? Write to <a href="mailto:{{ $doc['platform']['support_email'] }}">{{ $doc['platform']['support_email'] }}</a> with the steps to reproduce it. We acknowledge within two business days and keep you informed until it is fixed. Please do not test against live customer accounts or routers, and never access data that is not yours.</p>
        <p class="fine">Machine-readable contact: <a href="{{ $doc['platform']['security_txt'] }}">/.well-known/security.txt</a> · document updated {{ \Illuminate\Support\Carbon::parse($doc['updated_at'])->format('j M Y H:i') }}</p>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
