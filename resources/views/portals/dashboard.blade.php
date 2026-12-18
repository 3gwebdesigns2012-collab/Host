@extends('layouts.app')

@section('title', $portalLabel)

@section('content')
<div class="kad-full py-8">
    <div class="mx-auto max-w-[1400px] px-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">{{ $portalLabel }}</div>
                <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-950">{{ $portalLabel }} workspace</h1>
                <p class="mt-1 text-xs text-slate-500">Signed in as {{ auth()->user()->name }} · portal session {{ config('permissions.portals.'.$portal.'.session_minutes', '—') }} min</p>
            </div>
            <a href="{{ route('portals.hub') }}" class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">← All portals</a>
        </div>

        <nav class="mt-5 flex flex-wrap gap-2 border-b border-slate-200 pb-3" aria-label="{{ $portalLabel }} tabs" data-testid="portal-tabs">
            @foreach($tabs as $tabDef)
                <a href="?tab={{ $tabDef['key'] }}"
                   @class(['rounded-full border px-3 py-1.5 text-[11px] font-extrabold transition',
                       'border-[#0b1325] bg-[#0b1325] text-white' => $activeTab === $tabDef['key'],
                       'border-slate-200 bg-white text-slate-600 hover:border-emerald-400 hover:text-emerald-800' => $activeTab !== $tabDef['key']])>{{ $tabDef['label'] }}</a>
            @endforeach
        </nav>

        @if($activeTab === 'dashboard')
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-testid="portal-stats">
                @foreach($stats as $statKey => $statValue)
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div class="text-[10px] font-black uppercase tracking-wide text-slate-400">{{ \Illuminate\Support\Str::headline(str_replace('_', ' ', (string) $statKey)) }}</div>
                        <div class="mt-1 text-2xl font-black text-slate-950">{{ $statValue === null ? '—' : number_format($statValue) }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" data-testid="portal-panel">
            @php($panelRows = $lists[$activeTab] ?? [])
            @if($activeTab === 'dashboard')
                <h2 class="text-lg font-extrabold text-slate-950">Overview</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600">
                    @switch($portal)
                        @case('technician')
                            Support and provisioning workqueue: open tickets, the fulfillment retry queue and server health. Credential access and service actions are permission-checked and audited.
                            @break
                        @case('reseller')
                            Your reseller account: orders, invoices and services on your balance. Price floors, storefront branding and staff accounts are configured as your reseller scope is enabled.
                            @break
                        @case('affiliate')
                            Referral performance and commission payouts for your account. Share your referral link and request payouts from the Payouts tab.
                            @break
                        @case('vendor')
                            Marketplace seller workspace: products, orders and payouts. Product moderation is required before publishing.
                            @break
                        @default
                            Portal overview.
                    @endswitch
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach($tabs as $tabDef)
                        @if($tabDef['key'] !== 'dashboard')
                            <a href="?tab={{ $tabDef['key'] }}" class="rounded-lg border border-slate-200 px-3 py-2 text-[11px] font-bold text-slate-700 hover:border-emerald-400 hover:text-emerald-800">{{ $tabDef['label'] }} →</a>
                        @endif
                    @endforeach
                </div>
            @elseif($panelRows !== [])
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-[10px] font-black uppercase tracking-wide text-slate-400">
                                @foreach(array_keys($panelRows[0]) as $col)
                                    <th class="px-3 py-2">{{ \Illuminate\Support\Str::headline(str_replace('_', ' ', (string) $col)) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($panelRows as $row)
                                <tr class="border-b border-slate-100">
                                    @foreach($row as $cell)
                                        <td class="px-3 py-2">{{ is_scalar($cell) ? ($cell === null ? '—' : $cell) : json_encode($cell) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center">
                    <p class="text-sm font-bold text-slate-600">Nothing here yet</p>
                    <p class="mx-auto mt-1 max-w-xl text-xs leading-5 text-slate-500">
                        @switch($portal.':'.$activeTab)
                            @case('vendor:products') Vendor product listings appear here once marketplace moderation is enabled for your account — no products exist yet. @break
                            @case('vendor:payouts') @case('affiliate:payouts') @case('reseller:balance') Payout and balance records appear here once the ledger module is connected for your account. @break
                            @case('reseller:storefront') Storefront branding, custom domain and page editing open here once your reseller storefront is provisioned. @break
                            @case('affiliate:marketing') Banners, landing pages and promo codes appear here when marketing materials are published. @break
                            @default No records to show for this tab yet. @endswitch
                    </p>
                </div>
            @endif
        </div>

        <p class="mt-4 text-[11px] text-slate-400">Every action in this portal is permission-checked server-side ({{ $portal }}.* keys) and denied attempts are written to the audit log with event_type <span class="font-mono">access.denied</span>.</p>
    </div>
</div>
@endsection
