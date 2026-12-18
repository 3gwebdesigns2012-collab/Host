{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Multi-Country Tenants & Global Network')
@section('content')
<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-[11px] font-black uppercase tracking-wider text-red-600">Parts 51–61 · White-Label Network</div>
            <h1 class="text-2xl font-black text-slate-900">🌍 Multi-Tenant Global Command Center</h1>
            <p class="text-slate-500 mt-0.5">Manage regional Remitova workspaces with isolated client data, service catalogues, SEO, branding, currencies and payment gateways.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.tenants.index', ['trashed' => $showTrashed ? 0 : 1]) }}" class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 font-extrabold hover:bg-slate-50">
                {{ $showTrashed ? '← Active Directory' : '🗑 Trash ('.$stats['trashed_tenants'].')' }}
            </a>
            <a href="{{ route('admin.tenants.create') }}" class="px-4 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-black shadow-sm">
                + Launch New Country Tenant (13-Step Wizard)
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-900 px-4 py-3 rounded-xl font-bold">{{ session('error') }}</div>
    @endif

    {{-- Global Aggregate KPI Strip --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Active Tenants</div>
            <div class="text-2xl font-black text-emerald-700 mt-1">{{ $stats['active_tenants'] }} <span class="text-xs font-bold text-slate-400">/ {{ $stats['total_tenants'] }}</span></div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Countries Ready</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $stats['total_countries'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Users</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ number_format($stats['total_users']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Orders</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ number_format($stats['total_orders']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Global Rev (USD)</div>
            <div class="text-2xl font-black text-[#0b1325] mt-1">${{ number_format($stats['total_revenue_usd'], 0) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Open Tickets</div>
            <div class="text-2xl font-black {{ $stats['open_tickets'] > 0 ? 'text-amber-600' : 'text-slate-900' }} mt-1">{{ number_format($stats['open_tickets']) }}</div>
        </div>
    </div>

    {{-- Filters & Global Policy --}}
    <div class="flex flex-col lg:flex-row gap-3">
        <form method="GET" action="{{ route('admin.tenants.index') }}" class="flex-1 bg-white border border-slate-200 rounded-2xl p-3 flex flex-wrap gap-2 items-center">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search country, brand, slug, or domain..." class="border border-slate-300 rounded-xl px-3 py-2 flex-1 min-w-[180px]">
            <select name="bloc" class="border border-slate-300 rounded-xl px-2.5 py-2">
                <option value="">All Blocs (22)</option>
                <option value="EAC" @selected($bloc === 'EAC')>EAC (East Africa)</option>
                <option value="SADC" @selected($bloc === 'SADC')>SADC (Southern Africa)</option>
                <option value="OTHER" @selected($bloc === 'OTHER')>Other Key Africa</option>
            </select>
            <select name="status" class="border border-slate-300 rounded-xl px-2.5 py-2">
                <option value="">All Statuses</option>
                @foreach(['active', 'inactive', 'coming_soon', 'maintenance', 'suspended'] as $st)
                    <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                @endforeach
            </select>
            <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Filter</button>
            @if($q !== '' || $bloc !== '' || $status !== '')
                <a href="{{ route('admin.tenants.index') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold">Reset</a>
            @endif
        </form>

        <form method="POST" action="{{ route('admin.tenants.policy') }}" class="bg-white border border-slate-200 rounded-2xl p-3 flex items-center gap-3">
            @csrf
            <label class="flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="strict_unknown_domain" value="1" @checked($strictUnknownDomain) class="rounded border-slate-300">
                <span>Strict 404 on unknown domains</span>
            </label>
            <button class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Save</button>
        </form>
    </div>

    {{-- Tenants Comparison Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="min-w-full text-left divide-y divide-slate-100">
            <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-4 py-3">Tenant / Country</th>
                    <th class="px-4 py-3">Primary Domain &amp; SSL</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Currency / Locale</th>
                    <th class="px-4 py-3 text-right">Users</th>
                    <th class="px-4 py-3 text-right">Orders (active / total)</th>
                    <th class="px-4 py-3 text-right">Local Revenue</th>
                    <th class="px-4 py-3 text-center">Geo / Gateways</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($tenantsList as $t)
                    @php
                        $pColor = $t->branding?->primary_color ?: '#0b1325';
                        $aColor = $t->branding?->accent_color ?: '#dc2626';
                        $primaryDom = $t->domains->firstWhere('is_primary', true);
                        $badgeCls = match ($t->status) {
                            'active' => 'bg-emerald-100 text-emerald-800',
                            'coming_soon' => 'bg-sky-100 text-sky-800',
                            'maintenance' => 'bg-amber-100 text-amber-800',
                            'suspended' => 'bg-red-100 text-red-800',
                            default => 'bg-slate-100 text-slate-600',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="px-4 py-3">
                            @php
                                $tFavIcon = $t->branding?->favicon_path ?: \App\Support\RemitovaBrandCatalog::logoPaths((string) ($t->country_code ?: 'KE'))['favicon'];
                            @endphp
                            <div class="flex items-center gap-2.5">
                                <a href="/admin/tenants/switch?tenant={{ urlencode($t->slug) }}"
                                   class="inline-flex items-center justify-center w-9 h-9 rounded-xl shrink-0 border border-slate-200 bg-slate-50 hover:bg-amber-50 hover:border-amber-400 hover:scale-105 transition text-xl shadow-xs"
                                   title="Switch to {{ $t->country_name }} ({{ $t->primary_domain }}) Admin Dashboard">
                                    {{ \App\Services\TenantManager::flagEmojiFor($t->country_code, $t->country?->flag_emoji) }}
                                </a>
                                <div>
                                    <div class="font-black text-slate-900 flex items-center gap-1.5">
                                        @if(! $showTrashed)
                                            <a href="{{ route('admin.tenants.show', $t) }}" class="hover:text-red-600">{{ $t->branding?->brand_name ?: $t->name }}</a>
                                        @else
                                            <span>{{ $t->name }}</span>
                                        @endif
                                        @if($t->is_primary)
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase bg-[#0b1325] text-white">Primary</span>
                                        @endif
                                        @if($t->is_pinned)
                                            <span title="Pinned">★</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-500">{{ $t->country_name }} ({{ $t->country_code }}) · <span class="font-mono">{{ $t->slug }}</span> · {{ $t->country?->region_bloc ?? 'AFR' }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-mono text-[11px] font-bold text-slate-800">{{ $t->primary_domain }}</div>
                            <div class="flex items-center gap-1.5 mt-0.5 text-[10px]">
                                <span class="{{ $primaryDom?->ssl_status === 'issued' ? 'text-emerald-700 font-bold' : 'text-amber-600' }}">
                                    {{ $primaryDom?->ssl_status === 'issued' ? '🔒 SSL Active' : '⏳ SSL Pending' }}
                                </span>
                                @if($t->domains_count > 1)
                                    <span class="text-slate-400">+{{ $t->domains_count - 1 }} alias</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase {{ $badgeCls }}">{{ str_replace('_', ' ', $t->status) }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-800">{{ $t->default_currency }}</div>
                            <div class="text-[10px] text-slate-500 uppercase">{{ $t->default_locale }} · {{ $t->languages_count }} lang</div>
                        </td>
                        <td class="px-4 py-3 text-right font-bold">{{ number_format((int) ($userCounts[$t->id] ?? 0)) }}</td>
                        <td class="px-4 py-3 text-right">
                            <span class="font-bold text-slate-900">{{ number_format((int) ($activeOrderCounts[$t->id] ?? 0)) }}</span>
                            <span class="text-slate-400">/ {{ number_format((int) ($orderCounts[$t->id] ?? 0)) }}</span>
                        </td>
                        <td class="px-4 py-3 text-right font-mono font-bold text-slate-800">
                            {{ $t->default_currency }} {{ number_format((float) ($revenueByTenant[$t->id] ?? 0), 0) }}
                        </td>
                        <td class="px-4 py-3 text-center text-[11px] text-slate-600">
                            {{ $t->regions_count }} reg · {{ $t->payment_gateways_count }} gw
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($showTrashed)
                                <form method="POST" action="{{ route('admin.tenants.restore', $t->id) }}" class="inline">
                                    @csrf
                                    <button class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">Restore</button>
                                </form>
                            @else
                                <div class="inline-flex items-center gap-1">
                                    <form method="POST" action="{{ route('admin.tenants.pin', $t) }}" class="inline">
                                        @csrf
                                        <button type="submit" title="Pin / Unpin" class="px-2 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 {{ $t->is_pinned ? 'text-amber-500' : 'text-slate-400' }}">★</button>
                                    </form>
                                    <form method="POST" action="/admin/tenants/switch" class="inline">
                                        @csrf
                                        <input type="hidden" name="tenant" value="{{ $t->slug }}">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-slate-900 font-bold" title="Open {{ $t->country_name }} Dashboard">Dashboard</button>
                                    </form>
                                    <a href="{{ route('admin.tenants.show', $t) }}" class="px-3 py-1.5 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold">Manage</a>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-6 py-10 text-center text-slate-500">No tenants match your current filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Recent Cross-Tenant Audit Log --}}
    @if($recentLogs->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <h2 class="font-black text-sm text-slate-900 mb-3">🧾 Recent Multi-Tenant Audit Activity</h2>
            <div class="divide-y divide-slate-100">
                @foreach($recentLogs as $log)
                    <div class="py-2 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <div>
                            <span class="font-black text-slate-900">{{ $log->action }}</span>
                            <span class="text-slate-500">on</span>
                            <span class="px-2 py-0.5 rounded bg-slate-100 font-mono font-bold text-slate-700">{{ $log->tenant?->slug ?? 'global' }}</span>
                            @if($log->entity_key)
                                <span class="text-slate-500">({{ $log->entity_type }}: {{ $log->entity_key }})</span>
                            @endif
                        </div>
                        <div class="text-slate-400">
                            {{ $log->user?->name ?? 'System' }} · {{ optional($log->created_at)->diffForHumans() }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
