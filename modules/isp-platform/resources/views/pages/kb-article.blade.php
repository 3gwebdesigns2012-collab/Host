<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title($article->title) }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'support'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="two-col">
        <div class="prose">{!! $article->body !!}<p style="margin-top:26px;font-size:12px;color:#61708b">Did this answer your question? <a href="/isp/client/dashboard">Open a ticket</a> and we will follow up.</p></div>
        <aside class="side-nav"><h2>Related</h2>@foreach($related as $r)<a href="/kb/{{ $r->slug }}"><b>›</b><span>{{ $r->title }}</span></a>@endforeach<a href="/isp/kb"><b>›</b><span>All articles</span></a></aside>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
