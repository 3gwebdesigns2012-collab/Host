<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ $seoTitle }}</title>
  @include('partials.seo-meta')
  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}"><link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css">
  <style>
    .blog-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.blog-card{overflow:hidden;background:#fff;border:1px solid #e1e8f2;border-radius:16px;box-shadow:0 8px 24px #122e6210}.blog-cover{position:relative}.blog-card img{display:block;width:100%;height:190px;object-fit:cover}.remitova-stamp{position:absolute;left:12px;bottom:12px;display:flex;align-items:center;gap:7px;padding:6px 10px 6px 6px;border-radius:999px;background:#061746e8;color:#fff;font:700 12px Arial,sans-serif;box-shadow:0 2px 12px #0004}.remitova-stamp img{width:24px;height:24px;object-fit:contain}.blog-card-body{padding:20px}.blog-card h2{font:800 19px Manrope,sans-serif;line-height:1.3;margin:0 0 9px}.blog-card h2 a{color:#0b204d;text-decoration:none}.blog-card p{color:#61708b;line-height:1.6;font-size:14px}.blog-date{font-size:12px;color:#74829a}.blog-more{font-weight:800;color:#0754e8;text-decoration:none}.blog-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:0 0 22px;padding:18px;background:#f5f8fd;border:1px solid #e1e8f2;border-radius:14px}.blog-filters label{display:grid;gap:5px;font-size:13px;font-weight:700;color:#31415d}.blog-filters input,.blog-filters select{min-width:min(50vw,260px);padding:10px;border:1px solid #cad4e2;border-radius:8px;font:inherit}.blog-pagination{display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:8px;margin:30px 0}.blog-pagination a,.blog-pagination span{padding:9px 13px;border:1px solid #d9e2ef;border-radius:9px;background:#fff;color:#15315b;text-decoration:none}.blog-pagination [aria-current=page]{background:#0b4edb;color:#fff;border-color:#0b4edb;font-weight:800}.blog-pagination .disabled{opacity:.5}.blog-count{color:#61708b;font-size:14px;margin:0 0 14px}@media(max-width:850px){.blog-list{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.blog-list{grid-template-columns:1fr}.blog-filters label,.blog-filters input,.blog-filters select{width:100%}}
  </style>
</head>
<body>
  @include('partials.site-header', ['active' => 'blog'])
  <main>
    @include('partials.page-hero', ['eyebrow' => 'NEWS & GUIDES', 'title' => $site['seo']['blog_title'] ?: 'Blog', 'lead' => $seoDescription, 'crumb' => 'Blog', 'actions' => []])
    <section class="section-wrap content-section">
      <form class="blog-filters" method="get" action="/isp/blog" role="search">
        <label>Search articles<input type="search" name="q" value="{{ $queryText }}" placeholder="Router setup, Wi-Fi, M-Pesa…"></label>
        <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category }}" @selected($selectedCategory === $category)>{{ $category }}</option>@endforeach</select></label>
        <button type="submit">Find guides</button>
        @if($queryText !== '' || $selectedCategory !== '')<a href="/isp/blog">Clear filters</a>@endif
      </form>
      <p class="blog-count">{{ number_format($posts->total()) }} published guides · {{ $posts->perPage() }} per page</p>
      @if(!$blogCatalogAvailable)
        <div class="prose"><p>The article catalogue is temporarily unavailable while the public content database is prepared. Please try again shortly.</p></div>
      @elseif($posts->isEmpty())
        <div class="prose"><p>No articles match those filters. Try a broader search, or visit the <a href="/isp/kb">help centre</a>.</p></div>
      @else
        <div class="blog-list">
          @foreach($posts as $post)
            <article class="blog-card">
              @if($post->image_url)<div class="blog-cover"><img src="{{ $post->image_url }}" alt="RemitOva.co.ke guide: {{ $post->title }}" loading="lazy">@if($post->brand_cover)<span class="remitova-stamp"><img src="/isp/assets/remitova-logo.svg" alt="">RemitOva.co.ke</span>@endif</div>@endif
              <div class="blog-card-body">
                <div class="blog-date">{{ ($post->category ?? '') ?: 'Internet guides · Kenya' }}@if($post->published_at) · {{ \Illuminate\Support\Carbon::parse($post->published_at)->format('j M Y') }}@endif</div>
                <h2><a href="/blog/{{ $post->slug }}">{{ $post->title }}</a></h2>
                <p>{{ \Illuminate\Support\Str::limit(strip_tags((string)($post->seo_description ?: $post->summary)), 180, '…') }}</p>
                <a class="blog-more" href="/blog/{{ $post->slug }}">Read article →</a>
              </div>
            </article>
          @endforeach
        </div>
        @if($posts->hasPages())
          <nav class="blog-pagination" aria-label="Blog pages">
            @if($posts->onFirstPage())<span class="disabled" aria-disabled="true">← Previous</span>@else<a href="{{ $posts->previousPageUrl() }}" rel="prev">← Previous</a>@endif
            @php $firstPage = max(1, $posts->currentPage() - 2); $lastPage = min($posts->lastPage(), $posts->currentPage() + 2); @endphp
            @for($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++)
              @if($pageNumber === $posts->currentPage())<span aria-current="page">{{ $pageNumber }}</span>@else<a href="{{ $posts->url($pageNumber) }}">{{ $pageNumber }}</a>@endif
            @endfor
            @if($posts->hasMorePages())<a href="{{ $posts->nextPageUrl() }}" rel="next">Next →</a>@else<span class="disabled" aria-disabled="true">Next →</span>@endif
          </nav>
        @endif
      @endif
    </section>
  </main>
  @include('partials.site-footer')
</body>
</html>
