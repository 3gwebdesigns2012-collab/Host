{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'SMS Gateway Diagnostics')
@section('heading', 'SMS Gateway Diagnostics')

@section('content')
<div class="mb-6 bg-white rounded-2xl border border-slate-200 p-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-slate-900">Why a settings save returned HTTP 504</h2>
            <p class="text-xs text-slate-600 mt-1 max-w-3xl">
                A 504 is a <strong>gateway timeout</strong>, not an application error. It almost always means every
                PHP worker was busy, so the web server gave up waiting. The usual cause on shared hosting is an
                outbound HTTP call to an SMS gateway that accepts the connection and then never replies.
                This page reports the limits that matter — it makes no gateway call on load.
            </p>
        </div>
        <a href="{{ route('admin.sms.index') }}" class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold px-4 py-2.5 rounded-xl">← Back to SMS Center</a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">PHP runtime limits</h3>
        <table class="w-full text-xs">
            <tbody class="divide-y divide-slate-100">
                @foreach($ini as $key => $value)
                    <tr>
                        <td class="py-2 font-semibold text-slate-600">{{ $key }}</td>
                        <td class="py-2 text-right font-mono text-slate-900">{{ $value }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="py-2 font-semibold text-slate-600">PHP version</td>
                    <td class="py-2 text-right font-mono text-slate-900">{{ $phpVersion }} ({{ $sapi }})</td>
                </tr>
                <tr>
                    <td class="py-2 font-semibold text-slate-600">Server</td>
                    <td class="py-2 text-right font-mono text-slate-900 text-[11px]">{{ $serverSoftware }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">PHP-FPM worker pool</h3>
        @if(!empty($fpm))
            <table class="w-full text-xs">
                <tbody class="divide-y divide-slate-100">
                    @foreach($fpm as $key => $value)
                        <tr>
                            <td class="py-2 font-semibold text-slate-600">{{ str_replace('_', ' ', $key) }}</td>
                            <td class="py-2 text-right font-mono text-slate-900">{{ $value ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if(is_numeric($fpm['active_processes'] ?? null) && is_numeric($fpm['total_processes'] ?? null) && (int) $fpm['total_processes'] > 0 && ((int) $fpm['active_processes'] / max(1, (int) $fpm['total_processes'])) > 0.8)
                <p class="mt-3 text-xs font-semibold text-red-600">
                    {{ $fpm['active_processes'] }} of {{ $fpm['total_processes'] }} workers are busy — the pool is near exhaustion. This is what produces 504s.
                </p>
            @endif
        @else
            <p class="text-xs text-slate-600">
                Worker-pool statistics are not exposed by this server
                ({{ $sapi }}). That is normal on Hostinger shared hosting — it does not mean anything is broken.
            </p>
            <p class="text-xs text-slate-500 mt-2">
                The value that matters most above is <strong>max_execution_time</strong>. If it is 30 or more,
                any single hung outbound request can tie up a worker for that long.
            </p>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">Stored gateway settings</h3>
        <table class="w-full text-xs">
            <tbody class="divide-y divide-slate-100">
                <tr>
                    <td class="py-2 font-semibold text-slate-600">Active provider</td>
                    <td class="py-2 text-right font-mono text-slate-900">{{ strtoupper($activeProvider) }}</td>
                </tr>
                <tr>
                    <td class="py-2 font-semibold text-slate-600">Vertext API key</td>
                    <td class="py-2 text-right font-mono {{ $vertextConfigured ? 'text-emerald-600' : 'text-amber-600' }}">{{ $vertextConfigured ? 'stored' : 'NOT SET' }}</td>
                </tr>
                <tr>
                    <td class="py-2 font-semibold text-slate-600">AT API key</td>
                    <td class="py-2 text-right font-mono {{ $atConfigured ? 'text-emerald-600' : 'text-amber-600' }}">{{ $atConfigured ? 'stored' : 'NOT SET' }}</td>
                </tr>
                <tr>
                    <td class="py-2 font-semibold text-slate-600">AT username</td>
                    <td class="py-2 text-right font-mono text-slate-900">{{ $atUsername !== '' ? $atUsername : '—' }}</td>
                </tr>
                <tr>
                    <td class="py-2 font-semibold text-slate-600">AT sender ID</td>
                    <td class="py-2 text-right font-mono text-slate-900">{{ $atSenderId !== '' ? $atSenderId : '—' }}</td>
                </tr>
            </tbody>
        </table>
        <p class="mt-3 text-[11px] text-slate-500">
            Target endpoint for your username follows Africa's Talking's rules:
            username <code>sandbox</code> → api.sandbox.africastalking.com, anything else → api.africastalking.com.
        </p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">Last balance result</h3>
        @if($lastBalance)
            <pre class="text-[11px] bg-slate-50 border border-slate-200 rounded-xl p-3 overflow-x-auto whitespace-pre-wrap">{{ json_encode(\Illuminate\Support\Arr::except($lastBalance, ['raw']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @if(!empty($lastBalance['raw']))
                <p class="text-[11px] font-bold text-slate-600 mt-3 mb-1">Raw gateway reply</p>
                <pre class="text-[11px] bg-slate-50 border border-slate-200 rounded-xl p-3 overflow-x-auto whitespace-pre-wrap">{{ json_encode($lastBalance['raw'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @endif
        @else
            <p class="text-xs text-slate-600">
                No balance has been fetched in this session yet.
                Use <strong>Check Vertext Balance</strong> or <strong>Check AT Balance</strong> on the SMS Center,
                then come back here to see the raw gateway reply.
            </p>
        @endif
    </div>
</div>

<div class="mt-6 bg-amber-50 border border-amber-200 rounded-2xl p-5 text-xs text-amber-900">
    <p class="font-extrabold mb-1">Why Vertext balance may still fail</p>
    <p class="mb-2">
        Vertext Digital resells Africa's Talking and publishes <strong>no API documentation</strong>,
        so the balance call now tries every plausible credential style and reports what each one
        answered. The <em>Last balance result</em> panel above shows the full trail in its
        <code>message</code> field — that is what explains the failure.
    </p>
    <ul class="list-disc pl-5 space-y-1">
        <li><strong>HTTP 200 with an EMPTY body</strong> — the path exists but does not speak JSON.
            The base URL or <code>/sms/balance</code> path is wrong for your account.</li>
        <li><strong>HTTP 404</strong> — the endpoint does not exist at all. Same conclusion.</li>
        <li><strong>HTTP 401 / 403 on every style</strong> — the key itself is rejected. Regenerate it
            in the Vertext portal.</li>
        <li><strong>HTTP 200 with JSON but no balance</strong> — send me that reply and the field gets
            pinned in one edit.</li>
    </ul>
    <p class="mt-2">
        Your account credentials live in the Vertext portal. If none of the above match,
        the portal's own balance figure is authoritative — ask Vertext support whether a
        balance API exists for your account, and the exact header it expects.
    </p>
</div>

<div class="mt-6 bg-emerald-50 border border-emerald-200 rounded-2xl p-5 text-xs text-emerald-900">
    <p class="font-extrabold mb-1">SMS OTPs no longer stop when the balance cannot be read</p>
    <p>
        Previously, a balance check that failed was treated as "zero balance", which silently
        downgraded every SMS OTP to email. That is why OTPs may have appeared to stop working.
        A send is now attempted, and if the account genuinely has no credit the gateway says so
        and it is recorded against the message in the SMS log.
    </p>
</div>
@endsection
