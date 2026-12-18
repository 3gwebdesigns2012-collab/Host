{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Panel') — {{ \App\Support\BrandingConfig::site()['trade_name'] }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.theme-head')
    @stack('styles')
</head>
@php
    $adminUser = auth()->user();
    $adminBrand = \App\Support\BrandingConfig::site();
    $adminOnlineCount = app(\App\Services\PortalAnalyticsService::class)->onlineUsersCount(5);

    // Admin portal tabs only — sourced from the shared AdminPortalMenu so the
    // admin drawer never renders external/public site pages.
    $adminNav = \App\Support\AdminPortalMenu::groups($adminUser);
    /*
    $legacyAdminNav = [
        'Remitova operations' => [
            ['remitova.admin', 'remitova.admin', '📊 Operations overview'],
            ['admin.remitova.operations', 'admin.remitova.operations*', '🧾 Orders, billing & support'],
            ['admin.remitova.orders', 'admin.remitova.orders*', '📦 Order flow & fulfillment'],
            ['admin.remitova.catalog', 'admin.remitova.catalog*', '🧩 Services & packages'],
            ['admin.remitova.isp', 'admin.remitova.isp*', '📡 ISP control centre'],
            ['admin.users.index', 'admin.users.index', '👥 Client accounts'],
            ['admin.profile', 'admin.profile*', '👤 Admin profile'],
        ],
        'Services & hosting' => [
            ['admin.remitova.catalog', 'admin.remitova.catalog*', '📚 Service catalog'],
            ['admin.remitova.operations', 'admin.remitova.operations*', '☁️ Hosting servers & instances'],
            ['admin.remitova.catalog', 'admin.remitova.catalog*', '🌐 Domain pricing & requests'],
            ['admin.remitova.catalog', 'admin.remitova.catalog*', '📦 Service packages'],
            ['admin.settings.professionals', 'admin.settings.professionals*', '👩‍💻 IT specialist directory'],
        ],
        'Billing & payments' => [
            ['admin.remitova.operations', 'admin.remitova.operations*', '🧾 Invoices & transactions'],
            ['admin.remitova.operations', 'admin.remitova.operations*', '💳 Payment gateways & invoices'],
            ['admin.settings.currencies', 'admin.settings.currencies*', '💱 Currencies & regional pricing'],
            ['admin.reports.index', 'admin.reports.*', '📈 Billing reports'],
        ],
        'Support & communications' => [
            ['admin.ops.support', 'admin.ops.support*', '🎧 Support tickets'],
            ['admin.sms.index', 'admin.sms.*', '📱 SMS center'],
            ['admin.communications.bulk', 'admin.communications.bulk*', '📣 Email & SMS campaigns'],
            ['admin.communications.email-tracking', 'admin.communications.email-tracking*', '✉️ Email activity'],
            ['admin.settings.emails', 'admin.settings.emails*', '⚙️ SMTP & email templates'],
            ['admin.settings.messaging-providers', 'admin.settings.messaging-providers*', '💬 SMS & WhatsApp providers'],
            ['admin.settings.notifications', 'admin.settings.notifications*', '🔔 Notification templates'],
        ],
        'Content, SEO & growth' => [
            ['admin.pages.index', 'admin.pages.*', '📄 CMS pages & metadata'],
            ['admin.blog.index', 'admin.blog.index', '✍️ Insights & articles'],
            ['admin.settings.seo', 'admin.settings.seo*', '🔍 SEO, sitemap & robots'],
            ['admin.menus.index', 'admin.menus.*', '🧭 Navigation menus'],
            ['admin.ops.affiliates', 'admin.ops.affiliates*', '🤝 Affiliates'],
        ],
        'Security & platform' => [
            ['admin.settings.security', 'admin.settings.security*', '🛡️ Security & 2FA'],
            ['admin.roles.index', 'admin.roles.*', '🔑 Roles & permissions'],
            ['admin.audit-logs.index', 'admin.audit-logs.*', '📜 Audit logs'],
            ['admin.remitova.operations', 'admin.remitova.operations*', '🔌 Integrations & API access'],
            ['admin.cron.index', 'admin.cron.*', '⏱️ Scheduled tasks'],
            ['admin.system-health.index', 'admin.system-health.*', '🩺 System health'],
            ['admin.tenants.index', 'admin.tenants.index', '🌍 Regional tenants'],
        ],
    ];
    */

    $isSupportStaff = (bool) ($adminUser && $adminUser->isSupportStaff());
    $isGlobalSuperAdmin = (bool) ($adminUser && $adminUser->isGlobalSuperAdmin());

    if ($isGlobalSuperAdmin) {
        $adminNav = array_merge([
            '0. Multi-Country Tenants' => [
                ['admin.tenants.index', 'admin.tenants.index', '🌍 All Tenants & Global Stats'],
                ['admin.tenants.create', 'admin.tenants.create', '🚀 Launch Country (13-Step)'],
            ],
        ], $adminNav);
    }

    // Strict allowlist filter for Support Staff: customer accounts, support tickets and communications only.
    if ($isSupportStaff) {
        $filteredNav = [];
        foreach ($adminNav as $grpName => $grpItems) {
            $kept = array_values(array_filter(
                $grpItems,
                static fn ($item) => \App\Http\Middleware\SupportStaffAccessMiddleware::isRouteAllowedForSupport($item[0])
            ));
            if ($kept !== []) {
                $filteredNav[$grpName] = $kept;
            }
        }
        $adminNav = $filteredNav;
    }

    // Load active tenant & switcher list for Global Super Admins
    $tmSvc = app(\App\Services\TenantManager::class);
    $activeAdminTenant = $tmSvc->current();
    $primaryAdminTenant = $tmSvc->primary();
    $isAdminGlobalView = $tmSvc->isGlobalAdminView();
    $adminReqHost = $tmSvc->normalizeDomain(request()->getHost());
    $switcherTenants = collect();
    if ($isGlobalSuperAdmin) {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenants')) {
                $switcherTenants = \App\Models\Tenant::query()
                    ->with('country:code,flag_emoji')
                    ->orderByDesc('is_primary')
                    ->orderByDesc('is_pinned')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug', 'country_code', 'country_name', 'primary_domain', 'status', 'is_primary', 'is_pinned']);
            }
        } catch (\Throwable) {}
    }

    $activeAdminFlag = $isAdminGlobalView
        ? '🌍'
        : \App\Services\TenantManager::flagEmojiFor($activeAdminTenant?->country_code ?? 'KE', $activeAdminTenant?->country?->flag_emoji);
    $primaryAdminFlag = \App\Services\TenantManager::flagEmojiFor($primaryAdminTenant?->country_code ?? 'KE', $primaryAdminTenant?->country?->flag_emoji);
    $adminHostDiffersFromTenant = $activeAdminTenant
        && ! $isAdminGlobalView
        && ! empty($activeAdminTenant->primary_domain)
        && ! $tmSvc->isLocalOrPreviewHost($adminReqHost)
        && ! $tmSvc->hostBelongsToTenant($adminReqHost, $activeAdminTenant);

    // Compact client-side deep settings/tab search index (filtered by admin permissions)
    $adminQuickSearchIndex = \App\Support\AdminSearchCatalog::authorizedItems($adminUser, $activeAdminTenant?->id);

    // Fully open every sidebar category by default on PC & mobile drawer
    $totalGroups = count($adminNav);
    $defaultOpenGroups = [];
    for ($gIdx = 0; $gIdx < $totalGroups; $gIdx++) {
        $defaultOpenGroups[$gIdx] = true;
    }
