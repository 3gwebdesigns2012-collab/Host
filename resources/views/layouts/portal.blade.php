{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'My Portal') — {{ \App\Support\BrandingConfig::site()['trade_name'] }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.theme-head')
    @php
        $portalSeoCfg = null;
        $portalInjectCustomCode = false;
        try {
            $pBypass = request()->boolean('no_custom_code') && auth()->check() && method_exists(auth()->user(), 'isAdmin') && auth()->user()->isAdmin();
            if (! $pBypass) {
                $pTid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
                $pCcFlags = \Illuminate\Support\Facades\Cache::remember("tenant:{$pTid}:custom_code_flags_v1", 300, static function () use ($pTid) {
                    if (! \Illuminate\Support\Facades\Schema::hasTable('tenant_settings')) {
                        return ['enabled' => true, 'inject_in_portals' => false];
                    }
                    $rows = \App\Models\TenantSetting::query()
                        ->where('tenant_id', $pTid)
                        ->where('group', 'custom_code')
                        ->whereIn('key', ['enabled', 'inject_in_portals'])
                        ->pluck('value', 'key');

                    return [
                        'enabled' => $rows->has('enabled') ? filter_var($rows->get('enabled'), FILTER_VALIDATE_BOOLEAN) : true,
                        'inject_in_portals' => $rows->has('inject_in_portals') ? filter_var($rows->get('inject_in_portals'), FILTER_VALIDATE_BOOLEAN) : false,
                    ];
                });
                $portalInjectCustomCode = (bool) (($pCcFlags['enabled'] ?? true) && ($pCcFlags['inject_in_portals'] ?? false));
                if ($portalInjectCustomCode && \Illuminate\Support\Facades\Schema::hasTable('tenant_seo_configs')) {
                    $portalSeoCfg = \Illuminate\Support\Facades\Cache::remember("tenant:{$pTid}:seo_cfg_v1", 300, static fn () => \App\Models\TenantSeoConfig::query()->where('tenant_id', $pTid)->first());
                }
            }
        } catch (\Throwable) {}
    @endphp
    @if($portalInjectCustomCode && ! empty($portalSeoCfg?->custom_head_code))
        {!! $portalSeoCfg->custom_head_code !!}
    @endif
    @stack('styles')
</head>
@php
    $pUser = auth()->user();
    $portalMode = 'account';
    $profileRoute = 'account.profile';
    $portalBadgeLabel = 'Remitova Client Workspace';
    $portalDotColor = 'bg-emerald-400';
    $whmcsBillingNav = config('whmcs.sso_entry') !== '' ? [
        ['account.whmcs', 'account.whmcs', '💳 Hosting & domains billing'],
    ] : [];
    $portalGroups = [
        'Workspace' => [
            ['remitova.dashboard', 'remitova.dashboard', '📊 Overview'],
            ['remitova.portal.services', 'remitova.portal.services', '🧩 Services catalog'],
            ['remitova.portal.packages', 'remitova.portal.packages', '📦 Packages'],
            ['remitova.portal.projects', 'remitova.portal.projects', '📝 Project briefs'],
        ],
        'Manage services' => [
            ['remitova.portal.hosting', 'remitova.portal.hosting', '☁️ Hosting & services'],
            ['remitova.portal.domains', 'remitova.portal.domains', '🌐 Domains'],
            ['remitova.portal.orders', 'remitova.portal.orders', '🛒 Orders'],
            ['remitova.portal.billing', 'remitova.portal.billing', '💳 Billing'],
            ['remitova.portal.invoices', 'remitova.portal.invoices', '🧾 Invoices'],
        ],
        'Growth & support' => [
            ['remitova.portal.seo', 'remitova.portal.seo', '📈 SEO insights'],
            ['remitova.portal.smm', 'remitova.portal.smm', '📣 Social growth'],
            ['remitova.portal.monitoring', 'remitova.portal.monitoring', '⏱️ Uptime monitoring'],
            ['remitova.portal.ai', 'remitova.portal.ai', '✨ AI workspace'],
            ['remitova.portal.support', 'remitova.portal.support', '🎧 Support'],
        ],
        'Account' => array_merge([
            ['account.profile', 'account.profile*', '👤 Profile & contact details'],
            ['account.security', 'account.security*', '🔐 Password & security'],
            ['account.privacy.dsar', 'account.privacy.*', '🛡️ Privacy & data requests'],
            ['affiliate.hub', 'affiliate.*', '🤝 Affiliate center'],
        ], $whmcsBillingNav),
    ];
    $openMap = [0 => true, 1 => true, 2 => true, 3 => true];
@endphp
<body class="kad-portal-shell bg-slate-50 text-slate-800 antialiased min-h-screen w-full flex flex-col"
      x-data="{
          sidebarOpen: false,
          desktopSidebar: true,
          openGroups: {{ json_encode($openMap) }},
          toggleGroup(i) { this.openGroups[i] = !this.openGroups[i]; }
      }"
      @keydown.escape.window="sidebarOpen = false"
      @resize.window="if (window.innerWidth >= 1024) sidebarOpen = false">
    @if($portalInjectCustomCode && ! empty($portalSeoCfg?->custom_body_start_code))
        {!! $portalSeoCfg->custom_body_start_code !!}
    @endif

    <!-- Unified Sticky Topbar Wrapper (accent bar + utility strip + main navbar) -->
    <div data-kad-topbar class="sticky top-0 z-40 w-full no-print shrink-0">
    <!-- Unified Signature Kenya Accent Bar + Top Utility Strip (Matches Public Site Header) -->
    <div class="w-full h-1 kenya-gradient-border shrink-0"></div>
    <div class="w-full bg-[#0b1325] text-slate-300 text-xs border-b border-slate-800/80 shrink-0">
        <div class="w-full px-3 md:px-6 lg:px-8 py-1.5 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-3 min-w-0">
                <span class="inline-flex items-center gap-1.5 font-extrabold text-white tracking-tight">
                    <span class="w-2 h-2 rounded-full {{ $portalDotColor }}"></span>
                    <span>{{ $portalBadgeLabel }}</span>
                </span>
                @if($pUser && $pUser->isAdmin())
                    <span class="text-slate-600">|</span>
                    <a href="{{ route('admin.dashboard') }}" class="text-amber-300 hover:text-white font-semibold transition">← Super Admin Console</a>
                @endif
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ route('home') }}" class="hover:text-white font-semibold transition">Home</a>
                <span class="text-slate-600">|</span>
                <a href="{{ route('remitova.portal.services') }}" class="hover:text-white font-semibold transition">Explore Services</a>
                <span class="text-slate-600 hidden sm:inline">|</span>
                <a href="{{ route($profileRoute) }}" class="hidden sm:inline font-semibold text-amber-300 hover:text-white transition truncate max-w-[160px]">{{ $pUser?->name ?? 'User' }}</a>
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
                <button type="button" @click="sidebarOpen = !sidebarOpen" :aria-expanded="sidebarOpen.toString()" class="lg:hidden kad-tap-icon rounded-lg text-slate-800 hover:bg-slate-100 border border-slate-200" aria-label="Open menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <a href="{{ route('home') }}" class="shrink-0 inline-flex items-center min-h-[42px]">
                    @include('partials.logo', ['variant' => 'light'])
                </a>
                <span class="hidden md:inline-block h-6 w-px bg-slate-200 mx-1 shrink-0"></span>
                <h1 class="hidden md:block text-sm lg:text-base font-extrabold text-[#0b1325] truncate">@yield('heading', 'Client Workspace')</h1>
            </div>

            <div class="flex items-center gap-2 text-xs font-bold shrink-0">
                <a href="{{ route('remitova.portal.services') }}" class="hidden sm:inline-flex items-center min-h-[38px] px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition">Explore Services</a>
                <a href="{{ route('remitova.portal.projects') }}" class="hidden md:inline-flex items-center min-h-[38px] px-3.5 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold transition">+ Start Project</a>
                <a href="{{ route($profileRoute) }}" class="inline-flex items-center gap-1.5 min-h-[38px] px-2.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-800 border border-slate-200 transition">
                    @if($pUser && $pUser->avatarUrl())
                        <img src="{{ $pUser->avatarUrl() }}" alt="{{ $pUser->name }}" class="w-6 h-6 rounded-full object-cover border border-emerald-500">
                    @else
                        <span class="w-6 h-6 rounded-full bg-[#dc2626] text-white text-[10px] font-black flex items-center justify-center">{{ $pUser?->initials() ?? 'U' }}</span>
                    @endif
                    <span class="hidden sm:inline">Profile</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="kad-compact inline-flex items-center min-h-[38px] px-3.5 rounded-lg bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold shadow-sm transition">Logout</button>
                </form>
            </div>
        </div>
    </header>
    </div>

    <!-- Phone: Hidden Slide-in Drawer | PC: Permanently Fixed & Always-Open Left Sidebar -->
    <div class="flex flex-grow w-full min-w-0 relative">
        <!-- Mobile Backdrop -->
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm z-[65] lg:hidden no-print"></div>

        <aside
            :class="sidebarOpen ? 'is-mobile-open translate-x-0' : '-translate-x-full'"
            class="kad-portal-sidebar kad-portal-sidebar-dark kad-responsive-sidebar kad-responsive-sidebar-fixed fixed top-0 left-0 z-[70] lg:z-30 w-72 lg:w-[16.5rem] xl:w-[17rem] -translate-x-full lg:translate-x-0 bg-[#0b1325] text-slate-100 flex-shrink-0 flex flex-col border-r border-slate-800 h-screen overflow-y-auto shadow-xl transition-transform duration-200 no-print"
            aria-label="Portal Navigation"
        >
            <div class="flex items-center justify-between p-3 border-b border-slate-800 lg:hidden shrink-0 bg-[#080f1e]">
                @include('partials.logo', ['variant' => 'dark'])
                <button type="button" @click="sidebarOpen = false" class="kad-tap-icon rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-100 border border-slate-700" aria-label="Close portal menu">✕</button>
            </div>

            <!-- Profile Header Card -->
            <a href="{{ route($profileRoute) }}" class="m-2.5 p-2.5 rounded-xl bg-[#111c33] border border-slate-700/80 flex items-center gap-2.5 hover:border-amber-400/60 shadow-sm transition shrink-0">
                @if($pUser && $pUser->avatarUrl())
                    <img src="{{ $pUser->avatarUrl() }}" alt="{{ $pUser->name }}" class="w-10 h-10 rounded-full object-cover border-2 border-emerald-400 shrink-0">
                @else
                    <span class="w-10 h-10 rounded-full bg-[#dc2626] text-white font-black text-xs flex items-center justify-center border-2 border-emerald-400 shrink-0">{{ $pUser?->initials() ?? 'U' }}</span>
                @endif
                <div class="min-w-0">
                    <p class="font-extrabold text-white text-xs truncate">{{ $pUser?->organization_name ?: ($pUser?->name ?? 'Client') }}</p>
                    <p class="text-[10.5px] text-emerald-400 font-semibold truncate">● Online · Edit Profile &amp; Photo</p>
                </div>
            </a>

            <nav class="px-2.5 pb-3 space-y-2 text-xs font-semibold flex-grow">
                @foreach($portalGroups as $group => $items)
                    @php
                        $gIdx = $loop->index;
                        $groupHasActive = false;
                        foreach ($items as [$rn, $mp, $lb]) {
                            if (request()->routeIs($mp)) { $groupHasActive = true; break; }
                        }
                    @endphp
                    <div class="rounded-xl border transition {{ $groupHasActive ? 'border-red-500/60 bg-[#141f38]' : 'border-slate-700/70 bg-[#111c33]' }} overflow-hidden shadow-sm">
                        <button type="button" @click="toggleGroup({{ $gIdx }})" class="kad-compact w-full px-3 py-2 flex items-center justify-between text-[10.5px] font-extrabold uppercase tracking-wider {{ $groupHasActive ? 'text-amber-300 bg-red-600/15' : 'text-white hover:bg-slate-800/80' }}">
                            <span class="truncate">{{ $group }}</span>
                            <svg class="w-3.5 h-3.5 text-slate-300 transition-transform" :class="openGroups[{{ $gIdx }}] ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="!!openGroups[{{ $gIdx }}]" x-cloak class="px-1.5 pb-1.5 pt-1 space-y-0.5 bg-[#0e172c]/90 border-t border-slate-800/80">
                            @foreach($items as [$rName, $mPat, $lbl])
                                @if(\Illuminate\Support\Facades\Route::has($rName))
                                    <a href="{{ route($rName) }}" @click="sidebarOpen = false"
                                       class="flex items-center min-h-[35px] px-2.5 py-1.5 rounded-lg transition text-[12.5px] font-semibold {{ request()->routeIs($mPat) ? 'bg-[#dc2626] text-white shadow-sm font-bold' : 'text-slate-200 hover:bg-slate-800 hover:text-white' }}">
                                        <span class="truncate">{{ $lbl }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="p-3 border-t border-slate-800 bg-[#080f1e] text-xs shrink-0 space-y-2">
                @if($pUser && $pUser->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="block text-center py-2 px-3 rounded-xl bg-slate-800 text-amber-300 hover:bg-slate-700 hover:text-white border border-slate-700 font-bold text-xs transition">← Back to Admin Console</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full py-2 px-3 rounded-xl bg-red-600/20 hover:bg-[#dc2626] text-red-200 hover:text-white border border-red-500/40 font-extrabold text-xs transition">🚪 Logout</button>
                </form>
            </div>
        </aside>

        <!-- Main Right Workspace -->
        <main class="kad-portal-main kad-responsive-main-fixed p-4 md:p-6 lg:p-8 flex-grow w-full min-w-0">
            <div class="md:hidden mb-4">
                <h1 class="text-lg font-black text-[#0b1325]">@yield('heading', 'Client Workspace')</h1>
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
        })();
    </script>
    <script defer src="/js/kad-charts.js"></script>
    <script defer src="/js/kad-security-ux.js"></script>
    <script defer src="/js/kad-ux-kit.js"></script>
    <script defer src="/js/kad-image-upload.js"></script>
    <script defer src="/js/remitova-autosave.js"></script>
    @if($portalInjectCustomCode && ! empty($portalSeoCfg?->custom_body_end_code))
        {!! $portalSeoCfg->custom_body_end_code !!}
    @endif
    @include('partials.tinymce')
    @stack('scripts')
</body>
</html>
