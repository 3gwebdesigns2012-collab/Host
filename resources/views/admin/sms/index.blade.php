{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'SMS Gateway Center — Vertext & Africa\'s Talking')
@section('heading', 'SMS Gateway Center (Vertext & Africa\'s Talking)')

@section('content')
<!-- KPI Strip -->
<div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-[11px] font-bold uppercase text-slate-500">Active Sender</p>
        <p class="text-lg font-extrabold text-emerald-700 mt-1">{{ $activeProvider === 'vertext' ? 'Vertext Kenya' : "Africa's Talking" }}</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-[11px] font-bold uppercase text-slate-500">Total Stored SMS</p>
        <p class="text-2xl font-black text-slate-900 mt-0.5">{{ number_format($stats['total']) }}</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-[11px] font-bold uppercase text-slate-500">Sent Successfully</p>
        <p class="text-2xl font-black text-emerald-600 mt-0.5">{{ number_format($stats['sent']) }}</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-[11px] font-bold uppercase text-slate-500">Single OTP SMS</p>
        <p class="text-2xl font-black text-sky-600 mt-0.5">{{ number_format($stats['otp']) }}</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-[11px] font-bold uppercase text-slate-500">Failed</p>
        <p class="text-2xl font-black text-red-600 mt-0.5">{{ number_format($stats['failed']) }}</p>
    </div>
</div>

<!-- Balance Check & Active Provider Selector -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
    <div class="lg:col-span-5 bg-[#0b1325] text-white rounded-2xl p-6 flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-400">Live Gateway Balance</span>
                <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-white/10 font-semibold">{{ strtoupper($activeProvider) }}</span>
            </div>
            @if($balance && !empty($balance['success']))
                <p class="text-3xl font-black mt-3">{{ $balance['currency'] ?? 'KES' }} {{ $balance['balance'] ?? '0.00' }}</p>
                <p class="text-xs text-emerald-300 mt-1">Provider: {{ strtoupper($balance['provider'] ?? $activeProvider) }} • Live verified</p>
            @elseif($balance)
                <p class="text-sm text-amber-300 font-semibold mt-3">{{ $balance['message'] ?? 'Check your API key in Settings.' }}</p>
            @else
                <p class="text-sm text-slate-300 mt-3">No balance loaded yet for this session — tap a button below to fetch it live from the gateway.</p>
            @endif
        </div>
        <div class="mt-5 flex flex-wrap gap-2">
            <a href="{{ route('admin.sms.balance', ['provider' => 'vertext']) }}" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition">Check Vertext Balance</a>
            <a href="{{ route('admin.sms.balance', ['provider' => 'africastalking']) }}" class="bg-white/10 hover:bg-white/20 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition">Check AT Balance</a>
            <a href="{{ route('admin.sms.diagnostics') }}" class="bg-white/10 hover:bg-white/20 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition">Diagnostics</a>
        </div>
        <p class="mt-4 text-[11px] text-slate-400 leading-relaxed border-t border-white/10 pt-3">
            <strong class="text-slate-300">Active sender for ALL sending:</strong>
            {{ $activeProvider === 'vertext' ? 'Vertext Kenya' : "Africa's Talking" }}
            — used for both single-recipient (incl. OTP) and bulk campaigns.
            <br>
            Vertext single <code class="text-slate-300">POST /v1/sms/send</code>
            · bulk <code class="text-slate-300">POST /v1/sms/bulk</code>
            · balance <code class="text-slate-300">GET /v1/sms/balance</code>
        </p>
    </div>

    <form method="POST" action="{{ route('admin.sms.provider') }}" class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 space-y-4 text-xs">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-slate-900">Active SMS Provider &amp; API Credentials</h2>
            <span class="text-[11px] text-slate-500">OTP always routes via single-recipient endpoint</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="flex items-start gap-2.5 p-3 rounded-xl border-2 cursor-pointer {{ $activeProvider === 'vertext' ? 'border-emerald-600 bg-emerald-50/60' : 'border-slate-200' }}">
                <input type="radio" name="active_provider" value="vertext" {{ $activeProvider === 'vertext' ? 'checked' : '' }} class="mt-0.5">
                <div>
                    <p class="font-extrabold text-slate-900">Vertext SMS Kenya {{ $vertextConfigured ? '✓' : '(Key not set)' }}</p>
                    <p class="text-[11px] text-slate-500">Single <code>/v1/sms/send</code> • Bulk <code>/v1/sms/bulk</code></p>
                </div>
            </label>
            <label class="flex items-start gap-2.5 p-3 rounded-xl border-2 cursor-pointer {{ $activeProvider === 'africastalking' ? 'border-emerald-600 bg-emerald-50/60' : 'border-slate-200' }}">
                <input type="radio" name="active_provider" value="africastalking" {{ $activeProvider === 'africastalking' ? 'checked' : '' }} class="mt-0.5">
                <div>
                    <p class="font-extrabold text-slate-900">Africa's Talking {{ $atConfigured ? '✓' : '(Key not set)' }}</p>
                    <p class="text-[11px] text-slate-500">Kenya gateway for single &amp; bulk SMS</p>
                </div>
            </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Vertext API Key (leave blank to keep current)</label>
                <input type="password" name="vertext_api_key" placeholder="{{ $vertextConfigured ? '•••••••••••••••• (stored encrypted)' : 'Paste Vertext X-API-Key' }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Vertext Base URL</label>
                <input type="url" name="vertext_base_url" value="{{ \App\Models\Setting::getValue('sms.vertext_base_url', 'https://api.vertext.co.ke') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Africa's Talking Username</label>
                <input type="text" name="at_username" value="{{ \App\Models\Setting::getValue('sms.at_username', 'sandbox') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Africa's Talking API Key (blank = keep)</label>
                <input type="password" name="at_api_key" placeholder="{{ $atConfigured ? '•••••••••••••••• (stored encrypted)' : 'Paste AT API key' }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Africa's Talking Sender ID / Shortcode</label>
                <input type="text" name="at_sender_id" value="{{ \App\Models\Setting::getValue('sms.at_sender_id', '') }}" placeholder="e.g. REMITOVA (leave blank to use the AT default shortcode)" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                <p class="text-[11px] text-slate-500 mt-1">Must match the alphanumeric sender ID approved on your Africa's Talking account, otherwise AT rejects or rewrites it.</p>
            </div>
        </div>

        <div class="flex items-center justify-between pt-2">
            <label class="flex items-center gap-2 text-slate-600">
                <input type="checkbox" name="twilio_fallback_enabled" value="1" {{ \App\Models\Setting::getValue('sms.twilio_fallback_enabled', false) ? 'checked' : '' }}>
                <span>Enable Twilio fallback on failure</span>
            </label>
            <button type="submit" class="bg-slate-900 hover:bg-slate-800 text-white font-bold px-5 py-2 rounded-xl">Save Active Provider</button>
        </div>
    </form>
