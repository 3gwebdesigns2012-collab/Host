<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ $seoTitle }}</title>
  @include('partials.seo-meta')




  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.cms-cover{position:relative}.cms-image{display:block;width:100%;max-height:440px;object-fit:cover;border-radius:16px;margin:0 0 24px}.remitova-stamp{position:absolute;left:12px;bottom:38px;display:flex;align-items:center;gap:7px;padding:6px 10px 6px 6px;border-radius:999px;background:#061746e8;color:#fff;font:700 12px Arial,sans-serif;box-shadow:0 2px 12px #0004}.remitova-stamp img{width:24px;height:24px;object-fit:contain}.cms-content{font-size:16px;line-height:1.75;color:#31415d}.cms-content h2,.cms-content h3,.cms-content h4{color:#0b204d;line-height:1.25}.cms-content img{max-width:100%;height:auto;border-radius:10px}.cms-content a{color:#0754e8}</style>
</head>
<body>
  @include('partials.site-header', ['active' => ''])
  <main>
    @include('partials.page-hero', ['eyebrow' => 'PUBLIC PAGE', 'title' => $page->title, 'lead' => $page->summary ?: $seoDescription, 'crumb' => $page->title, 'actions' => []])
    <section class="section-wrap content-section"><article class="prose cms-content">
      @if($imageUrl)<div class="cms-cover"><img class="cms-image" src="{{ $imageUrl }}" alt="RemitOva.co.ke: {{ $page->title }}">@if($brandCover)<span class="remitova-stamp"><img src="/isp/assets/remitova-logo.svg" alt="">RemitOva.co.ke</span>@endif</div>@endif
      {!! $safeContent !!}
    </article></section>
  </main>
  @include('partials.site-footer')
</body>
</html>
