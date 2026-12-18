{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'WhatsApp & Global SMS Providers')
@section('heading', '29 WhatsApp API & 20 Global SMS Providers + Smart Auto-Router')
@section('content')
<div class="space-y-5 text-xs">
    <!-- Top Stats & Global Smart Router Toggle -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">WhatsApp API Providers</p><p class="text-2xl font-black text-emerald-700">{{ $counts['whatsapp'] }} <span class="text-xs font-semibold text-slate-400">({{ $counts['whatsapp_active'] }} active)</span></p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Global SMS Providers</p><p class="text-2xl font-black text-sky-700">{{ $counts['sms'] }} <span class="text-xs font-semibold text-slate-400">({{ $counts['sms_active'] }} active)</span></p></div>
        <form method="POST" action="{{ route('admin.settings.messaging-providers.toggle') }}" class="md:col-span-2 bg-slate-900 text-white rounded-xl p-4 flex flex-wrap items-center justify-between gap-2">
            @csrf
            <div>
                <p class="font-extrabold">🧠 Smart Auto-Routing Engine</p>
                <p class="text-[11px] text-slate-300">Skips exhausted balances even if active, detects country code (Kenya vs international) &amp; mobile telco (Safaricom, Airtel, Telkom, MTN, Vodacom, Glo…), auto-fails over.</p>
            </div>
            <label class="flex items-center gap-2 font-bold">
                <input type="checkbox" name="smart_router_enabled" value="1" {{ $smartRouterEnabled ? 'checked' : '' }} onchange="this.form.submit()"> Enabled
            </label>
        </form>
    </div>

    <!-- Live Smart Routing Simulator + Test Sender -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <form method="GET" action="{{ route('admin.settings.messaging-providers') }}" class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5">
            <input type="hidden" name="channel" value="{{ $channel }}">
            <p class="font-extrabold text-slate-900">🔍 Live Routing Simulator (Dry-Run)</p>
            <div class="flex flex-wrap gap-2">
                <select name="sim_channel" class="px-2.5 py-2 rounded-lg border border-slate-300">
                    <option value="sms" {{ $simChannel === 'sms' ? 'selected' : '' }}>SMS</option>
                    <option value="whatsapp" {{ $simChannel === 'whatsapp' ? 'selected' : '' }}>WhatsApp</option>
                </select>
                <input type="text" name="sim_phone" value="{{ $simPhone }}" placeholder="+254733123456 or +447700900123" class="flex-grow px-3 py-2 rounded-lg border border-slate-300 font-mono">
                <button type="submit" class="px-4 py-2 rounded-lg bg-slate-900 text-white font-bold">Simulate</button>
            </div>
            @if($simResult)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <p><strong>Normalized:</strong> <code>{{ $simResult['normalized'] }}</code> · <strong>Country:</strong> {{ $simResult['country'] }} ({{ $simResult['is_international'] ? 'International' : 'Local KE' }}) · <strong>Telco:</strong> <span class="uppercase font-bold text-indigo-700">{{ $simResult['telco'] }}</span></p>
                    <p><strong>Selected Provider:</strong> <span class="font-black {{ $simResult['selected'] ? 'text-emerald-700' : 'text-red-700' }}">{{ $simResult['selected']?->name ?? 'None eligible (configure & fund a provider below)' }}</span></p>
                    @if(count($simResult['skipped']) > 0)
                        <p class="text-[11px] text-amber-800"><strong>Skipped:</strong>
                            @foreach($simResult['skipped'] as $sk)
                                <span class="inline-block mr-2">{{ $sk['slug'] }} ({{ $sk['reason'] }})</span>
                            @endforeach
                        </p>
                    @endif
                </div>
            @endif
        </form>

        <form method="POST" action="{{ route('admin.settings.messaging-providers.test') }}" class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5">
            @csrf
            <p class="font-extrabold text-slate-900">🚀 Dispatch Test Message via Smart Router</p>
            <div class="flex flex-wrap gap-2">
                <select name="channel" class="px-2.5 py-2 rounded-lg border border-slate-300"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select>
                <input type="text" name="phone" required placeholder="+254710..." class="flex-grow px-3 py-2 rounded-lg border border-slate-300 font-mono">
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                <input type="text" name="message" required value="Test alert via smart multi-provider router." class="flex-grow px-3 py-2 rounded-lg border border-slate-300">
                <label class="flex items-center gap-1"><input type="checkbox" name="dry_run" value="1" checked> Dry-run</label>
                <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-bold">Send Test</button>
            </div>
        </form>
    </div>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex gap-2">
            <a href="{{ route('admin.settings.messaging-providers', ['channel' => 'whatsapp']) }}" class="px-4 py-2 rounded-xl font-extrabold {{ $channel === 'whatsapp' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">💬 WhatsApp API ({{ $counts['whatsapp'] }})</a>
            <a href="{{ route('admin.settings.messaging-providers', ['channel' => 'sms']) }}" class="px-4 py-2 rounded-xl font-extrabold {{ $channel === 'sms' ? 'bg-sky-600 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">📱 Global SMS ({{ $counts['sms'] }})</a>
            <a href="{{ route('admin.settings.messaging-providers', ['channel' => 'all']) }}" class="px-4 py-2 rounded-xl font-extrabold {{ $channel === 'all' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">All ({{ $counts['whatsapp'] + $counts['sms'] }})</a>
        </div>
        <form method="GET" action="{{ route('admin.settings.messaging-providers') }}" class="flex gap-1.5">
            <input type="hidden" name="channel" value="{{ $channel }}">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search provider name/region..." class="px-3 py-1.5 rounded-lg border border-slate-300 w-56">
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Filter</button>
        </form>
    </div>

    <!-- Provider Accordion Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
        @foreach($providers as $p)
            <details class="bg-white border {{ $p->is_active ? ($p->hasUsableBalance() ? 'border-emerald-400' : 'border-amber-400') : 'border-slate-200' }} rounded-xl overflow-hidden">
                <summary class="px-4 py-3 flex items-center justify-between gap-2 cursor-pointer hover:bg-slate-50">
                    <div class="min-w-0">
                        <p class="font-extrabold text-slate-900 truncate">{{ $p->channel === 'whatsapp' ? '💬' : '📱' }} {{ $p->name }} <span class="font-mono text-[10px] text-slate-400">({{ $p->slug }})</span></p>
                        <p class="text-[11px] text-slate-500">{{ $p->region_focus }} · Priority #{{ $p->priority }} · Bal: <strong>{{ number_format((float) $p->credit_balance, 2) }} {{ $p->balance_currency }}</strong> · {{ $p->supports_international ? '🌍 Intl OK' : '🏠 Local Only' }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black shrink-0 {{ $p->is_active ? ($p->hasUsableBalance() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800') : 'bg-slate-100 text-slate-500' }}">
                        {{ $p->is_active ? ($p->hasUsableBalance() ? 'ACTIVE • READY' : 'ACTIVE • LOW BAL') : 'INACTIVE' }}
                    </span>
                </summary>
                <form method="POST" action="{{ route('admin.settings.messaging-providers.update', $p) }}" class="p-4 border-t border-slate-100 bg-slate-50 space-y-2.5">
                    @csrf
                    <div class="grid grid-cols-2 gap-2">
                        <div class="col-span-2"><label class="font-bold">API Base URL</label><input type="text" name="api_base_url" value="{{ $p->api_base_url }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 font-mono text-[11px] bg-white"></div>
                        <div><label class="font-bold">API Key / Token ({{ $p->maskedApiKey() }})</label><input type="password" name="api_key" placeholder="Leave blank to keep existing" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">API Secret / Password</label><input type="password" name="api_secret" placeholder="Leave blank to keep existing" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Account SID / Phone ID</label><input type="text" name="account_sid" value="{{ $p->account_sid }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Sender ID / From Number</label><input type="text" name="sender_id" value="{{ $p->sender_id }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Credit Balance</label><input type="number" step="0.0001" name="credit_balance" value="{{ $p->credit_balance }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Cost / Message</label><input type="number" step="0.0001" name="cost_per_message" value="{{ $p->cost_per_message }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Currency</label><input type="text" name="balance_currency" value="{{ $p->balance_currency }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div><label class="font-bold">Priority (1 = highest)</label><input type="number" name="priority" value="{{ $p->priority }}" min="1" max="999" class="w-full px-2.5 py-1.5 rounded border border-slate-300 bg-white"></div>
                        <div class="col-span-2"><label class="font-bold">Supported Countries (ISO CSV or *)</label><input type="text" name="supported_countries" value="{{ implode(',', (array) ($p->supported_countries_json ?: ['*'])) }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 font-mono bg-white"></div>
                        <div class="col-span-2"><label class="font-bold">Supported Telcos (CSV: safaricom,airtel,telkom,mtn,vodacom or *)</label><input type="text" name="supported_telcos" value="{{ implode(',', (array) ($p->supported_telcos_json ?: ['*'])) }}" class="w-full px-2.5 py-1.5 rounded border border-slate-300 font-mono bg-white"></div>
                    </div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <label class="font-bold flex items-center gap-1"><input type="checkbox" name="is_active" value="1" {{ $p->is_active ? 'checked' : '' }}> Active</label>
                        <label class="flex items-center gap-1"><input type="checkbox" name="supports_international" value="1" {{ $p->supports_international ? 'checked' : '' }}> International OK</label>
                        <label class="flex items-center gap-1"><input type="checkbox" name="supports_otp" value="1" {{ $p->supports_otp ? 'checked' : '' }}> OTP OK</label>
                        <label class="flex items-center gap-1"><input type="checkbox" name="supports_media" value="1" {{ $p->supports_media ? 'checked' : '' }}> Media OK</label>
                    </div>
                    <div class="flex items-center justify-between pt-2">
                        @php $pDocs = is_array($p->extra_config_json) ? ($p->extra_config_json['docs_url'] ?? null) : null; @endphp
                        @if($pDocs)<a href="{{ $pDocs }}" target="_blank" rel="noopener" class="text-sky-700 underline">Provider Docs ↗</a>@endif
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800">Save Provider</button>
                    </div>
                </form>
            </details>
        @endforeach
    </div>

    <!-- Recent Dispatch Log -->
    <div class="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
        <div class="px-4 py-3 font-extrabold text-slate-900 border-b border-slate-100">Recent Smart Routing Dispatch Logs</div>
        <table class="min-w-full text-[11px]">
            <thead class="bg-slate-100 text-slate-600"><tr><th class="px-3 py-2 text-left">Time</th><th class="px-3 py-2 text-left">Channel</th><th class="px-3 py-2 text-left">Recipient</th><th class="px-3 py-2 text-left">Country / Telco</th><th class="px-3 py-2 text-left">Provider</th><th class="px-3 py-2 text-left">Status</th><th class="px-3 py-2 text-left">Routing Decision</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $lg)
                    <tr>
                        <td class="px-3 py-2 whitespace-nowrap">{{ optional($lg->created_at)->format('M d H:i') }}</td>
                        <td class="px-3 py-2 uppercase font-bold">{{ $lg->channel }}</td>
                        <td class="px-3 py-2 font-mono">{{ $lg->recipient_phone }}</td>
                        <td class="px-3 py-2">{{ $lg->detected_country }} / {{ $lg->detected_telco }}</td>
                        <td class="px-3 py-2 font-mono">{{ $lg->provider_slug ?: '—' }}</td>
                        <td class="px-3 py-2 font-bold">{{ $lg->status }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $lg->routing_reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No smart-routed dispatches logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
