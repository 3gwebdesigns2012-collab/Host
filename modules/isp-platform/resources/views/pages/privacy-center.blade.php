@php
    /** Privacy centre (AM.168 + AM.169): retention schedule, the rights a data subject has and the way to exercise them.
        $doc: see App\Services\Extension\PublicTrust::document(). */
    $rights = [
        ['Access & export', 'A copy of the personal data we hold about you, in a portable format.', 'access_export'],
        ['Rectification', 'Correct a name, phone number or e-mail address that is wrong.', 'rectification'],
        ['Erasure', 'Delete your account and history, unless the law requires us to keep a record (for example payment records for tax).', 'erasure'],
        ['Restriction', 'Ask us to stop processing your data except for storage while a question is resolved.', 'restriction'],
        ['Objection', 'Object to direct marketing or processing based on legitimate interests.', 'objection'],
        ['Portability', 'Receive your data in a structured format you can hand to another operator.', 'portability'],
    ];
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Privacy centre') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.rights{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin:10px 0 6px}.rights div{background:#f7f9ff;border:1px solid #e3e9f4;border-radius:14px;padding:14px 16px}.rights b{display:block;font-size:14px;margin-bottom:4px}.rights span{font-size:12.5px;color:#61708b;display:block;line-height:1.5}.prose table td,.prose table th{font-size:13px}.fine{font-size:12px;color:#61708b}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="prose">
        <h2 id="retention">How long we keep data</h2>
        <p>Each kind of record has a retention period and a legal basis. At the end of the period the record is anonymised or deleted automatically by the data-lifecycle job.</p>
        @if(count($doc['retention']) === 0)
          <p>The retention schedule has not been published yet; until then records are kept only as long as needed for billing, support and tax.</p>
        @else
          <div class="table-wrap"><table><thead><tr><th>Data</th><th>Kept for</th><th>Legal basis</th><th>Then</th></tr></thead><tbody>
          @foreach($doc['retention'] as $r)<tr><td data-label="Data">{{ str_replace('_', ' ', ucfirst((string) $r->data_type)) }}</td><td data-label="Kept for">{{ (int) $r->retention_days }} day(s)</td><td data-label="Legal basis">{{ $r->legal_basis ?: '—' }}</td><td data-label="Then">{{ $r->anonymize ? 'Anonymised' : 'Deleted' }}</td></tr>@endforeach
          </tbody></table></div>
        @endif

        <h2 id="rights">Your rights</h2>
        <div class="rights">
          @foreach($rights as $right)<div><b>{{ $right[0] }}</b><span>{{ $right[1] }}</span></div>@endforeach
        </div>
        <p>To exercise a right, use the <a href="/isp/privacy/request">request form</a> or write to <a href="mailto:{{ $doc['platform']['support_email'] }}">{{ $doc['platform']['support_email'] }}</a>. We confirm receipt immediately and answer within 30 days; most requests close within a week. If you are a customer of a RemitOva operator, we involve that operator because they hold your account.</p>
        <h3>Complaints</h3>
        <p>You may complain to the Office of the Data Protection Commissioner (Kenya) at any time. We would appreciate the chance to resolve the matter first.</p>
        <h2 id="policies">Policies</h2>
        <p><a href="{{ $doc['legal']['privacy'] }}">Privacy policy</a> · <a href="{{ $doc['legal']['cookies'] }}">Cookies</a> · <a href="{{ $doc['legal']['terms'] }}">Terms of service</a> · <a href="{{ $doc['legal']['dpa'] }}">Data-processing addendum</a> · <a href="{{ $doc['legal']['refunds'] }}">Refunds</a></p>
        <p class="fine">Document updated {{ \Illuminate\Support\Carbon::parse($doc['updated_at'])->format('j M Y H:i') }} · operated by {{ $doc['platform']['legal_name'] }}</p>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
