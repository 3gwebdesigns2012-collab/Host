<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Changelog') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.cl-item{display:grid;grid-template-columns:120px 1fr;gap:16px;padding:18px 0;border-bottom:1px solid #edf1f7}.cl-item .ver{font:800 13px Manrope;color:#0754e8}.cl-item .ver small{display:block;color:#61708b;font-weight:500}.cl-item h3{font:800 15px Manrope;margin:0 0 6px}.cl-item .body{font-size:13px;color:#52627e;line-height:1.65}@media(max-width:600px){.cl-item{grid-template-columns:1fr;gap:6px}}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="prose">
        @if(count($entries) === 0)
          <p>No releases have been published yet.</p>
        @else
          @foreach($entries as $entry)
          <article class="cl-item"><div class="ver">{{ $entry->version }}<small>{{ $entry->published_at ? \Illuminate\Support\Carbon::parse($entry->published_at)->format('j M Y') : '' }}</small></div><div><h3>{{ $entry->title }}</h3><div class="body">{!! $entry->body !!}</div></div></article>
          @endforeach
        @endif
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
