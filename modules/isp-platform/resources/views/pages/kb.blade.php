<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Help articles') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.kb-search{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 18px}.kb-search input{flex:1;min-width:220px;padding:13px 14px;border:1px solid #dce4f1;border-radius:10px;font:inherit}.kb-search select{padding:13px 14px;border:1px solid #dce4f1;border-radius:10px;font:inherit}.kb-search button{padding:13px 18px}.kb-list{list-style:none;padding:0;margin:0}.kb-list li{border-bottom:1px solid #edf1f7}.kb-list a{display:block;padding:14px 0;color:var(--ink);text-decoration:none}.kb-list a b{font:800 15px Manrope}.kb-list a span{display:block;font-size:12px;color:#61708b;margin-top:3px}.kb-list a:hover b{color:#0754e8}</style>
</head>
<body>
  @include('partials.site-header', ['active' => 'support'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    <section class="section-wrap content-section">
      <div class="two-col">
        <div class="prose">
          <form class="kb-search" method="get" action="/isp/kb"><input type="search" name="q" value="{{ $q }}" placeholder="Search articles…" aria-label="Search articles"><select name="category" aria-label="Category"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c }}"@if($c === $category) selected @endif>{{ $c }}</option>@endforeach</select><button type="submit">Search</button></form>
          @if(count($articles) === 0)
            <p>No articles match. Try another keyword, or <a href="/isp/contact">contact us</a>.</p>
          @else
            <ul class="kb-list">@foreach($articles as $article)<li><a href="/kb/{{ $article->slug }}"><b>{{ $article->title }}</b><span>{{ $article->category }} · updated {{ \Illuminate\Support\Carbon::parse($article->updated_at)->format('j M Y') }}@if($article->audience === 'customers') · customers @endif</span></a></li>@endforeach</ul>
          @endif
        </div>
        <aside class="side-nav"><h2>Categories</h2><a href="/isp/kb"><b>›</b><span>All articles</span></a>@foreach($categories as $c)<a href="/kb?category={{ urlencode($c) }}"><b>›</b><span>{{ $c }}</span></a>@endforeach</aside>
      </div>
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
