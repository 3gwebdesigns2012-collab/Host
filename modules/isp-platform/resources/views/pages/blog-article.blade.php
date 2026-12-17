<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ $seoTitle }}</title>
  @include('partials.seo-meta')


  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}"><link rel="stylesheet" href="/isp/assets/experience.css"><link rel="stylesheet" href="/isp/assets/pages.css">
  <style>.blog-article{max-width:900px;margin:26px auto;background:#fff;border-radius:17px;padding:clamp(20px,5vw,48px);box-shadow:0 8px 24px #122e6210}.blog-article h1{font:800 clamp(30px,5vw,44px)/1.16 Manrope,sans-serif;color:#0b204d;margin:0 0 12px}.blog-article .blog-date{color:#71809a;font-size:13px;margin-bottom:24px}.article-cover{position:relative}.blog-article img.hero-image{display:block;width:100%;max-height:460px;object-fit:cover;border-radius:14px;margin-bottom:24px}.remitova-stamp{position:absolute;display:flex;align-items:center;gap:7px;padding:6px 10px 6px 6px;border-radius:999px;background:#061746e8;color:#fff;font:700 12px Arial,sans-serif;box-shadow:0 2px 12px #0004}.remitova-stamp img{width:24px;height:24px;object-fit:contain}.article-cover .remitova-stamp{bottom:38px;left:14px}.blog-article .body{font-size:17px;line-height:1.8;color:#31415d}.blog-article .article-summary{color:#31415d;font-size:18px;line-height:1.65;margin:0 0 28px;max-width:none}.blog-article .body h2,.blog-article .body h3{color:#0b204d;line-height:1.25;margin-top:1.7em}.blog-article .body a{color:#0754e8}.blog-article .body img{max-width:100%;height:auto;border-radius:10px}.blog-article .body .article-og-card{max-width:720px;margin:42px auto;text-align:center}.blog-article .body .article-og-card img{display:block;width:100%;height:auto;aspect-ratio:1200/630;object-fit:cover;border:1px solid #d8e2f1;box-shadow:0 10px 28px #122e6218}.blog-article .body .article-og-card figcaption{margin-top:9px;color:#71809a;font-size:13px}</style>
</head>
<body>
  @include('partials.site-header', ['active' => 'blog'])
  <main><article class="blog-article">
    <a class="blog-more" href="/isp/blog">← All articles</a><h1>{{ $post->title }}</h1>
    <div class="blog-date">@if($post->published_at)Published {{ \Illuminate\Support\Carbon::parse($post->published_at)->format('j M Y') }}@endif</div>
    @if($imageUrl)<div class="article-cover"><img class="hero-image" src="{{ $imageUrl }}" alt="RemitOva.co.ke guide: {{ $post->title }}">@if($brandCover)<span class="remitova-stamp"><img src="/isp/assets/remitova-logo.svg" alt="">RemitOva.co.ke</span>@endif</div>@endif
    @if($post->summary)<p class="article-summary">{{ $post->summary }}</p>@endif
    <div class="body">{!! $safeContent !!}</div>
  </article></main>
  @include('partials.site-footer')
</body>
</html>
