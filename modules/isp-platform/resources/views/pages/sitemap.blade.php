<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ $seoTitle }}</title>
  @include('partials.seo-meta')
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css">
  <style>
    .sitemap-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:28px 0}
    .sitemap-group{padding:22px;background:#fff;border:1px solid #e4ebf5;border-radius:16px;box-shadow:0 8px 24px #102d5b0a}
    .sitemap-group h2{margin:0 0 14px;color:#0b204d;font-size:18px}
    .sitemap-group ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}
    .sitemap-group a{color:#0754e8;text-decoration:none;font-weight:700}.sitemap-group a:hover,.sitemap-group a:focus-visible{text-decoration:underline}
    @media(max-width:850px){.sitemap-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media(max-width:560px){.sitemap-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main class="section-wrap content-section">
    @include('partials.page-hero', ['eyebrow' => 'SITE DIRECTORY', 'title' => 'Sitemap', 'lead' => 'Find public pages, billing services, packages and help articles across RemitOva.', 'crumb' => 'Sitemap', 'actions' => [['XML sitemap', '/sitemap.xml', 'ghost'], ['RSS feed', '/feed.xml', 'ghost']]])
    <div class="sitemap-grid">
      @foreach($sitemapGroups as $group => $entries)
        <section class="sitemap-group" aria-labelledby="sitemap-{{ \Illuminate\Support\Str::slug($group) }}">
          <h2 id="sitemap-{{ \Illuminate\Support\Str::slug($group) }}">{{ $group }}</h2>
          <ul>@foreach($entries as $entry)<li><a href="{{ $entry['path'] }}">{{ $entry['title'] }}</a></li>@endforeach</ul>
        </section>
      @endforeach
    </div>
    <p class="small">Automated crawlers can use <a href="/isp/sitemap.xml">the XML sitemap</a>. New public pages and published help content are added automatically.</p>
  </main>
  @include('partials.site-footer')
</body>
</html>
