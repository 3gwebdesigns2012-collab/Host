@php
    /** Shared public-site header. $active = home|services|packages|billing|support|about|contact. Brand, logo and contacts come from the admin settings ($site). */
    $active = $active ?? '';
    $brand = $site['brand'] ?? ['name' => 'RemitOva', 'tagline' => '', 'logo_url' => '/assets/remitova-logo.svg', 'wordmark' => ['before' => 'Remit', 'accent' => 'Ova', 'after' => '']];
    $contact = $site['contact'] ?? [];
    $mark = $brand['wordmark'];
    $publicPages = is_array($publicPages ?? null) ? $publicPages : [];
    $navItems = [
        ['key' => 'home', 'href' => '/', 'label' => 'Home'],
        ['key' => 'services', 'href' => '/services', 'label' => 'Services'],
        ['key' => 'packages', 'href' => '/packages', 'label' => 'Billing packages'],
        ['key' => 'shop', 'href' => '/shop', 'label' => 'Shop'],
        ['key' => 'billing', 'href' => '/billing', 'label' => 'Billing'],
        ['key' => 'support', 'href' => '/support', 'label' => 'Support'],
        ['key' => 'blog', 'href' => '/blog', 'label' => 'Blog'],
        ['key' => 'about', 'href' => '/about', 'label' => 'About Us'],
        ['key' => 'contact', 'href' => '/contact', 'label' => 'Contact Us'],
    ];
    // Pre-render each link so the markup below stays free of nested directives.
    $navHtml = '';
    $mobileHtml = '';
    foreach ($navItems as $item) {
        $suffix = in_array($item['key'], ['home', 'contact', 'shop'], true) ? '' : '⌄';
        $current = $active === $item['key'] ? ' aria-current="page"' : '';
        $navHtml .= '<a href="'.$item['href'].'"'.$current.'>'.$item['label'].$suffix.'</a>';
        if ($item['key'] !== 'home') { $mobileHtml .= '<a href="'.$item['href'].'">'.$item['label'].'</a>'; }
    }
    $publicPageLinks = '';
    $mobilePublicPageLinks = '';
    foreach ($publicPages as $publicPage) {
        $slug = (string)($publicPage['slug'] ?? '');
        if (! \App\Support\PublicPageCatalog::validSlug($slug)) { continue; }
        $label = e((string)($publicPage['label'] ?? $slug));
        $href = '/isp/'.e($slug);
        $publicPageLinks .= '<a href="'.$href.'">'.$label.'</a>';
        $mobilePublicPageLinks .= '<a href="'.$href.'">'.$label.'</a>';
    }
    if ($publicPageLinks !== '') {
        $navHtml .= '<details class="public-pages-menu"><summary>Pages⌄</summary><div class="public-pages-dropdown" aria-label="Additional public pages">'.$publicPageLinks.'</div></details>';
        $mobileHtml .= '<div class="mobile-pages-list"><strong>Additional pages</strong>'.$mobilePublicPageLinks.'</div>';
    }
    $phone = trim((string)($contact['phone'] ?? ''));
    $email = trim((string)($contact['email'] ?? ''));
    $address = trim((string)($contact['address'] ?? ''));
@endphp
  <div class="kenya-flag-ribbon" aria-hidden="true"></div>
  <div class="utility">@if($phone !== '')<span>☎ <a href="tel:{{ \App\Support\SiteContent::tel($phone) }}">{{ $phone }}</a></span>@endif @if($email !== '')<span>✉ <a href="mailto:{{ $email }}">{{ $email }}</a></span>@endif @if($address !== '')<span>⌖ {{ $address }}</span>@endif<span class="network"><i></i> Network status: {{ $contact['network_status'] ?? 'Online' }}</span>@php $socials = array_filter([$contact['facebook'] ?? '', $contact['x'] ?? '', $contact['instagram'] ?? '', $contact['linkedin'] ?? '']); @endphp @if($socials)<div class="social">@if(!empty($contact['facebook']))<a href="{{ $contact['facebook'] }}" aria-label="Facebook">f</a>@endif @if(!empty($contact['x']))<a href="{{ $contact['x'] }}" aria-label="X">𝕏</a>@endif @if(!empty($contact['instagram']))<a href="{{ $contact['instagram'] }}" aria-label="Instagram">◎</a>@endif @if(!empty($contact['linkedin']))<a href="{{ $contact['linkedin'] }}" aria-label="LinkedIn">in</a>@endif</div>@endif</div>
  <header class="site-nav"><a class="wordmark" href="/isp/" aria-label="{{ $brand['name'] }} home">@if(!empty($brand['logo_path']))<img class="brand-logo" src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}">@else<span class="wifi-mark"><img src="{{ $brand['logo_url'] }}" alt="" width="30" height="30"></span><span>{{ $mark['before'] }}<b>{{ $mark['accent'] }}</b>{{ $mark['after'] }}<small>{{ $brand['tagline'] }}</small></span>@endif</a><nav aria-label="Main navigation">{!! $navHtml !!}</nav><a class="nav-login" href="/isp/login">♙ Operator Login</a><details class="mobile-menu"><summary aria-label="Open navigation">☰</summary><div class="mobile-links">{!! $mobileHtml !!}<a href="/isp/client/dashboard">Customer Portal</a></div></details></header>