</div>

<!-- Single SMS & Bulk SMS Forms -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <form method="POST" action="{{ route('admin.sms.send-single') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 text-sm">
        @csrf
        <div class="flex items-center justify-between">
            <h2 class="font-extrabold text-slate-900">Send Single SMS</h2>
            <span class="text-[11px] font-mono bg-slate-100 px-2 py-0.5 rounded text-slate-600">POST /v1/sms/send</span>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Recipient Phone Number *</label>
            <input type="text" name="to" value="{{ old('to') }}" required placeholder="0712345678 or +254712345678" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Message Text (max 1,000 chars) *</label>
            <textarea name="message" rows="3" required maxlength="1000" placeholder="Hello from {{ \App\Support\BrandingConfig::site()['trade_name'] }}..." class="w-full border border-slate-300 rounded-xl px-3.5 py-2">{{ old('message') }}</textarea>
        </div>
        <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl text-xs">Send Single SMS via {{ strtoupper($activeProvider) }} →</button>
    </form>

    <form method="POST" action="{{ route('admin.sms.send-bulk') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 text-sm">
        @csrf
        <div class="flex items-center justify-between">
            <h2 class="font-extrabold text-slate-900">Send Bulk SMS Campaign</h2>
            <span class="text-[11px] font-mono bg-slate-100 px-2 py-0.5 rounded text-slate-600">POST /v1/sms/bulk</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Campaign Name *</label>
                <input type="text" name="campaign" value="{{ old('campaign', 'Promo '.now()->format('M Y')) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Optional Audience Segment</label>
                <select name="segment" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs">
                    <option value="manual">Manual Numbers Below</option>
                    <option value="verified_providers">Verified Service Providers</option>
                    <option value="all_providers">All Service Providers</option>
                    <option value="recent_clients">Recent 200 Client Accounts</option>
                </select>
            </div>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Recipients (comma, space, or newline separated)</label>
            <textarea name="recipients" rows="2" placeholder="0712345678, 0723456789" class="w-full border border-slate-300 rounded-xl px-3.5 py-2 text-xs">{{ old('recipients') }}</textarea>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Campaign Message *</label>
            <textarea name="message" rows="2" required maxlength="1000" placeholder="Explore web, hosting and IT support services from {{ \App\Support\BrandingConfig::site()['trade_name'] }}!" class="w-full border border-slate-300 rounded-xl px-3.5 py-2 text-xs">{{ old('message') }}</textarea>
        </div>
        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-bold px-5 py-2.5 rounded-xl text-xs">Launch Bulk SMS via {{ strtoupper($activeProvider) }} →</button>
    </form>
</div>