@endphp
<body class="kad-portal-shell bg-slate-50 text-slate-800 antialiased min-h-screen w-full flex flex-col"
      x-data="{
          sidebarOpen: false,
          tenantSwitcherOpen: false,
          tenantQuery: '',
          sidebarQuery: '',
          desktopSidebar: true,
          openGroups: {{ json_encode($defaultOpenGroups) }},
          toggleGroup(i) { this.openGroups[i] = !this.openGroups[i]; },
          expandAll() { for (let i = 0; i < {{ $totalGroups }}; i++) this.openGroups[i] = true; },
          collapseExtra() { for (let i = 0; i < {{ $totalGroups }}; i++) this.openGroups[i] = i < 4; },
          sidebarTraceHits() {
              const raw = (this.sidebarQuery || '').trim().toLowerCase();
              if (raw.length < 2) return [];
              const norm = raw.replace(/[^a-z0-9\s._-]+/g, ' ').trim();
              const toks = norm.split(/[\s,\/›>]+/).filter(t => t.length >= 2);
              if (!toks.length) return [];
              const idx = window.__REMITOVA_ADMIN_SEARCH_INDEX || [];
              const hits = [];
              for (let i = 0; i < idx.length; i++) {
                  const it = idx[i];
                  const tL = it.title.toLowerCase();
                  const pL = it.path.toLowerCase();
                  const kL = (it.keywords || '').toLowerCase();
                  let score = 0, matched = 0;
                  if (tL.includes(raw) || (norm && tL.includes(norm))) score += 90;
                  else if (pL.includes(raw) || (norm && pL.includes(norm))) score += 55;
                  else if (kL.includes(raw) || (norm && kL.includes(norm))) score += 45;
                  for (let j = 0; j < toks.length; j++) {
                      const tk = toks[j];
                      if (tL.includes(tk)) { score += 30; matched++; }
                      else if (pL.includes(tk)) { score += 18; matched++; }
                      else if (kL.includes(tk)) { score += 14; matched++; }
                  }
                  if (toks.length >= 2 && matched < toks.length) continue;
                  if (score > 0 && matched > 0) hits.push({ item: it, score });
              }
              hits.sort((a, b) => b.score - a.score);
              return hits.slice(0, 10).map(h => h.item);
          }
      }"
      @keydown.escape.window="sidebarOpen = false; tenantSwitcherOpen = false"
      @keydown.window="if ($event.ctrlKey && $event.shiftKey && ($event.key === 'T' || $event.key === 't')) { $event.preventDefault(); tenantSwitcherOpen = !tenantSwitcherOpen; }"
      @resize.window="if (window.innerWidth >= 1024) sidebarOpen = false">

    <!-- Unified Sticky Topbar Wrapper (accent bar + utility strip + main navbar) -->
    <div data-kad-topbar class="sticky top-0 z-40 w-full no-print shrink-0">
    <!-- Unified Signature Country Accent Bar + Top Utility Strip -->
    <div class="w-full h-1 kenya-gradient-border shrink-0" @if(! empty($adminBrand['flag_gradient_css'])) style="background: {{ $adminBrand['flag_gradient_css'] }}" @endif></div>
    @if($isGlobalSuperAdmin && ! $isAdminGlobalView && $activeAdminTenant && (! $activeAdminTenant->is_primary || $adminHostDiffersFromTenant))
        <div class="w-full bg-amber-400 text-slate-950 text-[11px] font-black px-3 md:px-6 lg:px-8 py-1.5 flex flex-wrap items-center justify-between gap-2 border-b border-amber-500">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <span>{{ $activeAdminFlag }} Active Tenant Dashboard: <strong>{{ $activeAdminTenant->name }}</strong> ({{ $activeAdminTenant->country_name }} · <span class="font-mono">{{ $activeAdminTenant->primary_domain }}</span>)</span>
                @if($adminHostDiffersFromTenant)
                    <a href="https://{{ $activeAdminTenant->primary_domain }}/admin/dashboard" target="_blank" rel="noopener" class="px-2 py-0.5 rounded bg-amber-950/15 hover:bg-amber-950/25 text-slate-950 text-[10px] font-bold">Open Live Domain ↗</a>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @if($primaryAdminTenant && $activeAdminTenant->id !== $primaryAdminTenant->id)
                    <a href="/admin/tenants/switch?tenant={{ urlencode($primaryAdminTenant->slug) }}"
                       class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-emerald-800 hover:bg-emerald-900 text-white text-[10px] font-black shadow-xs transition"
                       title="Return directly to {{ $primaryAdminTenant->country_name }} ({{ $primaryAdminTenant->primary_domain }}) Dashboard">
                        <span>{{ $primaryAdminFlag }}</span>
                        <span>Return to {{ $primaryAdminTenant->country_name }} Dashboard</span>
                    </a>
                @endif
                @foreach($switcherTenants->where('id', '!=', $activeAdminTenant->id)->take(6) as $quickFlagT)
                    @if(! $primaryAdminTenant || $quickFlagT->id !== $primaryAdminTenant->id)
                        <a href="/admin/tenants/switch?tenant={{ urlencode($quickFlagT->slug) }}"
                           class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-white/75 hover:bg-white text-slate-900 text-[10px] font-bold border border-amber-600/30 transition"
                           title="Switch to {{ $quickFlagT->country_name }} ({{ $quickFlagT->primary_domain }}) Dashboard">
                            <span>{{ \App\Services\TenantManager::flagEmojiFor($quickFlagT->country_code, $quickFlagT->country?->flag_emoji) }}</span>
                            <span class="hidden sm:inline">{{ strtoupper((string) $quickFlagT->country_code) }}</span>
                        </a>
                    @endif
                @endforeach
                <a href="{{ route('admin.tenants.show', $activeAdminTenant, false) }}" class="px-2 py-0.5 rounded bg-white/50 hover:bg-white text-slate-950 text-[10px] font-bold">Settings</a>
                <form method="POST" action="/admin/tenants/switch" class="inline">
                    @csrf
                    <input type="hidden" name="tenant" value="global">
                    <button type="submit" class="px-2 py-0.5 rounded bg-slate-950 hover:bg-slate-800 text-white text-[10px] font-bold">🌍 Global View</button>
                </form>
            </div>
        </div>
    @endif
    <div class="w-full bg-[#0b1325] text-slate-300 text-xs border-b border-slate-800/80 shrink-0">
        <div class="w-full px-3 md:px-6 lg:px-8 py-1.5 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-3 min-w-0">
                <span class="inline-flex items-center gap-1.5 font-extrabold text-white tracking-tight">
                    <span class="w-2 h-2 rounded-full {{ $isSupportStaff ? 'bg-sky-400' : 'bg-[#dc2626]' }}"></span>
                    <span>{{ $isSupportStaff ? 'Support Staff Portal' : 'Super Admin Console' }}</span>
                </span>
                @if($isSupportStaff)
                    <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/20 text-sky-200 border border-sky-400/30">Clients · Services · Tickets</span>
                @else
                    <span class="hidden md:inline text-slate-600">|</span>
                    <a href="{{ route('admin.system-health.index') }}" class="hidden md:inline-flex items-center gap-1 text-emerald-300 hover:text-white font-semibold transition">
                        <span>🩺 Table Audit &amp; Sync</span>
                    </a>
                    <span class="hidden lg:inline text-slate-600">|</span>
                    <a href="{{ route('admin.remitova.operations') }}" class="hidden lg:inline-flex items-center gap-1 text-amber-300 hover:text-white font-semibold transition">
                        <span>💳 SnapCashPay &amp; Gateways</span>
                    </a>
                    <span class="hidden xl:inline text-slate-600">|</span>
                    <a href="{{ route('admin.settings.ai.hub') }}" class="hidden xl:inline-flex items-center gap-1 text-sky-300 hover:text-white font-semibold transition">
                        <span>🧠 26+ AI Providers</span>
                    </a>
                @endif
            </div>
            <div class="flex items-center gap-3 shrink-0">
                @php
                    $liveSiteHref = ($activeAdminTenant && ! $activeAdminTenant->is_primary && ! empty($activeAdminTenant->primary_domain) && ! $tmSvc->isLocalOrPreviewHost($adminReqHost))
                        ? ('https://'.$activeAdminTenant->primary_domain)
                        : route('home');
                @endphp
                <a href="{{ $liveSiteHref }}" target="_blank" rel="noopener" class="text-emerald-300 hover:text-white font-semibold transition">View Live Site ↗</a>
                <span class="text-slate-600">|</span>
                <a href="{{ route('admin.profile') }}" class="hidden sm:inline font-semibold text-amber-300 hover:text-white transition truncate max-w-[160px]">{{ $adminUser?->name ?? 'Admin' }}</a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="kad-compact text-slate-300 hover:text-red-400 font-semibold transition">Logout</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Unified Sticky White Main Navbar (Matches Public Site partials/header.blade.php) -->
    <header class="w-full bg-white border-b border-slate-200 shadow-sm shrink-0">
        <div class="w-full px-3 md:px-6 lg:px-8 py-2 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <button type="button" @click="sidebarOpen = !sidebarOpen" :aria-expanded="sidebarOpen.toString()" class="lg:hidden kad-tap-icon rounded-lg text-slate-800 hover:bg-slate-100 border border-slate-200" aria-label="Open admin menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <a href="{{ route('admin.dashboard') }}" class="min-w-0 max-w-[140px] sm:max-w-none overflow-hidden inline-flex items-center min-h-[42px]">
                    @include('partials.logo', ['variant' => 'light'])
                </a>
                <span class="hidden md:inline-block h-6 w-px bg-slate-200 mx-1 shrink-0"></span>
                <h1 class="hidden md:block text-sm lg:text-base font-extrabold text-[#0b1325] truncate">@yield('heading', 'Admin Console')</h1>
            </div>

            <div class="flex items-center gap-2 text-xs font-bold shrink-0">
                @if($isGlobalSuperAdmin && $switcherTenants->isNotEmpty())
                    <div class="relative" @click.outside="tenantSwitcherOpen = false">
                        <button type="button" @click="tenantSwitcherOpen = !tenantSwitcherOpen"
                                class="kad-compact inline-flex items-center gap-1.5 min-h-[38px] px-2.5 rounded-lg {{ $isAdminGlobalView ? 'bg-indigo-50 text-indigo-900 border-indigo-200' : 'bg-amber-50 text-slate-900 border-amber-300' }} border font-extrabold hover:opacity-90 transition"
                                title="Select any country flag to jump straight to its Admin Dashboard (Ctrl+Shift+T)">
                            <span class="text-base leading-none">{{ $activeAdminFlag }}</span>
                            <span class="hidden md:inline max-w-[120px] truncate">{{ $isAdminGlobalView ? 'All Tenants' : ($activeAdminTenant?->country_name ?? $activeAdminTenant?->name ?? 'Kenya') }}</span>
                            <span class="text-[10px] text-slate-500">▾</span>
                            <kbd class="hidden 2xl:inline px-1 py-0.5 text-[9px] rounded bg-white border border-slate-300 font-mono">⌃⇧T</kbd>
                        </button>
                        <div x-show="tenantSwitcherOpen" x-cloak class="absolute right-0 mt-1.5 w-80 bg-white border border-slate-200 rounded-2xl shadow-2xl z-50 overflow-hidden text-left">
                            <div class="p-2.5 border-b border-slate-100 bg-slate-50 space-y-2">
                                <div class="flex items-center justify-between text-[10px] font-black uppercase tracking-wider text-slate-500">
                                    <span>Select Flag → Country Dashboard</span>
                                    <span class="font-mono text-slate-400">{{ $switcherTenants->count() }} domains</span>
                                </div>
                                <input type="text" x-model="tenantQuery" placeholder="Filter country, code or domain..." class="w-full text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 font-normal focus:outline-none focus:ring-2 focus:ring-amber-400">
                                {{-- Instant 1-Click Country Flag Strip (each flag returns straight to that country tenant's dashboard) --}}
                                <div x-show="!tenantQuery" class="flex flex-wrap gap-1 pt-0.5 max-h-24 overflow-y-auto">
                                    @foreach($switcherTenants as $flagRow)
                                        @php
                                            $rfEmoji = \App\Services\TenantManager::flagEmojiFor($flagRow->country_code, $flagRow->country?->flag_emoji);
                                            $rfIsCur = ! $isAdminGlobalView && $activeAdminTenant?->id === $flagRow->id;
                                        @endphp
                                        <a href="/admin/tenants/switch?tenant={{ urlencode($flagRow->slug) }}"
                                           class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[11px] font-extrabold transition {{ $rfIsCur ? 'bg-[#0b1325] text-white border-[#0b1325] shadow-xs' : 'bg-white hover:bg-amber-50 hover:border-amber-400 text-slate-800 border-slate-200' }}"
                                           title="Go to {{ $flagRow->country_name }} ({{ $flagRow->primary_domain }}) Admin Dashboard">
                                            <span class="text-sm leading-none">{{ $rfEmoji }}</span>
                                            <span>{{ strtoupper((string) $flagRow->country_code) }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                            <div class="max-h-64 overflow-y-auto divide-y divide-slate-100">
                                <form method="POST" action="/admin/tenants/switch">
                                    @csrf
                                    <input type="hidden" name="tenant" value="global">
                                    <button type="submit" class="w-full px-3 py-2 text-left hover:bg-indigo-50 flex items-center justify-between text-indigo-900 font-black">
                                        <span>🌍 Global View (All Tenants)</span>
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-indigo-100">{{ $switcherTenants->count() }}</span>
                                    </button>
                                </form>
                                @foreach($switcherTenants as $stRow)
                                    @php
                                        $stEmoji = \App\Services\TenantManager::flagEmojiFor($stRow->country_code, $stRow->country?->flag_emoji);
                                        $stActive = ! $isAdminGlobalView && $activeAdminTenant?->id === $stRow->id;
                                    @endphp
                                    <div class="flex items-center justify-between gap-1 hover:bg-slate-50 {{ $stActive ? 'bg-amber-50' : '' }}"
                                         data-search="{{ strtolower($stRow->name.' '.$stRow->country_name.' '.$stRow->country_code.' '.$stRow->primary_domain.' '.$stRow->slug) }}"
                                         x-show="!tenantQuery || $el.dataset.search.includes(tenantQuery.toLowerCase())">
                                        <a href="/admin/tenants/switch?tenant={{ urlencode($stRow->slug) }}"
                                           class="flex-1 min-w-0 px-3 py-2 text-left flex items-center gap-2"
                                           title="Switch to {{ $stRow->country_name }} Dashboard">
                                            <span class="text-lg leading-none shrink-0">{{ $stEmoji }}</span>
                                            <span class="min-w-0 truncate">
                                                <strong class="text-slate-900 block truncate">
                                                    {{ $stRow->name }}
                                                    @if($stRow->is_primary)<span class="ml-1 px-1 py-0.2 rounded bg-slate-900 text-white text-[8.5px] uppercase font-black">Primary</span>@endif
                                                </strong>
                                                <span class="block text-[10px] text-slate-500 font-mono truncate">{{ $stRow->primary_domain }} → dashboard</span>
                                            </span>
                                        </a>
                                        <div class="flex items-center gap-1.5 pr-2.5 shrink-0">
                                            @if(! empty($stRow->primary_domain))
                                                <a href="https://{{ $stRow->primary_domain }}/admin/dashboard" target="_blank" rel="noopener"
                                                   class="px-1.5 py-1 rounded text-[10px] text-slate-400 hover:text-indigo-700 hover:bg-indigo-50 font-bold"
                                                   title="Open live domain https://{{ $stRow->primary_domain }}/admin/dashboard in new tab">↗</a>
                                            @endif
                                            <span class="w-2 h-2 rounded-full {{ $stRow->status === 'active' ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="p-2 border-t border-slate-100 bg-slate-50 flex justify-between gap-1 text-[11px]">
                                <a href="{{ route('admin.tenants.index', [], false) }}" class="px-2 py-1 rounded hover:bg-slate-200 font-bold text-slate-700">Directory</a>
                                <a href="{{ route('admin.tenants.create', [], false) }}" class="px-2.5 py-1 rounded bg-[#dc2626] text-white font-black">+ New Country</a>
                            </div>
                        </div>
                    </div>
                @endif
                <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-kad-search'))" class="kad-compact inline-flex items-center gap-1.5 min-h-[38px] px-3 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition">
                    <span>🔎</span><span class="hidden sm:inline">Search</span>
                    <kbd class="hidden xl:inline px-1.5 py-0.5 text-[10px] rounded bg-white border border-slate-300 font-mono">Ctrl+K</kbd>
                </button>
                <a href="{{ route('admin.users.online') }}" class="hidden sm:inline-flex items-center gap-1.5 min-h-[38px] px-3 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold transition" title="Online Users">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>{{ $adminOnlineCount }} Online</span>
                </a>
                @unless($isSupportStaff)
                    <a href="{{ route('admin.cron.index') }}" class="hidden xl:inline-flex items-center min-h-[38px] px-3 rounded-lg bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-100 transition">⏱️ Cron</a>
                    <a href="{{ route('admin.menus.index') }}" class="hidden xl:inline-flex items-center min-h-[38px] px-3 rounded-lg bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-100 transition">🧭 Menus</a>
                @endunless
                <a href="{{ route('admin.profile') }}" class="inline-flex items-center gap-1.5 min-h-[38px] px-2.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-800 border border-slate-200 transition">
                    @if($adminUser && $adminUser->avatarUrl())
                        <img src="{{ $adminUser->avatarUrl() }}" alt="{{ $adminUser->name }}" class="w-6 h-6 rounded-full object-cover border border-emerald-500">
                    @else
                        <span class="w-6 h-6 rounded-full bg-[#0b1325] text-white text-[10px] font-black flex items-center justify-center">{{ $adminUser?->initials() ?? 'AD' }}</span>
                    @endif
                    <span class="hidden md:inline max-w-[110px] truncate">{{ $adminUser?->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="kad-compact inline-flex items-center min-h-[38px] px-3.5 rounded-lg bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold shadow-sm transition">Logout</button>
                </form>
            </div>
        </div>
    </header>
    </div>

    <!-- Phone: Hidden Slide-in Drawer | PC: Permanently Fixed & Fully-Opened Left Sidebar -->
    <div class="flex flex-grow w-full min-w-0 relative">
        <!-- Mobile Backdrop -->
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm z-[65] lg:hidden no-print"></div>

        <!-- Permanently Open Fixed Enterprise Sidebar on PC (Slide-in drawer on phone) -->
        <aside
            :class="sidebarOpen ? 'is-mobile-open translate-x-0' : '-translate-x-full'"
            class="kad-portal-sidebar kad-portal-sidebar-dark kad-responsive-sidebar kad-responsive-sidebar-fixed fixed top-0 left-0 z-[70] lg:z-30 w-72 lg:w-[16.5rem] xl:w-[17rem] -translate-x-full lg:translate-x-0 bg-[#0b1325] text-slate-100 flex-shrink-0 flex flex-col border-r border-slate-800 h-screen overflow-y-auto shadow-xl transition-transform duration-200 no-print"
            aria-label="Admin Navigation"
        >
            <div class="flex items-center justify-between p-3 border-b border-slate-800 lg:hidden shrink-0 bg-[#080f1e]">
                @include('partials.logo', ['variant' => 'dark'])
                <button type="button" @click="sidebarOpen = false" class="kad-tap-icon rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-100 border border-slate-700" aria-label="Close menu">✕</button>
            </div>

            <div class="px-3.5 py-2.5 flex items-center justify-between text-[11px] text-slate-300 border-b border-slate-800 bg-[#080f1e] shrink-0">
                <span class="uppercase tracking-wider font-extrabold text-amber-300">Admin Modules</span>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="expandAll()" class="kad-compact px-2 py-0.5 rounded bg-slate-800/80 hover:bg-slate-700 text-slate-100 font-bold border border-slate-700/70 transition">All</button>
                    <button type="button" @click="collapseExtra()" class="kad-compact px-2 py-0.5 rounded bg-slate-800/80 hover:bg-slate-700 text-slate-100 font-bold border border-slate-700/70 transition">Top 4</button>
                </div>
            </div>

            {{-- Instant Sidebar Menu & Deep Settings/Tab Tracer --}}
            <div class="px-2.5 pt-2 pb-1.5 bg-[#0a1224] border-b border-slate-800/90 shrink-0 space-y-1.5">
                <div class="relative flex items-center">
                    <span class="absolute left-2.5 text-slate-400 text-[11px] pointer-events-none">🔎</span>
                    <input type="text"
                           x-model="sidebarQuery"
                           placeholder="Find any setting, tab, code..."
                           aria-label="Filter admin menu and trace settings"
                           class="w-full pl-7 pr-6 py-1.5 rounded-lg bg-[#111c33] border border-slate-700/90 text-[11.5px] text-white placeholder-slate-400 focus:outline-none focus:border-amber-400 focus:ring-1 focus:ring-amber-400">
                    <button type="button" x-show="sidebarQuery.length > 0" x-cloak @click="sidebarQuery = ''" class="absolute right-2 text-slate-400 hover:text-white text-[11px] font-bold" aria-label="Clear filter">✕</button>
                </div>
                <template x-if="sidebarQuery.trim().length >= 2">
                    <div class="rounded-lg bg-[#0d172c] border border-amber-400/40 overflow-hidden shadow-lg max-h-60 overflow-y-auto divide-y divide-slate-800">
                        <div class="px-2.5 py-1 bg-amber-400/15 text-amber-200 text-[9.5px] font-black uppercase tracking-wider flex items-center justify-between">
                            <span>Settings &amp; Tab Matches</span>
                            <button type="button" @click="window.dispatchEvent(new CustomEvent('open-kad-search', { detail: { q: sidebarQuery } }))" class="underline hover:text-white">Full Search ↗</button>
                        </div>
                        <template x-if="sidebarTraceHits().length === 0">
                            <div class="px-2.5 py-2 text-[11px] text-slate-400">
                                No catalog tab match — <button type="button" @click="window.dispatchEvent(new CustomEvent('open-kad-search', { detail: { q: sidebarQuery } }))" class="text-amber-300 underline font-bold">search DB keys &amp; records</button>
                            </div>
                        </template>
                        <template x-for="(hit, hIdx) in sidebarTraceHits()" :key="hIdx">
                            <a :href="hit.url" @click="sidebarOpen = false" class="block px-2.5 py-1.5 hover:bg-slate-800/90 transition">
                                <div class="flex items-center justify-between gap-1.5">
                                    <span class="text-[11px] font-bold text-white truncate" x-text="hit.icon + ' ' + hit.title"></span>
                                    <span class="text-[8.5px] font-black uppercase px-1 py-0.5 rounded bg-slate-800 text-amber-300 border border-slate-700 shrink-0" x-text="hit.badge"></span>
                                </div>
                                <div class="text-[9.5px] text-slate-400 truncate mt-0.5" x-text="hit.path"></div>
                            </a>
                        </template>
                    </div>
                </template>
            </div>

            <nav class="p-2.5 space-y-2 text-xs font-semibold flex-grow">
                @foreach($adminNav as $group => $items)
                    @php
                        $idx = $loop->index;
                        $groupHasActive = false;
                        $groupSearchTokens = strtolower($group);
                        foreach ($items as [$rn, $mp, $lb]) {
                            if (request()->routeIs($mp)) { $groupHasActive = true; }
                            $groupSearchTokens .= ' '.strtolower($lb.' '.$rn);
                        }
                    @endphp
                    <div data-group-search="{{ $groupSearchTokens }}"
                         x-show="!sidebarQuery.trim() || $el.dataset.groupSearch.includes(sidebarQuery.trim().toLowerCase())"
                         class="rounded-xl border transition {{ $groupHasActive ? 'border-red-500/60 bg-[#141f38]' : 'border-slate-700/70 bg-[#111c33]' }} overflow-hidden shadow-sm">
                        <button type="button"
                                @click="toggleGroup({{ $idx }})"
                                :aria-expanded="(!!openGroups[{{ $idx }}] || sidebarQuery.trim().length > 0).toString()"
                                class="kad-compact w-full px-3 py-2 flex items-center justify-between gap-2 text-left text-[10.5px] font-extrabold uppercase tracking-wider transition {{ $groupHasActive ? 'text-amber-300 bg-red-600/15' : ($idx < 4 ? 'text-white hover:bg-slate-800/80' : 'text-slate-300 hover:text-white hover:bg-slate-800/80') }}">
                            <span class="truncate">{{ $group }}</span>
                            <span class="flex items-center gap-1.5 shrink-0">
                                <span class="text-[9.5px] font-bold px-1.5 py-0.5 rounded-full {{ $groupHasActive ? 'bg-[#dc2626] text-white' : 'bg-[#0b1325] text-slate-300 border border-slate-700' }}">{{ count($items) }}</span>
                                <svg class="w-3.5 h-3.5 text-slate-300 transition-transform duration-150" :class="(openGroups[{{ $idx }}] || sidebarQuery.trim().length > 0) ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </span>
                        </button>
                        <div x-show="!!openGroups[{{ $idx }}] || sidebarQuery.trim().length > 0" x-cloak class="px-1.5 pb-1.5 pt-1 space-y-0.5 bg-[#0e172c]/90 border-t border-slate-800/80">
                            @foreach($items as [$routeName, $matchPattern, $label])
                                @if(\Illuminate\Support\Facades\Route::has($routeName))
                                    <a href="{{ route($routeName, [], false) }}" @click="sidebarOpen = false"
                                       data-item-search="{{ strtolower($label.' '.$routeName.' '.$group) }}"
                                       x-show="!sidebarQuery.trim() || $el.dataset.itemSearch.includes(sidebarQuery.trim().toLowerCase())"
                                       class="flex items-center min-h-[35px] px-2.5 py-1.5 rounded-lg transition text-[12.5px] font-semibold {{ request()->routeIs($matchPattern) ? 'bg-[#dc2626] text-white shadow-sm font-bold' : 'text-slate-200 hover:bg-slate-800 hover:text-white' }}">
                                        <span class="truncate">{{ $label }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <!-- Admin Profile Card & Prominent Logout -->
            <div class="p-3 border-t border-slate-800 bg-[#080f1e] text-xs shrink-0 space-y-2">
                <a href="{{ route('admin.profile') }}" class="flex items-center gap-2.5 group rounded-xl p-2 bg-[#111c33] border border-slate-700/80 hover:border-amber-400/60 shadow-sm transition">
                    @if($adminUser && $adminUser->avatarUrl())
                        <img src="{{ $adminUser->avatarUrl() }}" alt="{{ $adminUser->name }}" class="w-9 h-9 rounded-full object-cover border-2 border-emerald-400 shrink-0">
                    @else
                        <span class="w-9 h-9 rounded-full bg-[#dc2626] text-white font-black text-xs flex items-center justify-center border-2 border-emerald-400 shrink-0">{{ $adminUser?->initials() ?? 'AD' }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="font-extrabold text-white truncate group-hover:text-amber-300">{{ $adminUser?->name ?? 'Admin' }}</p>
                        <p class="text-[10.5px] text-slate-300 truncate">Edit Profile &amp; Photo →</p>
                    </div>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full py-2 px-3 rounded-xl bg-red-600/20 hover:bg-[#dc2626] text-red-200 hover:text-white border border-red-500/40 font-extrabold text-xs transition flex items-center justify-center gap-1.5">
                        <span>🚪</span><span>Logout Admin</span>
                    </button>
                </form>
            </div>
        </aside>

        <!-- Full-Width Crisp Slate-50 Main Workspace -->
        <main class="kad-portal-main kad-responsive-main-fixed p-4 md:p-6 lg:p-8 flex-grow w-full min-w-0">
            <div class="md:hidden mb-4">
                <h1 class="text-lg font-black text-[#0b1325]">@yield('heading', 'Admin Console')</h1>
            </div>

            @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'status' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'error' => 'bg-red-50 border-red-200 text-red-800', 'warning' => 'bg-amber-50 border-amber-200 text-amber-900', 'info' => 'bg-sky-50 border-sky-200 text-sky-900'] as $k => $cls)
                @if(session($k))
                    <div class="mb-5 {{ $cls }} border px-4 py-3 rounded-xl text-sm font-semibold shadow-sm">{{ session($k) }}</div>
                @endif
            @endforeach

            @if($errors->any())
                <div class="mb-5 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm shadow-sm">
                    <ul class="list-disc pl-5 space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    {{-- Admin Global Ctrl+K / Cmd+K Instant Deep Settings & Cross-Entity Search Modal --}}
    <script>
        window.__REMITOVA_ADMIN_SEARCH_INDEX = @json($adminQuickSearchIndex);
        // Preserve the former global for any cached admin extension during the transition.
        window.__KAD_ADMIN_SEARCH_INDEX = window.__REMITOVA_ADMIN_SEARCH_INDEX;
    </script>
    <div x-data="{
            open: false,
            q: '',
            tab: 'all',
            activeIdx: 0,
            loading: false,
            results: [],
            quickJump(term) {
                this.q = term;
                this.activeIdx = 0;
                this.runInstant();
                this.run();
                this.$nextTick(() => this.$refs.sinp.focus());
            },
            filteredResults() {
                if (this.tab === 'settings') return this.results.filter(r => r.kind === 'setting');
                if (this.tab === 'records') return this.results.filter(r => r.kind !== 'setting');
                return this.results;
            },
            settingsCount() { return this.results.filter(r => r.kind === 'setting').length; },
            recordsCount() { return this.results.filter(r => r.kind !== 'setting').length; },
            runInstant() {
                const raw = (this.q || '').trim().toLowerCase();
                if (raw.length < 2) { this.results = []; this.activeIdx = 0; return; }
                const norm = raw.replace(/[^a-z0-9\s._-]+/g, ' ').trim();
                const toks = norm.split(/[\s,\/›>]+/).filter(t => t.length >= 2);
                if (!toks.length) return;
                const idx = window.__REMITOVA_ADMIN_SEARCH_INDEX || [];
                const local = [];
                for (let i = 0; i < idx.length; i++) {
                    const it = idx[i];
                    const tL = it.title.toLowerCase();
                    const pL = it.path.toLowerCase();
                    const kL = (it.keywords || '').toLowerCase();
                    let score = 0, matched = 0;
                    if (tL.includes(raw) || (norm && tL.includes(norm))) score += 95;
                    else if (pL.includes(raw) || (norm && pL.includes(norm))) score += 60;
                    else if (kL.includes(raw) || (norm && kL.includes(norm))) score += 50;
                    for (let j = 0; j < toks.length; j++) {
                        const tk = toks[j];
                        if (tL.includes(tk)) { score += 32; matched++; }
                        else if (pL.includes(tk)) { score += 18; matched++; }
                        else if (kL.includes(tk)) { score += 14; matched++; }
                    }
                    if (toks.length >= 2 && matched < toks.length) continue;
                    if (score > 0 && matched > 0) {
                        local.push({
                            group: it.badge === 'Module' ? 'Admin Modules' : 'Settings & Tabs',
                            kind: 'setting',
                            badge: it.badge,
                            breadcrumb: it.path,
                            icon: it.icon,
                            title: it.title,
                            subtitle: it.path,
                            url: it.url,
                            _score: score
                        });
                    }
                }
                local.sort((a, b) => b._score - a._score);
                if (local.length > 0 && this.results.length === 0) {
                    this.results = local.slice(0, 14);
                }
            },
            async run() {
                const term = (this.q || '').trim();
                if (term.length < 2) { this.results = []; this.activeIdx = 0; return; }
                this.loading = true;
                try {
                    const r = await fetch('{{ route('admin.global-search', [], false) }}?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                    const d = await r.json();
                    if ((this.q || '').trim() === term) {
                        this.results = d.results || [];
                        this.activeIdx = 0;
                    }
                } catch (e) {
                    this.runInstant();
                }
                this.loading = false;
            },
            openSelected() {
                const list = this.filteredResults();
                if (list.length > 0 && list[this.activeIdx] && list[this.activeIdx].url) {
                    window.location.href = list[this.activeIdx].url;
                }
            }
         }"
         @keydown.window="if (($event.ctrlKey || $event.metaKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); open = true; $nextTick(() => $refs.sinp.focus()); } if ($event.key === 'Escape') open = false;"
         @open-kad-search.window="open = true; if ($event.detail && $event.detail.q) { q = $event.detail.q; runInstant(); run(); } $nextTick(() => $refs.sinp.focus())"
         x-show="open" x-cloak
         class="fixed inset-0 z-[120] bg-slate-950/75 backdrop-blur-sm flex items-start justify-center pt-12 sm:pt-16 px-3 sm:px-4">
        <div @click.outside="open = false" class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl overflow-hidden">
            <div class="p-3.5 border-b border-slate-200 flex items-center gap-2">
                <span class="text-slate-400 text-base">🔎</span>
                <input x-ref="sinp"
                       x-model="q"
                       @input="runInstant()"
                       @input.debounce.200ms="run()"
                       @keydown.arrow-down.prevent="activeIdx = Math.min(activeIdx + 1, Math.max(0, filteredResults().length - 1))"
                       @keydown.arrow-up.prevent="activeIdx = Math.max(activeIdx - 1, 0)"
                       @keydown.enter.prevent="openSelected()"
                       type="text"
                       placeholder="Search ANY setting tab, header/footer code, DB key, flag, tenant, client, service, invoice..."
                       class="flex-1 text-sm outline-none border-0 focus:ring-0">
                <button type="button" x-show="q.length > 0" x-cloak @click="q = ''; results = []; $refs.sinp.focus()" class="kad-compact text-[11px] px-2 py-1 rounded bg-slate-100 text-slate-600 font-bold hover:bg-slate-200">Clear</button>
                <button type="button" @click="open = false" class="kad-compact text-xs px-2.5 py-1 rounded bg-slate-100 text-slate-600 font-bold">ESC</button>
            </div>

            {{-- Filter Chips when searching --}}
            <div x-show="q.trim().length >= 2 && results.length > 0" x-cloak class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="tab = 'all'; activeIdx = 0" :class="tab === 'all' ? 'bg-[#0b1325] text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'" class="px-2.5 py-1 rounded-full font-bold transition">
                        All (<span x-text="results.length"></span>)
                    </button>
                    <button type="button" @click="tab = 'settings'; activeIdx = 0" :class="tab === 'settings' ? 'bg-[#dc2626] text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'" class="px-2.5 py-1 rounded-full font-bold transition">
                        ⚙️ Settings &amp; Tabs (<span x-text="settingsCount()"></span>)
                    </button>
                    <button type="button" @click="tab = 'records'; activeIdx = 0" :class="tab === 'records' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'" class="px-2.5 py-1 rounded-full font-bold transition">
                        🗂️ Records (<span x-text="recordsCount()"></span>)
                    </button>
                </div>
                <span class="hidden sm:inline text-[10px] text-slate-400 font-mono">↑↓ navigate · Enter open</span>
            </div>

            {{-- Quick Jump Suggestions before typing --}}
            <div x-show="q.trim().length < 2" class="p-4 space-y-3 text-xs bg-slate-50/60">
                <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Popular Settings &amp; Quick Traces</div>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="quickJump('custom code header footer')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-sky-50 border border-slate-200 hover:border-sky-300 font-bold text-slate-800">🧩 Header &amp; Footer Code</button>
                    <button type="button" @click="quickJump('mpesa b2c')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 font-bold text-slate-800">📲 M-Pesa B2C v3</button>
                    <button type="button" @click="quickJump('snapcashpay')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 font-bold text-slate-800">⚡ SnapCashPay</button>
                    <button type="button" @click="quickJump('auto payout wht')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-amber-50 border border-slate-200 hover:border-amber-300 font-bold text-slate-800">📅 Auto-Payout &amp; WHT</button>
                    <button type="button" @click="quickJump('smtp')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 font-bold text-slate-800">📧 Email SMTP</button>
                    <button type="button" @click="quickJump('captcha')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-rose-50 border border-slate-200 hover:border-rose-300 font-bold text-slate-800">🔑 CAPTCHA &amp; 2FA</button>
                    <button type="button" @click="quickJump('robots.txt')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 font-bold text-slate-800">🤖 robots.txt &amp; SEO</button>
                    <button type="button" @click="quickJump('footer links')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 font-bold text-slate-800">📐 4×2 Footer Links</button>
                    <button type="button" @click="quickJump('sold ribbon')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 font-bold text-slate-800">🏷️ SOLD Ribbon</button>
                    <button type="button" @click="quickJump('watermark')" class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 font-bold text-slate-800">✨ Image Watermark</button>
                </div>
                <p class="text-[11px] text-slate-500">Traces every sidebar group, dedicated console, inline DB settings tab, database key, feature flag, code snippet, gateway, AI model, country tenant, user, service, and transaction.</p>
            </div>

            <div x-show="q.trim().length >= 2" x-cloak class="max-h-[26rem] overflow-y-auto divide-y divide-slate-100 text-xs">
                <template x-if="loading && filteredResults().length === 0"><div class="p-5 text-center text-slate-500">Tracing settings tabs, DB keys &amp; records...</div></template>
                <template x-if="!loading && filteredResults().length === 0"><div class="p-6 text-center text-slate-500">No matches found for "<span class="font-bold text-slate-800" x-text="q"></span>". Try shorter keywords (e.g. <code>head</code>, <code>footer</code>, <code>pixel</code>, <code>smtp</code>, <code>b2c</code>).</div></template>
                <template x-for="(item, idx) in filteredResults()" :key="idx">
                    <a :href="item.url"
                       @mouseenter="activeIdx = idx"
                       :class="idx === activeIdx ? 'bg-amber-50/90' : 'hover:bg-slate-50'"
                       class="flex items-center justify-between gap-3 px-4 py-2.5 transition">
                        <div class="flex items-start gap-3 min-w-0">
                            <span class="text-base leading-none mt-0.5 shrink-0" x-text="item.icon"></span>
                            <div class="min-w-0">
                                <div class="font-extrabold text-[#0b1325] truncate" x-text="item.title"></div>
                                <div class="text-[10.5px] truncate mt-0.5"
                                     :class="item.kind === 'setting' ? 'text-indigo-700 font-semibold' : 'text-slate-500'"
                                     x-text="item.breadcrumb || item.subtitle"></div>
                                <div x-show="item.breadcrumb && item.subtitle && item.subtitle !== item.breadcrumb"
                                     class="text-[10px] text-slate-400 font-mono truncate"
                                     x-text="item.subtitle.replace(item.breadcrumb, '').replace(/^\s*·\s*/, '')"></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            <span x-show="item.badge"
                                  :class="item.kind === 'setting' ? 'bg-amber-100 text-amber-900 border border-amber-200' : 'bg-slate-100 text-slate-600'"
                                  class="px-2 py-0.5 rounded text-[9.5px] font-black uppercase"
                                  x-text="item.badge || item.group"></span>
                            <span x-show="!item.badge" class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold" x-text="item.group"></span>
                        </div>
                    </a>
                </template>
            </div>
        </div>
    </div>

    <script>
        (function () {
            function syncTopbar() {
                var bar = document.querySelector('[data-kad-topbar]');
                if (bar) {
                    document.documentElement.style.setProperty('--kad-topbar-h', bar.offsetHeight + 'px');
                }
            }
            syncTopbar();
            window.addEventListener('resize', syncTopbar);
            window.addEventListener('load', syncTopbar);
            if (typeof ResizeObserver !== 'undefined') {
                var bar = document.querySelector('[data-kad-topbar]');
                if (bar) { new ResizeObserver(syncTopbar).observe(bar); }
            }

            // Deep-link auto-scroll & brief amber pulse for #anchors or ?hl=Setting+Name from Admin Search
            window.addEventListener('load', function () {
                try {
                    var target = null;
                    if (window.location.hash && window.location.hash.length > 1) {
                        target = document.getElementById(decodeURIComponent(window.location.hash.slice(1)));
                    }
                    var params = new URLSearchParams(window.location.search);
                    var hl = (params.get('hl') || '').trim().toLowerCase();
                    if (!target && hl.length >= 2) {
                        var main = document.querySelector('main');
                        if (main) {
                            var nodes = main.querySelectorAll('h1,h2,h3,h4,label,strong,td,th,summary,legend');
                            for (var i = 0; i < nodes.length; i++) {
                                var txt = (nodes[i].textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
                                if (txt.includes(hl)) {
                                    target = nodes[i].closest('form, section, tr, .rounded-2xl, .rounded-xl') || nodes[i];
                                    break;
                                }
                            }
                        }
                    }
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        var prevOutline = target.style.outline;
                        var prevOutlineOffset = target.style.outlineOffset;
                        var prevTransition = target.style.transition;
                        target.style.transition = 'outline-color 0.4s ease, box-shadow 0.4s ease';
                        target.style.outline = '3px solid #f59e0b';
                        target.style.outlineOffset = '3px';
                        setTimeout(function () {
                            target.style.outline = prevOutline;
                            target.style.outlineOffset = prevOutlineOffset;
                            target.style.transition = prevTransition;
                        }, 2800);
                    }
                } catch (e) {}
            });
        })();
    </script>
    <script defer src="/js/kad-charts.js"></script>
    <script defer src="/js/kad-security-ux.js"></script>
    <script defer src="/js/kad-ux-kit.js"></script>
    <script defer src="/js/kad-image-upload.js"></script>
    <script defer src="/js/remitova-autosave.js"></script>
    @include('partials.tinymce')
    @stack('scripts')
</body>
</html>
