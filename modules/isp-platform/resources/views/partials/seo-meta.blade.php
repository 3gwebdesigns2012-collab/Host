@php
    $seoSettings = (array)($site['seo'] ?? []);
    $seoBrand = (array)($site['brand'] ?? []);
    $seoContact = (array)($site['contact'] ?? []);
    $seoPageTitle = trim((string)($seoTitle ?? ''));
    if ($seoPageTitle === '') {
        $seoPageTitle = \App\Support\SiteContent::title((string)($title ?? 'Hotspot and WLAN billing'));
    }
    $seoText = (string)($seoDescription ?? '');
    if ($seoText === '' && isset($page)) { $seoText = (string)($page->seo_description ?: $page->summary ?: ''); }
    if ($seoText === '' && isset($post)) { $seoText = (string)($post->seo_description ?: $post->summary ?: ''); }
    if ($seoText === '' && isset($article)) { $seoText = trim(strip_tags((string)($article->summary ?? $article->body ?? ''))); }
    if ($seoText === '') { $seoText = (string)($lead ?? $seoSettings['home_description'] ?? 'Internet billing for hotspot and WLAN operators in Kenya.'); }
    $seoText = \Illuminate\Support\Str::limit(trim(preg_replace('/\\s+/', ' ', strip_tags($seoText)) ?? ''), 160, '');
    $seoKeywordText = trim((string)($seoKeywords ?? ''));
    if ($seoKeywordText === '' && isset($page)) { $seoKeywordText = trim((string)($page->seo_keywords ?? '')); }
    if ($seoKeywordText === '' && isset($post)) { $seoKeywordText = trim((string)($post->seo_keywords ?? '')); }
    if ($seoKeywordText === '') { $seoKeywordText = \App\Support\SiteSeoCatalog::keywords(request()->path(), $seoPageTitle); }
    $seoKeywordText = \Illuminate\Support\Str::limit(trim(preg_replace('/\\s+/', ' ', strip_tags($seoKeywordText)) ?? ''), 600, '');
    $seoCanonical = trim((string)($canonicalUrl ?? request()->url()));
    $seoImage = trim((string)($seoImageUrl ?? ''));
    if ($seoImage === '') { $seoImage = url('/og/default.svg?'.http_build_query(['title' => $seoPageTitle, 'label' => 'INTERNET GUIDES · KENYA'])); }
    elseif (str_starts_with($seoImage, '/') && !str_starts_with($seoImage, '//')) { $seoImage = url($seoImage); }
    $seoType = isset($post) ? 'article' : 'website';
    $seoSiteName = trim((string)($seoBrand['name'] ?? 'RemitOva')) ?: 'RemitOva';
    $seoSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $seoSiteName,
        'url' => url('/'),
        'logo' => (string)($seoBrand['logo_url'] ?? asset('assets/remitova-logo.svg')),
        'email' => (string)($seoContact['email'] ?? ''),
        'telephone' => (string)($seoContact['phone'] ?? ''),
    ];
@endphp
<meta name="description" content="{{ $seoText }}">
<meta name="keywords" content="{{ $seoKeywordText }}">
<meta name="robots" content="{{ $seoRobots ?? 'index,follow,max-image-preview:large' }}">
<link rel="canonical" href="{{ $seoCanonical }}">
<link rel="alternate" type="application/rss+xml" title="{{ $seoSiteName }} news and guides" href="{{ url('/feed.xml') }}">
<meta property="og:type" content="{{ $seoType }}"><meta property="og:site_name" content="{{ $seoSiteName }}"><meta property="og:title" content="{{ $seoPageTitle }}"><meta property="og:description" content="{{ $seoText }}"><meta property="og:url" content="{{ $seoCanonical }}"><meta property="og:image" content="{{ $seoImage }}"><meta property="og:image:type" content="image/svg+xml"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="{{ $seoSiteName }} — {{ $seoPageTitle }} | RemitOva.co.ke">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="{{ $seoPageTitle }}"><meta name="twitter:description" content="{{ $seoText }}"><meta name="twitter:image" content="{{ $seoImage }}">
<script type="application/ld+json" nonce="{{ request()->attributes->get('csp_nonce') }}">{!! json_encode($seoSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
@include('partials.site-head-integrations')