<!-- Searchable Legal SMS Archive + CSV Export + STRICT 3-per-page Numbered Pagination -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">SMS Delivery Archive (Safety &amp; Legal Compliance)</h2>
                <p class="text-xs text-slate-500">Every sent OTP, single, and bulk SMS is permanently logged in MySQL. Showing <strong>3 SMS per page</strong>.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.sms.export', array_merge(request()->query(), ['scope' => 'filtered'])) }}" class="bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold px-3.5 py-2 rounded-lg">⬇ Export Filtered / Date CSV</a>
                <a href="{{ route('admin.sms.export', ['scope' => 'all']) }}" class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold px-3.5 py-2 rounded-lg">⬇ Export ALL SMS CSV</a>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.sms.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 text-xs">
            <input type="text" name="phone" value="{{ $phone }}" placeholder="Search phone (e.g. 0712...)" class="border border-slate-300 rounded-lg px-3 py-2 lg:col-span-2">
            <input type="date" name="from" value="{{ $from }}" aria-label="From date" class="border border-slate-300 rounded-lg px-3 py-2">
            <input type="date" name="to" value="{{ $to }}" aria-label="To date" class="border border-slate-300 rounded-lg px-3 py-2">
            <select name="provider" class="border border-slate-300 rounded-lg px-3 py-2">
                <option value="">All Providers</option>
                <option value="vertext" {{ $provider === 'vertext' ? 'selected' : '' }}>Vertext</option>
                <option value="africastalking" {{ $provider === 'africastalking' ? 'selected' : '' }}>Africa's Talking</option>
                <option value="twilio" {{ $provider === 'twilio' ? 'selected' : '' }}>Twilio</option>
            </select>
            <div class="flex gap-1.5">
                <button type="submit" class="flex-1 bg-[#dc2626] text-white font-bold rounded-lg px-3 py-2">Search</button>
                <a href="{{ route('admin.sms.index') }}" class="bg-slate-100 text-slate-700 font-bold rounded-lg px-3 py-2">Reset</a>
            </div>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">#</th>
                    <th class="px-4 py-3">Date &amp; Time</th>
                    <th class="px-4 py-3">Phone Number</th>
                    <th class="px-4 py-3">Type / Campaign</th>
                    <th class="px-4 py-3">Provider &amp; Endpoint</th>
                    <th class="px-4 py-3">Message</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($smsLogs as $log)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-mono text-slate-500">{{ $log->id }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-600">{{ optional($log->created_at)->format('Y-m-d H:i:s') }}</td>
                        <td class="px-4 py-3 font-bold text-slate-900 whitespace-nowrap">{{ $log->recipient_phone }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $log->type === 'otp' ? 'bg-sky-100 text-sky-800' : ($log->type === 'bulk' ? 'bg-purple-100 text-purple-800' : 'bg-slate-100 text-slate-700') }}">{{ $log->type }}</span>
                            @if($log->campaign)<div class="text-[10px] text-slate-500 mt-0.5">{{ $log->campaign }}</div>@endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-bold text-slate-800">{{ strtoupper($log->provider) }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $log->endpoint }}</div>
                        </td>
                        <td class="px-4 py-3 max-w-md">
                            <p class="text-slate-700 leading-relaxed">{{ $log->message }}</p>
                            @if($log->error_message)<p class="text-[10px] text-red-600 mt-1">{{ $log->error_message }}</p>@endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase {{ $log->status === 'sent' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'simulated' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">{{ $log->status }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-500">No SMS logs matched your search filter yet. Send a test SMS above to verify logging.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Custom Explicit Numbered Pagination (1, 2, 3 ... last + Previous & Next) for 3 SMS/page -->
    @php
        $current = $smsLogs->currentPage();
        $last = $smsLogs->lastPage();
    @endphp
    <div class="px-5 py-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
        <p class="text-slate-600 font-medium">
            @if($smsLogs->total() > 0)
                Showing <strong>{{ $smsLogs->firstItem() }}</strong>–<strong>{{ $smsLogs->lastItem() }}</strong> of <strong>{{ $smsLogs->total() }}</strong> SMS messages (Page {{ $current }} of {{ $last }}, 3 per page)
            @else
                0 SMS logs stored
            @endif
        </p>

        @if($last >= 1 && $smsLogs->total() > 0)
            <nav class="flex flex-wrap items-center gap-1" aria-label="SMS Logs Pagination">
                @if($smsLogs->onFirstPage())
                    <span class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-400 font-semibold cursor-not-allowed">← Previous</span>
                @else
                    <a href="{{ $smsLogs->previousPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-bold hover:bg-slate-100">← Previous</a>
                @endif

                @for($p = 1; $p <= $last; $p++)
                    @if($last <= 10 || $p <= 3 || $p > $last - 2 || abs($p - $current) <= 1)
                        @if($p === $current)
                            <span aria-current="page" class="px-3 py-1.5 rounded-lg bg-[#dc2626] text-white font-extrabold">{{ $p }}</span>
                        @else
                            <a href="{{ $smsLogs->url($p) }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-bold hover:bg-slate-100">{{ $p }}</a>
                        @endif
                    @elseif($p === 4 && $current > 5)
                        <span class="px-2 text-slate-400">…</span>
                    @elseif($p === $last - 2 && $current < $last - 4)
                        <span class="px-2 text-slate-400">…</span>
                    @endif
                @endfor

                @if($smsLogs->hasMorePages())
                    <a href="{{ $smsLogs->nextPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-bold hover:bg-slate-100">Next →</a>
                @else
                    <span class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-400 font-semibold cursor-not-allowed">Next →</span>
                @endif
            </nav>
        @endif
    </div>
</div>
@endsection
