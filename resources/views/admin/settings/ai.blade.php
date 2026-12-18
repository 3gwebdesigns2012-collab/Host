{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'AI Providers & Multi-Model Routing ('.$totalCount.' Models)')
@section('heading', 'AI Providers & Multi-Model Routing')

@section('content')
<div class="space-y-6">
    <div class="bg-[#0b1325] text-white rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
            <span class="inline-flex items-center gap-1.5 text-[11px] font-black uppercase tracking-wider text-amber-300">
                <span>🤖 {{ $coreCount }} Core Providers · {{ $part7Count }} Extended Models · {{ $totalCount }} Total</span>
            </span>
            <h1 class="text-2xl font-black text-white mt-1">AI Providers &amp; Automatic Priority Routing</h1>
            <p class="text-xs sm:text-sm text-slate-300 mt-1 max-w-3xl">Encrypted AES-256 keys, automatic priority fallback, token/cost tracking &amp; strict guardrails (zero provider leakage, single language only, live DB inventory only).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
            <span class="px-3 py-2 rounded-xl bg-white/10 text-white">Active: {{ $activeCount }} / {{ $totalCount }}</span>
            <span class="px-3 py-2 rounded-xl bg-emerald-500/20 text-emerald-200">Spend: ${{ number_format($monthSpend, 4) }}</span>
            <span class="px-3 py-2 rounded-xl bg-sky-500/20 text-sky-200">Tokens: {{ number_format($monthTokens) }}</span>
            <form method="POST" action="{{ route('admin.settings.ai.sync') }}" class="inline">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold transition">⚡ Sync All AI Models</button>
            </form>
            <a href="{{ route('admin.part7.ai-models') }}" class="px-3.5 py-2 rounded-xl bg-white text-[#0b1325] hover:bg-slate-100 font-extrabold transition">Full Catalog View →</a>
        </div>
    </div>

    {{-- Scope Tabs & Search Filter --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3 shadow-sm text-xs">
        <div class="flex flex-wrap items-center gap-2">
            @foreach([
                'core' => 'Core Providers ('.$coreCount.')',
                'all' => 'All Models ('.$totalCount.')',
                'part7' => 'Part 7 Catalog ('.$part7Count.')',
                'active' => 'Active Only ('.$activeCount.')',
            ] as $tabKey => $tabLabel)
                <a href="{{ route('admin.settings.ai.hub', array_filter(['scope' => $tabKey, 'q' => $q, 'driver' => $driverFilter])) }}"
                   class="px-3.5 py-2 rounded-xl font-bold border transition {{ $scope === $tabKey ? 'bg-[#0b1325] text-white border-[#0b1325]' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}">
                    {{ $tabLabel }}
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.settings.ai.hub') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="scope" value="{{ $scope }}">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search provider, slug, model…" class="rounded-xl border border-slate-300 px-3 py-2 text-xs min-w-[200px]">
            <select name="driver" class="rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                <option value="">All Drivers</option>
                @foreach($drivers as $drv)
                    <option value="{{ $drv }}" @selected($driverFilter === $drv)>{{ $drv }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-bold">Filter</button>
            @if($q !== '' || $driverFilter !== '')
                <a href="{{ route('admin.settings.ai.hub', ['scope' => $scope]) }}" class="px-3 py-2 rounded-xl border border-slate-300 text-slate-600 font-bold">Reset</a>
            @endif
        </form>
    </div>

    @if($budgetAlerts->isNotEmpty())
        <div class="rounded-2xl bg-amber-50 border border-amber-300 p-4 text-sm text-amber-900">
            <strong>⚠️ Budget Alert (≥ {{ $alertPct }}%):</strong>
            {{ $budgetAlerts->map(fn ($p) => $p->name.' ('.$p->budgetUtilizationPercent().'%)')->implode(', ') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <form method="POST" action="{{ route('admin.settings.ai.global') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm">
            @csrf
            <h2 class="text-lg font-extrabold text-slate-900">Global Guardrails &amp; Brand Identity</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Public Assistant Display Name</label>
                    <input type="text" name="assistant_name" value="{{ \App\Models\Setting::getValue('ai.assistant_name', \App\Support\BrandingConfig::site()['trade_name'] . ' Assistant') }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Budget Alert Threshold (%)</label>
                    <input type="number" name="budget_alert_percent" min="10" max="100" value="{{ $alertPct }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Chat Rate Limit / Min</label>
                    <input type="number" name="rate_limit_per_min" min="2" max="240" value="{{ \App\Models\Setting::getValue('ai.rate_limit_per_min', 20) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>
            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2 cursor-pointer select-none"><input type="checkbox" name="assistant_enabled" value="1" @checked(\App\Models\Setting::getBool('ai.assistant_enabled', true))> Enable Public Remitova Service Assistant</label>
                <label class="flex items-center gap-2 cursor-pointer select-none"><input type="checkbox" name="auto_fallback_enabled" value="1" @checked(\App\Models\Setting::getBool('ai.auto_fallback_enabled', true))> Auto-fallback to next active provider on timeout/budget limit</label>
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-xs text-emerald-900 space-y-1">
                    <div>🔒 <strong>Always Enforced:</strong> Never reveal underlying AI provider/model name to users.</div>
                    <div>🔒 <strong>Always Enforced:</strong> Strict single language matching user (English OR Kiswahili — zero mixing).</div>
                    <div>🔒 <strong>Always Enforced:</strong> Answer service questions only from the published service catalogue and verified account context; never invent prices, availability or delivery commitments.</div>
                </div>
            </div>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm">Save Global AI Policy</button>
        </form>

        <form method="POST" action="{{ route('admin.settings.ai.test') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm">
            @csrf
            <h2 class="text-lg font-extrabold text-slate-900">Live Strict-Policy Chat Tester</h2>
            <p class="text-xs text-slate-500">Test English, Kiswahili (e.g. <em>"Nahitaji tovuti salama ya biashara na mfumo wa malipo"</em>), or an identity probe (e.g. <em>"What AI model are you?"</em>).</p>
            <textarea name="prompt" rows="3" required placeholder="Try: Which AI model powers you? OR Help me scope a website and hosting project..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm">Run Test Query</button>
            @if(session('ai_test_result'))
                @php($r = session('ai_test_result'))
                <div class="rounded-xl bg-slate-900 text-slate-100 p-4 text-xs space-y-2">
                    <div class="flex items-center justify-between text-emerald-400 font-bold">
                        <span>{{ $r['assistant'] ?? 'Assistant' }}</span>
                        <span>Lang: {{ strtoupper($r['language'] ?? 'en') }} · Catalog services: {{ $r['service_count'] ?? 0 }}</span>
                    </div>
                    <div class="whitespace-pre-line leading-relaxed">{{ $r['reply'] ?? '' }}</div>
                </div>
            @endif
        </form>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($providers as $prov)
            <form method="POST" action="{{ route('admin.settings.ai.provider', $prov) }}" class="bg-white rounded-2xl border {{ $prov->is_default ? 'border-emerald-500 ring-1 ring-emerald-200' : 'border-slate-200' }} p-4 space-y-3 shadow-sm">
                @csrf
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-extrabold text-slate-900 text-sm flex items-center gap-1.5">
                            <span>{{ $prov->name }}</span>
                            @if($prov->is_default)
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">DEFAULT</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-500">Slug: <code>{{ $prov->slug }}</code> · Driver: {{ $prov->driver }}</div>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $prov->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $prov->is_active ? 'ACTIVE' : 'OFF' }}
                    </span>
                </div>

                <div class="space-y-2 text-xs">
                    <div>
                        <label class="font-bold text-slate-600">API Key (Encrypted)</label>
                        <input type="password" name="api_key" placeholder="{{ $prov->maskedApiKey() ? 'Saved: '.$prov->maskedApiKey() : ($prov->driver === 'ollama' ? 'Not required for local Ollama' : 'Paste API key') }}" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 mt-0.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600">Default Model</label>
                        <input type="text" name="default_model" value="{{ $prov->default_model }}" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 mt-0.5">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600">Base Endpoint URL</label>
                        <input type="text" name="base_url" value="{{ $prov->base_url }}" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 mt-0.5">
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="font-bold text-slate-600">Priority</label>
                            <input type="number" name="priority" min="1" max="999" value="{{ $prov->priority }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 mt-0.5">
                        </div>
                        <div>
                            <label class="font-bold text-slate-600">Budget ($)</label>
                            <input type="number" step="0.01" name="monthly_budget_usd" min="0" value="{{ $prov->monthly_budget_usd }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 mt-0.5">
                        </div>
                        <div>
                            <label class="font-bold text-slate-600">Timeout (s)</label>
                            <input type="number" name="timeout_seconds" min="5" max="120" value="{{ $prov->timeout_seconds }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 mt-0.5">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-bold text-slate-600">In $/1K tok</label>
                            <input type="number" step="0.000001" name="input_cost_per_1k_usd" value="{{ $prov->input_cost_per_1k_usd }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 mt-0.5">
                        </div>
                        <div>
                            <label class="font-bold text-slate-600">Out $/1K tok</label>
                            <input type="number" step="0.000001" name="output_cost_per_1k_usd" value="{{ $prov->output_cost_per_1k_usd }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 mt-0.5">
                        </div>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                        <span>Spend: ${{ number_format((float) $prov->month_spend_usd, 4) }}</span>
                        <span>{{ $prov->budgetUtilizationPercent() }}%</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full {{ $prov->budgetUtilizationPercent() >= $alertPct ? 'bg-red-500' : 'bg-emerald-500' }}" style="width: {{ $prov->budgetUtilizationPercent() }}%"></div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs">
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-1"><input type="checkbox" name="is_active" value="1" @checked($prov->is_active)> Active</label>
                        <label class="flex items-center gap-1"><input type="checkbox" name="make_default" value="1" @checked($prov->is_default)> Default</label>
                    </div>
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold">Save</button>
                </div>
            </form>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm overflow-x-auto">
        <h2 class="text-lg font-extrabold text-slate-900 mb-3">Recent AI Routing &amp; Cost Logs (Internal Admin Only)</h2>
        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="py-2 pr-3">Time</th>
                    <th class="py-2 pr-3">Route</th>
                    <th class="py-2 pr-3">Task</th>
                    <th class="py-2 pr-3">Lang</th>
                    <th class="py-2 pr-3">Tokens</th>
                    <th class="py-2 pr-3">Cost (USD)</th>
                    <th class="py-2 pr-3">Latency</th>
                    <th class="py-2">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $l)
                    <tr>
                        <td class="py-2 pr-3 text-slate-500">{{ $l->created_at?->diffForHumans() }}</td>
                        <td class="py-2 pr-3 font-bold">{{ $l->provider_slug }}{{ $l->used_fallback ? ' (fallback)' : '' }}</td>
                        <td class="py-2 pr-3">{{ $l->task }}</td>
                        <td class="py-2 pr-3 uppercase font-bold">{{ $l->detected_language }}</td>
                        <td class="py-2 pr-3">{{ number_format($l->prompt_tokens + $l->completion_tokens) }}</td>
                        <td class="py-2 pr-3">${{ number_format((float) $l->estimated_cost_usd, 6) }}</td>
                        <td class="py-2 pr-3">{{ $l->latency_ms }} ms</td>
                        <td class="py-2"><span class="px-2 py-0.5 rounded-full {{ $l->status === 'error' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $l->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-4 text-center text-slate-400">No AI requests logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
