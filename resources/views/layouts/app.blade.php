{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $kadActiveTenant = function_exists('tenant') ? tenant() : null;
    $kadActiveLocale = str_replace('_', '-', app()->getLocale());
    $kadTenantLangs = $kadActiveTenant ? $kadActiveTenant->cachedLanguages() : collect();
    $kadTenantCurrencies = $kadActiveTenant ? $kadActiveTenant->cachedCurrencies() : collect();
    $kadIsRtl = in_array(strtolower(substr($kadActiveLocale, 0, 2)), ['ar', 'he', 'fa', 'ur'], true)
        || (bool) $kadTenantLangs->firstWhere('language_code', strtolower($kadActiveLocale))?->is_rtl;
    $kadCanonicalUrl = function_exists('tenant_url')
        ? tenant_url(request()->getPathInfo())
        : url()->current();
    $kadTenantCountryCode = $kadActiveTenant?->country_code ?: 'KE';
@endphp
<!DOCTYPE html>
<html lang="{{ $kadActiveLocale }}" dir="{{ $kadIsRtl ? 'rtl' : 'ltr' }}" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $kadBrandSite = \App\Support\BrandingConfig::site();
        $kadWmEnabled = \App\Models\Setting::getValue('images.watermark_enabled', true);
        $kadWmLogo = (string) \App\Models\Setting::getValue('images.watermark_logo_path', '');
        $kadWmBrand = $kadBrandSite['trade_name'];
        $kadProtectImg = \App\Models\Setting::getValue('security.protect_images', true);
        $tenantGa4 = function_exists('tenant_setting') ? trim((string) tenant_setting('seo', 'ga4_id', '')) : '';
        $ga4Id = $tenantGa4 !== ''
            ? $tenantGa4
            : ((! $kadActiveTenant || $kadActiveTenant->is_primary) ? (string) config('services.analytics.ga4_id', '') : '');
        $googleVerify = function_exists('tenant_setting') ? trim((string) tenant_setting('seo', 'google_verification', '')) : '';
        $tenantPrimaryColor = $kadBrandSite['primary_color'] ?? '#0b1325';
        $tenantSecondaryColor = $kadBrandSite['secondary_color'] ?? '#15803d';
        $tenantAccentColor = $kadBrandSite['accent_color'] ?? '#dc2626';
        $globalSeoOg = (! $kadActiveTenant || $kadActiveTenant->is_primary)
            ? trim((string) \App\Models\Setting::getValue('seo.default_og_image', '/images/remitova-og.jpg'))
            : '';
        $primaryOgPath = $globalSeoOg !== '' ? $globalSeoOg : '/images/remitova-og.jpg';
        $tenantOgDefault = ! empty($kadBrandSite['og_image_path'])
            ? (str_starts_with($kadBrandSite['og_image_path'], 'http') ? $kadBrandSite['og_image_path'] : (function_exists('tenant_url') ? tenant_url($kadBrandSite['og_image_path']) : url($kadBrandSite['og_image_path'])))
            : ($kadActiveTenant && ! $kadActiveTenant->is_primary
                ? tenant_url('/tenant-og.svg')
                : (str_starts_with($primaryOgPath, 'http') ? $primaryOgPath : (function_exists('tenant_url') ? tenant_url($primaryOgPath) : url($primaryOgPath))));
        $defaultTitle = '';
        $defaultDesc = '';

        // Safe-mode bypass for logged-in admins debugging broken custom scripts (?no_custom_code=1)
        $kadBypassCustomCode = request()->boolean('no_custom_code')
            && auth()->check()
            && method_exists(auth()->user(), 'isAdmin')
            && auth()->user()->isAdmin();
        // Never inject public tenant snippets into authenticated admin tooling.
        $kadCustomCodeEnabled = ! $kadBypassCustomCode && ! request()->is('admin', 'admin/*');
        try {
            $ccTid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
            $ccFlags = \Illuminate\Support\Facades\Cache::remember("tenant:{$ccTid}:custom_code_flags_v1", 300, static function () use ($ccTid) {
                if (! \Illuminate\Support\Facades\Schema::hasTable('tenant_settings')) {
                    return ['enabled' => true, 'inject_in_portals' => false];
                }
                $rows = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $ccTid)
                    ->where('group', 'custom_code')
                    ->whereIn('key', ['enabled', 'inject_in_portals'])
                    ->pluck('value', 'key');

                return [
                    'enabled' => $rows->has('enabled') ? filter_var($rows->get('enabled'), FILTER_VALIDATE_BOOLEAN) : true,
                    'inject_in_portals' => $rows->has('inject_in_portals') ? filter_var($rows->get('inject_in_portals'), FILTER_VALIDATE_BOOLEAN) : false,
                ];
            });
            if (! ($ccFlags['enabled'] ?? true)) {
                $kadCustomCodeEnabled = false;
            }
        } catch (\Throwable) {}

        // Load active custom code snippets once from cache (tenant-isolated cache key!)
        $kadAllSnippets = collect();
        if ($kadCustomCodeEnabled) {
            try {
                $snipCacheKey = function_exists('current_tenant_id') ? ('tenant:'.current_tenant_id().':active_code_snippets_v1') : 'kad_active_code_snippets_v1';
                $rawSnippets = \Illuminate\Support\Facades\Cache::remember($snipCacheKey, 300, static function () {
                    return \Illuminate\Support\Facades\Schema::hasTable('custom_code_snippets')
                        ? \App\Models\CustomCodeSnippet::query()->where('is_active', true)->orderBy('sort_order')->get()
                        : collect();
                });
                $kadAllSnippets = $rawSnippets->filter(fn ($sn) => $sn->matchesCurrentRequest());
            } catch (\Throwable) {}
        }

        // Per-tenant SEO, analytics & custom head/body code overlay (strictly tenant-isolated!)
        $kadTenantSeoCfg = null;
        try {
            $seoTid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
            $kadTenantSeoCfg = \Illuminate\Support\Facades\Cache::remember("tenant:{$seoTid}:seo_cfg_v1", 300, static function () use ($seoTid) {
                return \Illuminate\Support\Facades\Schema::hasTable('tenant_seo_configs')
                    ? \App\Models\TenantSeoConfig::query()->where('tenant_id', $seoTid)->first()
                    : null;
            });
        } catch (\Throwable) {}

        if ($kadTenantSeoCfg) {
            if (! empty($kadTenantSeoCfg->ga4_id)) {
                $ga4Id = trim((string) $kadTenantSeoCfg->ga4_id);
            }
            if (! empty($kadTenantSeoCfg->google_verification)) {
                $googleVerify = trim((string) $kadTenantSeoCfg->google_verification);
            }
        }
        $kadSafeBrandName = \App\Support\SeoMetaResolver::safeBrandName($kadBrandSite, $kadActiveTenant);
        $kadSeoDefaults = \App\Support\SeoMetaResolver::resolveSiteDefaults($kadActiveTenant, $kadTenantSeoCfg, $kadBrandSite);
        $defaultTitle = $kadSeoDefaults['title'];
        $defaultDesc = $kadSeoDefaults['description'];
        $kadDefaultRobots = 'index, follow';
        if ($kadTenantSeoCfg) {
            if (($kadTenantSeoCfg->noindex_sort_pages && request()->has('sort'))
                || ($kadTenantSeoCfg->noindex_search_results && (request()->has('q') || request()->has('s')))
                || ($kadTenantSeoCfg->noindex_filtered_pages && (request()->has('min_price') || request()->has('max_price') || request()->has('fuel_type')))) {
                $kadDefaultRobots = 'noindex, follow';
            }
        }
        $kadGtmId = trim((string) ($kadTenantSeoCfg?->gtm_id ?? ''));
        $kadMetaPixelId = trim((string) ($kadTenantSeoCfg?->meta_pixel_id ?? ''));
        $kadBingVerify = trim((string) ($kadTenantSeoCfg?->bing_verification ?? ''));
        $kadYandexVerify = trim((string) ($kadTenantSeoCfg?->yandex_verification ?? ''));
    @endphp
    <meta name="kad-watermark" content="{{ $kadWmEnabled ? '1' : '0' }}">
    <meta name="kad-watermark-logo" content="{{ $kadWmLogo }}">
    <meta name="kad-watermark-brand" content="{{ strtoupper($kadWmBrand) }}">
    <meta name="kad-protect-images" content="{{ $kadProtectImg ? '1' : '0' }}">
    <meta name="theme-color" content="{{ $tenantPrimaryColor }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @if($googleVerify !== '')
        <meta name="google-site-verification" content="{{ $googleVerify }}">
    @endif
    @if($kadBingVerify !== '')
        <meta name="msvalidate.01" content="{{ $kadBingVerify }}">
    @endif
    @if($kadYandexVerify !== '')
        <meta name="yandex-verification" content="{{ $kadYandexVerify }}">
    @endif
    @if(! empty($kadTenantSeoCfg?->geo_region))
        <meta name="geo.region" content="{{ $kadTenantSeoCfg->geo_region }}">
    @endif
    @if(! empty($kadTenantSeoCfg?->geo_placename))
        <meta name="geo.placename" content="{{ $kadTenantSeoCfg->geo_placename }}">
    @endif
    @if(! empty($kadTenantSeoCfg?->geo_icbm))
        <meta name="ICBM" content="{{ $kadTenantSeoCfg->geo_icbm }}">
    @endif
    @php
        $kadRouteSeo = \App\Support\SeoMetaResolver::forCurrentRoute();
        $kadRouteSeoTitle = ($kadRouteSeo && $kadRouteSeo->key !== 'home')
            ? \App\Support\SeoMetaResolver::sanitizeText($kadRouteSeo->meta_title, $kadSafeBrandName)
            : '';
        $kadRouteSeoDesc = ($kadRouteSeo && $kadRouteSeo->key !== 'home')
            ? \App\Support\SeoMetaResolver::sanitizeText($kadRouteSeo->meta_description, $kadSafeBrandName)
            : '';
        $kadRouteSeoKeywords = $kadRouteSeo ? trim((string) ($kadRouteSeo->meta_keywords ?? '')) : '';
        $kadRawYieldTitle = html_entity_decode(trim(View::yieldContent('title', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedTitle = \App\Support\SeoMetaResolver::sanitizeText($kadRawYieldTitle, $kadSafeBrandName) ?: ($kadRouteSeoTitle ?: $defaultTitle);
        $kadRawYieldDesc = html_entity_decode(trim(View::yieldContent('meta_description', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedDesc = \App\Support\SeoMetaResolver::sanitizeText($kadRawYieldDesc, $kadSafeBrandName) ?: ($kadRouteSeoDesc ?: $defaultDesc);
        $kadRawYieldKeywords = html_entity_decode(trim(View::yieldContent('meta_keywords', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedKeywords = $kadRawYieldKeywords ?: $kadRouteSeoKeywords;
        $kadRouteRobots = ($kadRouteSeo && trim((string) ($kadRouteSeo->robots ?? '')) !== '') ? trim((string) $kadRouteSeo->robots) : $kadDefaultRobots;
    @endphp
    <title>{{ $kadResolvedTitle }}</title>
    <meta name="description" content="{{ $kadResolvedDesc }}">
    @if($kadResolvedKeywords !== '')
        <meta name="keywords" content="{{ $kadResolvedKeywords }}">
    @endif
    <meta name="robots" content="@yield('meta_robots', $kadRouteRobots)">
    <link rel="canonical" href="@yield('canonical', $kadCanonicalUrl)">
    <link rel="manifest" href="/manifest.json">
    @if(! empty($kadBrandSite['favicon_path']))
        <link rel="icon" href="{{ $kadBrandSite['favicon_path'] }}">
    @endif
    <link rel="alternate" type="application/rss+xml" title="{{ $kadBrandSite['trade_name'] }} RSS Feed" href="{{ function_exists('tenant_url') ? tenant_url('/feed.xml') : route('rss.blog') }}">
    @if($kadTenantLangs->isNotEmpty())
        @foreach($kadTenantLangs as $tLang)
            <link rel="alternate" hreflang="{{ strtolower($tLang->language_code) }}-{{ strtoupper($kadTenantCountryCode) }}" href="{{ $kadCanonicalUrl }}{{ $tLang->is_default ? '' : '?lang='.$tLang->language_code }}">
        @endforeach
    @else
        <link rel="alternate" hreflang="en-{{ strtoupper($kadTenantCountryCode) }}" href="{{ $kadCanonicalUrl }}">
        <link rel="alternate" hreflang="sw-{{ strtoupper($kadTenantCountryCode) }}" href="{{ $kadCanonicalUrl }}">
    @endif
    <link rel="alternate" hreflang="x-default" href="{{ $kadCanonicalUrl }}">

    <!-- OpenGraph & Twitter Meta (Tenant-Isolated) -->
    @php
        $kadRouteOgTitle = ($kadRouteSeo && $kadRouteSeo->key !== 'home')
            ? \App\Support\SeoMetaResolver::sanitizeText($kadRouteSeo->og_title ?: $kadRouteSeo->meta_title, $kadSafeBrandName)
            : '';
        $kadRouteOgDesc = ($kadRouteSeo && $kadRouteSeo->key !== 'home')
            ? \App\Support\SeoMetaResolver::sanitizeText($kadRouteSeo->og_description ?: $kadRouteSeo->meta_description, $kadSafeBrandName)
            : '';
        $kadRouteOgPath = ($kadRouteSeo && trim((string) ($kadRouteSeo->og_image ?? '')) !== '' && (! $kadActiveTenant || $kadActiveTenant->is_primary))
            ? trim((string) $kadRouteSeo->og_image)
            : '';
        $kadRouteOgAbs = $kadRouteOgPath !== ''
            ? (str_starts_with($kadRouteOgPath, 'http') ? $kadRouteOgPath : (function_exists('tenant_url') ? tenant_url($kadRouteOgPath) : url($kadRouteOgPath)))
            : $tenantOgDefault;
        $kadHomeMeta = ($kadRouteSeo && $kadRouteSeo->key === 'home' && (! $kadActiveTenant || $kadActiveTenant->is_primary))
            ? \App\Support\SeoMetaResolver::resolveHomeMeta($kadRouteSeo, $kadActiveTenant, $kadTenantSeoCfg, $kadBrandSite)
            : [];
        $kadRawOgTitle = html_entity_decode(trim(View::yieldContent('og_title', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedOgTitle = \App\Support\SeoMetaResolver::sanitizeText($kadRawOgTitle, $kadSafeBrandName) ?: ($kadRouteOgTitle ?: ($kadHomeMeta['og_title'] ?? $kadResolvedTitle));
        $kadRawOgDesc = html_entity_decode(trim(View::yieldContent('og_description', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedOgDesc = \App\Support\SeoMetaResolver::sanitizeText($kadRawOgDesc, $kadSafeBrandName) ?: ($kadRouteOgDesc ?: ($kadHomeMeta['og_description'] ?? $kadResolvedDesc));
        $kadYieldOgImg = html_entity_decode(trim(View::yieldContent('og_image', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedOgImage = $kadYieldOgImg !== '' ? $kadYieldOgImg : $kadRouteOgAbs;
        $kadIsDefaultHeaderOg = str_contains($kadResolvedOgImage, '/images/remitova-og.jpg');
        $kadIsStandard1200Og = str_contains($kadResolvedOgImage, '/images/og/og-') || str_contains($kadResolvedOgImage, '/og/blog/') || str_contains($kadResolvedOgImage, '/og/page/');
        $kadOgMime = match (strtolower((string) pathinfo((string) parse_url($kadResolvedOgImage, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };
        $kadYieldOgAlt = html_entity_decode(trim(View::yieldContent('og_image_alt', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $kadResolvedOgAlt = $kadYieldOgAlt !== '' ? $kadYieldOgAlt : \App\Support\BrandingConfig::imageAlt($kadResolvedOgTitle, $kadBrandSite['tagline'] ?? 'Digital services and business technology', $kadSafeBrandName);
    @endphp
    <meta property="og:site_name" content="{{ $kadBrandSite['trade_name'] }}">
    <meta property="og:title" content="{{ $kadResolvedOgTitle }}">
    <meta property="og:description" content="{{ $kadResolvedOgDesc }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ $kadCanonicalUrl }}">
    <meta property="og:image" content="{{ $kadResolvedOgImage }}">
    @if(str_starts_with($kadResolvedOgImage, 'https://'))
        <meta property="og:image:secure_url" content="{{ $kadResolvedOgImage }}">
    @endif
    <meta property="og:image:type" content="{{ $kadOgMime }}">
    @if($kadIsDefaultHeaderOg)
        <meta property="og:image:width" content="2400">
        <meta property="og:image:height" content="1260">
    @elseif($kadIsStandard1200Og)
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
    @endif
    <meta property="og:image:alt" content="{{ $kadResolvedOgAlt }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $kadResolvedOgTitle }}">
    <meta name="twitter:description" content="{{ $kadResolvedOgDesc }}">
    <meta name="twitter:image" content="{{ $kadResolvedOgImage }}">
    <meta name="twitter:image:alt" content="{{ $kadResolvedOgAlt }}">

    @include('partials.theme-head')
    <style>
        :root {
            --tenant-primary: {{ $tenantPrimaryColor }};
            --tenant-secondary: {{ $tenantSecondaryColor }};
            --tenant-accent: {{ $tenantAccentColor }};
        }
        @keyframes kenyaWaveRunLR {
            0% { transform: translate3d(-50%, 0, 0); }
            100% { transform: translate3d(0, 0, 0); }
        }
        .kenya-flag-wave-track {
            display: flex;
            width: 200%;
            height: 100%;
            animation: kenyaWaveRunLR 14s linear infinite;
            will-change: transform;
        }
        .kenya-flag-wave-track-ambient {
            display: flex;
            width: 200%;
            height: 100%;
            animation: kenyaWaveRunLR 22s linear infinite;
            will-change: transform;
        }
        @media (prefers-reduced-motion: reduce) {
            .kenya-flag-wave-track,
            .kenya-flag-wave-track-ambient {
                animation: none;
                transform: translate3d(-25%, 0, 0);
            }
        }
    </style>

    @if($ga4Id)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{ $ga4Id }}');</script>
    @endif
    @foreach($kadAllSnippets->where('placement', 'head') as $hsn){!! $hsn->code !!}@endforeach
    @if($gVer = \App\Models\Setting::getValue('seo.google_verification', ''))
        <meta name="google-site-verification" content="{{ $gVer }}">
    @endif
    @if($bVer = \App\Models\Setting::getValue('seo.bing_verification', ''))
        <meta name="msvalidate.01" content="{{ $bVer }}">
    @endif
    <meta name="kad-pwa-enabled" content="{{ filter_var(\App\Models\Setting::getValue('pwa.prompt_enabled', '1'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0' }}">
    <meta name="kad-pwa-interval" content="{{ (int) \App\Models\Setting::getValue('pwa.prompt_interval_hours', 24) }}">
    <meta name="kad-app-name" content="{{ $kadBrandSite['trade_name'] }}">
    <meta name="kad-push-enabled" content="{{ filter_var(\App\Models\Setting::getValue('push.enabled', '1'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0' }}">
    <meta name="kad-vapid-public" content="{{ \App\Models\Setting::getValue('push.vapid_public_key', '') }}">
    <meta name="remitova-user-auth" content="{{ auth()->check() ? '1' : '0' }}">
    @stack('head')
    @if($kadGtmId !== '')
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ e($kadGtmId) }}');</script>
    @endif
    @if($kadMetaPixelId !== '')
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{{ e($kadMetaPixelId) }}');fbq('track','PageView');</script>
    @endif
    @if(! $kadTenantSeoCfg || $kadTenantSeoCfg->enable_schema_jsonld)
        @php
            $kadOrgBase = ($kadActiveTenant && ! empty($kadActiveTenant->primary_domain)) ? rtrim($kadActiveTenant->baseUrl(), '/') : rtrim(url('/'), '/');
            $kadWebSiteSchema = [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $kadBrandSite['trade_name'],
                'url' => $kadOrgBase,
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $kadOrgBase.'/services?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ];
        @endphp
        <script type="application/ld+json">{!! json_encode($kadWebSiteSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif
    @if($kadCustomCodeEnabled && ! empty($kadTenantSeoCfg?->custom_head_code))
        {!! $kadTenantSeoCfg->custom_head_code !!}
    @endif
    @stack('styles')
</head>
@php
    $kadDrawerItems = \App\Models\NavigationMenuItem::forLocation('drawer', auth()->user());
    $kadDrawerGrouped = $kadDrawerItems->groupBy(fn ($it) => $it->group_label ?: 'Remitova workspace');
    $kadAuthUser = auth()->user();
    // Admin accounts only ever see Admin Portal tabs in the drawer — external
    // (public site) pages are hidden for them (spec §2.2 / user requirement).
    $kadIsAdminDrawer = (bool) ($kadAuthUser && $kadAuthUser->isAdmin());
    $kadAdminNav = $kadIsAdminDrawer ? \App\Support\AdminPortalMenu::groups($kadAuthUser) : [];
    // Signed-in clients get their Client Portal tabs pinned above site pages.
    $kadClientPortalNav = (! $kadIsAdminDrawer && $kadAuthUser) ? [
        ['remitova.dashboard', 'remitova.dashboard', '🏠 Portal dashboard'],
        ['remitova.portal.orders', 'remitova.portal.orders', '📦 My orders'],
        ['remitova.portal.invoices', 'remitova.portal.invoices', '🧾 Invoices & billing'],
        ['remitova.portal.services', 'remitova.portal.services', '🛠️ My services'],
        ['remitova.portal.hosting', 'remitova.portal.hosting', '☁️ Hosting'],
        ['remitova.portal.domains', 'remitova.portal.domains', '🌐 Domains'],
        ['remitova.portal.quotes', 'remitova.portal.quotes', '📑 Quotes'],
        ['remitova.portal.downloads', 'remitova.portal.downloads', '⬇️ Downloads & licenses'],
        ['remitova.portal.support', 'remitova.portal.support', '🎧 Support'],
        ['remitova.portal.projects', 'remitova.portal.projects', '🚀 Projects'],
        ['account.profile', 'account.profile*', '👤 My account'],
    ] : [];
    // WHMCS billing panel jump (SSO auto-login) — visible whenever WHMCS is
    // enabled; the endpoint soft-lands with a notice until installed
    // (WHMCS-INTEGRATION.md §4; never a /whmcs URL).
    if (config('whmcs.enabled', false)) {
        $kadClientPortalNav[] = ['account.whmcs', 'account.whmcs', '💳 Hosting & domains billing'];
    }
@endphp
<body class="kad-edge-page has-mobile-sticky bg-slate-50 text-slate-800 antialiased min-h-screen w-full flex flex-col"
      x-data="{
          desktopSidebar: true,
          mobileOpen: false,
          toggleDesktopSidebar() {
              this.desktopSidebar = true;
              try { localStorage.setItem('kad_pc_sidebar', '1'); } catch (e) {}
          }
      }"
      x-init="try { localStorage.setItem('kad_pc_sidebar', '1'); } catch (e) {}"
      @keydown.escape.window="mobileOpen = false"
      @resize.window="if (window.innerWidth >= 1024) mobileOpen = false">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:bg-red-600 focus:text-white focus:px-4 focus:py-2 focus:rounded-lg">Skip to content</a>

    @if(session('impersonator_admin_id'))
        <div class="w-full sticky top-0 bg-amber-400 text-slate-950 text-xs font-bold py-2 px-4 text-center flex flex-wrap items-center justify-center gap-3 z-[90] border-b border-amber-600 shadow">
            <span>⚠ Impersonating <strong>{{ auth()->user()->name ?? 'User' }}</strong> ({{ auth()->user()->email ?? '' }})</span>
            <span class="px-2 py-0.5 rounded bg-slate-950/15 uppercase text-[10px] font-black">{{ session('impersonation_read_only') ? 'READ-ONLY' : 'RESTRICTED WRITE' }}</span>
            @if(session('impersonation_expires_at'))
                <span class="text-[11px]">Expires {{ \Illuminate\Support\Carbon::parse(session('impersonation_expires_at'))->format('H:i') }} UTC</span>
            @endif
            <form method="POST" action="{{ route('admin.impersonate.stop') }}" class="inline">
                @csrf
                <button type="submit" class="kad-compact bg-slate-950 text-white px-3 py-1 rounded-md hover:bg-slate-800 transition">Exit Impersonation →</button>
            </form>
        </div>
    @endif

    @if($kadCustomCodeEnabled && ! empty($kadTenantSeoCfg?->custom_body_start_code)){!! $kadTenantSeoCfg->custom_body_start_code !!}@endif
    @foreach($kadAllSnippets->where('placement', 'body_start') as $sn){!! $sn->code !!}@endforeach

    @include('partials.header')

    @if(request()->is('admin/remitova') && auth()->check() && auth()->user()->isAdmin())
        @php
            $adminQuickSearchIndex = \App\Support\AdminSearchCatalog::entries(function_exists('current_tenant_id') ? (int) current_tenant_id() : 1);
            if (! auth()->user()->isGlobalSuperAdmin()) {
                $adminQuickSearchIndex = array_values(array_filter($adminQuickSearchIndex, static fn (array $entry): bool => empty($entry['super_only'])));
            }
        @endphp
        <section class="mx-auto mt-4 flex w-[min(96%,1500px)] flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-label="Admin deep search">
            <label class="flex min-w-[240px] flex-1 items-center gap-3 text-xs font-bold text-slate-600">⌕ <input id="admin-deep-search" type="search" placeholder="Find any setting, tab, code..." class="min-h-10 w-full rounded-lg border border-slate-200 px-3 font-normal"></label>
            <a href="{{ route('admin.settings.custom-code') }}" class="text-xs font-bold text-emerald-800">Custom Code (Head &amp; Footer)</a>
            <div id="admin-deep-search-results" class="basis-full" aria-live="polite"></div>
        </section>
        <script>
            window.__KAD_ADMIN_SEARCH_INDEX = @json($adminQuickSearchIndex);
            (() => {
                const input = document.getElementById('admin-deep-search');
                const results = document.getElementById('admin-deep-search-results');
                if (!input || !results) return;
                let timer;
                input.addEventListener('input', () => {
                    clearTimeout(timer);
                    const query = input.value.trim();
                    if (query.length < 2) { results.replaceChildren(); return; }
                    timer = setTimeout(async () => {
                        try {
                            const response = await fetch(`{{ route('admin.global-search') }}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
                            if (!response.ok) return;
                            const payload = await response.json();
                            results.replaceChildren();
                            for (const item of (payload.results || []).slice(0, 8)) {
                                const link = document.createElement('a');
                                link.className = 'mr-2 mt-2 inline-flex rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-emerald-50';
                                link.href = item.url || '#';
                                link.textContent = item.title || item.label || 'Search result';
                                results.append(link);
                            }
                        } catch (_) { results.replaceChildren(); }
                    }, 160);
                });
            })();
        </script>
    @endif

    @if(auth()->check() && auth()->user()->isGlobalSuperAdmin() && $kadActiveTenant && ! $kadActiveTenant->is_primary)
        @php($kadPrimaryTenant = app(\App\Services\TenantManager::class)->primary())
        @if($kadPrimaryTenant)
            <div class="w-full border-b border-amber-500 bg-amber-100 px-4 py-2 text-center text-xs font-bold text-slate-900">
                Viewing {{ $kadActiveTenant->country_name }} workspace.
                <a class="ml-2 underline" href="/admin/tenants/switch?tenant={{ urlencode($kadPrimaryTenant->slug) }}">Return to Country Dashboard</a>
            </div>
        @endif
    @endif

    <!-- Desktop Persistent Open Left Drawer + Right Content Shell (Mobile uses slide-in drawer) -->
    <div class="flex flex-grow w-full min-w-0 relative">
        <!-- Mobile Drawer Backdrop -->
        <div x-show="mobileOpen" x-cloak @click="mobileOpen = false" class="fixed inset-0 bg-slate-950/70 backdrop-blur-sm z-[65] lg:hidden no-print"></div>

        <!-- Left Navigation Sidebar (Hidden slide-in drawer on phone; always pinned & open on PC) -->
        <aside
            :class="mobileOpen ? 'is-mobile-open translate-x-0' : '-translate-x-full'"
            class="kad-responsive-sidebar kad-responsive-sidebar-app fixed lg:sticky top-0 lg:top-[61px] left-0 z-[70] lg:z-20 w-72 lg:w-[15.5rem] xl:w-64 -translate-x-full lg:translate-x-0 bg-white border-r border-slate-200 h-screen lg:h-[calc(100vh-61px)] overflow-y-auto shrink-0 transition-transform duration-200 flex flex-col justify-between no-print"
            aria-label="Sidebar Navigation"
        >
            <div class="p-3 space-y-3 text-xs font-semibold">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-200 lg:hidden">
                    @include('partials.logo', ['variant' => 'light'])
                    <button type="button" @click="mobileOpen = false" class="kad-tap-icon rounded-lg bg-slate-100 text-slate-700" aria-label="Close menu">✕</button>
                </div>

                @if($kadIsAdminDrawer)
                    {{-- Admin Portal tabs only — no external/public pages for admin accounts. --}}
                    @foreach($kadAdminNav as $grpName => $grpItems)
                        <div>
                            <p class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">{{ $grpName }}</p>
                            <div class="space-y-0.5">
                                @foreach($grpItems as [$rn, $mp, $lb])
                                    @if(\Illuminate\Support\Facades\Route::has($rn))
                                        <a href="{{ route($rn, [], false) }}" @click="mobileOpen = false"
                                           data-admin-tab="{{ $rn }}"
                                           class="flex items-center justify-between gap-2 min-h-[36px] px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs($mp) ? 'bg-[#dc2626] text-white shadow-sm font-bold' : 'text-slate-700 hover:bg-slate-100 hover:text-[#dc2626]' }}">
                                            <span class="truncate">{{ $lb }}</span>
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @else
                    @if($kadClientPortalNav !== [])
                        <div>
                            <p class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">My account</p>
                            <div class="space-y-0.5">
                                @foreach($kadClientPortalNav as [$rn, $mp, $lb])
                                    @if(\Illuminate\Support\Facades\Route::has($rn))
                                        <a href="{{ route($rn, [], false) }}" @click="mobileOpen = false"
                                           data-portal-tab="{{ $rn }}"
                                           class="flex items-center justify-between gap-2 min-h-[36px] px-2.5 py-1.5 rounded-lg transition {{ request()->routeIs($mp) ? 'bg-[#dc2626] text-white shadow-sm font-bold' : 'text-slate-700 hover:bg-slate-100 hover:text-[#dc2626]' }}">
                                            <span class="truncate">{{ $lb }}</span>
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @foreach($kadDrawerGrouped as $grpName => $grpItems)
                        <div>
                            <p class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">{{ $grpName }}</p>
                            <div class="space-y-0.5">
                                @foreach($grpItems as $mi)
                                    <a href="{{ $mi->resolvedUrl() }}"
                                       @if($mi->open_in_new_tab) target="_blank" rel="noopener" @endif
                                       @click="mobileOpen = false"
                                       class="flex items-center justify-between gap-2 min-h-[36px] px-2.5 py-1.5 rounded-lg transition {{ $mi->isCurrent() ? 'bg-[#dc2626] text-white shadow-sm' : 'text-slate-700 hover:bg-slate-100 hover:text-[#dc2626]' }}">
                                        <span class="inline-flex items-center gap-2 truncate">
                                            @if($mi->icon)<span class="text-sm shrink-0">{{ $mi->icon }}</span>@endif
                                            <span class="truncate">{{ $mi->label }}</span>
                                        </span>
                                        @if($mi->badge)
                                            <span class="text-[9px] font-black uppercase px-1.5 py-0.5 rounded-full shrink-0 {{ $mi->isCurrent() ? 'bg-white/20 text-white' : ($mi->badge_color === 'red' ? 'bg-red-100 text-red-700' : ($mi->badge_color === 'amber' ? 'bg-amber-100 text-amber-800' : ($mi->badge_color === 'sky' ? 'bg-sky-100 text-sky-700' : 'bg-emerald-100 text-emerald-700'))) }}">{{ $mi->badge }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @if($kadDrawerItems->isEmpty())
                    {{-- Safe Remitova fallback navigation before the catalog is seeded. --}}
                    <div class="space-y-0.5" data-public-fallback>
                        <p class="px-2.5 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Remitova</p>
                        @foreach([['Home','/'],['Services','/services'],['Packages','/packages'],['ISP billing','/portal/isp'],['Hosting','/hosting'],['Domains','/domains'],['Projects','/projects'],['Orders','/orders'],['Billing','/billing'],['Support','/support'],['SEO','/seo'],['Social','/smm'],['Monitoring','/monitoring'],['AI workspace','/ai'],['About','/about'],['Contact','/contact']] as [$label,$url])
                            <a href="{{ $url }}" class="flex items-center gap-2 min-h-[36px] px-2.5 py-1.5 rounded-lg hover:bg-slate-100">{{ $label }}</a>
                        @endforeach
                    </div>
                    @endif
                @endif
                @if($kadTenantCurrencies->count() > 1 || $kadTenantLangs->count() > 1)
                    <div class="mt-3 pt-3 border-t border-slate-200 space-y-2 px-1">
                        @if($kadTenantCurrencies->count() > 1 && !str_ends_with(strtolower(request()->getHost()), '.co.ke'))
                            <div class="flex flex-wrap items-center gap-1 text-[10px]">
                                <span class="text-slate-400 font-bold uppercase mr-1">Currency:</span>
                                @foreach($kadTenantCurrencies as $curOpt)
                                    <a href="{{ route('tenant.switch-currency', $curOpt->currency_code) }}" class="px-2 py-0.5 rounded border {{ (function_exists('tenant_currency') ? tenant_currency() : 'USD') === $curOpt->currency_code ? 'bg-[#0b1325] text-white border-[#0b1325]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100' }} font-bold">{{ $curOpt->currency_code }}</a>
                                @endforeach
                            </div>
                        @endif
                        @if($kadTenantLangs->count() > 1)
                            <div class="flex flex-wrap items-center gap-1 text-[10px]">
                                <span class="text-slate-400 font-bold uppercase mr-1">Lang:</span>
                                @foreach($kadTenantLangs as $lngOpt)
                                    <a href="{{ route('tenant.switch-language', $lngOpt->language_code) }}" class="px-2 py-0.5 rounded border {{ strtolower(app()->getLocale()) === strtolower($lngOpt->language_code) ? 'bg-[#dc2626] text-white border-[#dc2626]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100' }} font-bold uppercase">{{ $lngOpt->language_code }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <div class="p-3 border-t border-slate-200 bg-slate-50 space-y-2 text-xs">
                @auth
                    <a href="{{ auth()->user()->isAdmin()?'/admin/remitova':'/portal' }}" class="flex items-center justify-center min-h-[38px] rounded-xl bg-[#0b1325] text-white font-bold hover:bg-slate-800">📊 Remitova workspace</a>
                    <a href="{{ route('portals.hub') }}" data-portal-hub-link class="flex items-center justify-center min-h-[34px] rounded-lg border border-slate-300 bg-white text-slate-700 font-bold hover:bg-slate-100">🧭 Switch portal</a>
                    @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.menus.index') }}" class="flex items-center justify-center min-h-[34px] rounded-lg border border-slate-300 bg-white text-slate-700 font-bold hover:bg-slate-100">✏️ Edit Menu Order</a>
                    @endif
                @else
                    <div class="grid grid-cols-2 gap-1.5">
                        <a href="{{ route('login') }}" class="flex items-center justify-center min-h-[38px] rounded-xl border border-slate-300 bg-white font-bold">Login</a>
                        <a href="{{ route('register') }}" class="flex items-center justify-center min-h-[38px] rounded-xl bg-[#dc2626] text-white font-bold">Register</a>
                    </div>
                @endauth
            </div>
        </aside>

        <!-- Right Main Content + Footer Column -->
        <div class="flex-1 flex flex-col min-w-0 w-full">
            <main class="flex-grow w-full min-w-0" id="main-content">
                @yield('content')
            </main>
            <div class="kad-full">@include('partials.ad-slot', ['slot' => 'footer_above'])</div>
            @include('partials.footer')
        </div>
    </div>

    @foreach($kadAllSnippets->where('placement', 'footer') as $sn){!! $sn->code !!}@endforeach


    <script defer src="/js/kad-charts.js"></script>
    <script defer src="/js/kad-media-guard.js?v={{ @filemtime(public_path('js/kad-media-guard.js')) ?: 2 }}"></script>
    <script defer src="/js/kad-security-ux.js"></script>
    <script defer src="/js/kad-ux-kit.js"></script>
    <script defer src="/js/kad-image-upload.js"></script>
    <script defer src="/js/kad-pwa-push.js"></script>
    <script defer src="/js/remitova-autosave.js"></script>
    @if($kadCustomCodeEnabled && ! empty($kadTenantSeoCfg?->custom_body_end_code)){!! $kadTenantSeoCfg->custom_body_end_code !!}@endif
    @foreach($kadAllSnippets->where('placement', 'body_end') as $sn){!! $sn->code !!}@endforeach
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }
    </script>
    @include('partials.tinymce')
    @stack('scripts')
</body>
</html>
