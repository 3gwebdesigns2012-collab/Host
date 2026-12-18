{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('heading', 'Security & Two-Factor Auth')

@section('title', 'Account Security & Two-Factor Authentication')

@section('content')
<div class="max-w-4xl mx-auto px-4 py-10 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🔐 Account Security &amp; 2FA</h1>
            <p class="text-sm text-slate-500">Protect your {{ \App\Support\BrandingConfig::site()['trade_name'] }} account with RFC 6238 Authenticator TOTP codes, 10 single-use backup codes, and a strong password.</p>
        </div>
        <a href="{{ route('account.notifications') }}" class="text-xs font-bold px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800">🔔 Notification Center</a>
    </div>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-900 font-semibold">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-900 space-y-1">
            @foreach($errors->all() as $e)<div>• {{ $e }}</div>@endforeach
        </div>
    @endif

    @if(session('new_backup_codes'))
        <div class="rounded-2xl bg-amber-50 border-2 border-amber-400 p-5 space-y-3">
            <h2 class="font-extrabold text-amber-950">⚠️ Save Your 10 Single-Use Backup Codes Now</h2>
            <p class="text-xs text-amber-900">These codes are shown only once. Store them offline in case you lose access to your authenticator app.</p>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                @foreach(session('new_backup_codes') as $bc)
                    <code class="px-3 py-2 rounded-lg bg-white border border-amber-300 text-center font-mono font-bold text-xs text-slate-900">{{ $bc }}</code>
                @endforeach
            </div>
        </div>
    @endif

    {{-- TOTP 2FA Panel --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-extrabold text-slate-900">Two-Factor Authentication (TOTP)</h2>
            <span class="px-3 py-1 rounded-full text-xs font-bold {{ $user->two_factor_enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                {{ $user->two_factor_enabled ? '✓ ENABLED' : 'NOT ENABLED' }}
            </span>
        </div>

        @if(! $user->two_factor_enabled)
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                <div class="flex flex-col items-center p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    @if($qrUri)
                        <img src="{{ $qrUri }}" alt="Authenticator QR Code" class="w-44 h-44 rounded-lg bg-white p-2 border border-slate-200" draggable="false">
                    @endif
                    <div class="text-[11px] text-slate-500">Manual Setup Secret Key:</div>
                    <code class="px-3 py-1 rounded bg-white border border-slate-200 font-mono text-xs font-bold tracking-widest">{{ $pendingSecret }}</code>
                </div>
                <form method="POST" action="{{ route('account.security.2fa.enable') }}" class="space-y-4">
                    @csrf
                    <p class="text-sm text-slate-600">Scan the QR code with Google Authenticator, Authy, 1Password, or Microsoft Authenticator, then enter the current 6-digit code below.</p>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">6-Digit Authenticator Code</label>
                        <input type="text" name="code" inputmode="numeric" maxlength="6" required placeholder="123456" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 font-mono text-lg tracking-widest">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Fallback Recovery Channel</label>
                        <select name="recovery_channel" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="email">Email OTP Fallback</option>
                            <option value="sms">Phone SMS OTP Fallback</option>
                        </select>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm">
                        Confirm &amp; Enable 2FA
                    </button>
                </form>
            </div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-sm">
                <div>
                    <div class="font-bold text-emerald-900">Your account is protected with TOTP 2FA.</div>
                    <div class="text-xs text-emerald-800">Remaining unused backup codes: <strong>{{ $remainingBackup }} / 10</strong> · Fallback: {{ strtoupper((string) ($user->two_factor_recovery_channel ?: 'email')) }}</div>
                </div>
                <form method="POST" action="{{ route('account.security.2fa.backup') }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs">Regenerate 10 Backup Codes</button>
                </form>
            </div>

            <form method="POST" action="{{ route('account.security.2fa.disable') }}" class="flex flex-wrap items-end gap-3 pt-2 border-t border-slate-100" data-confirm="Disable Two-Factor Authentication on your account?">
                @csrf
                <div class="flex-1 min-w-[220px]">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Confirm Current Password to Disable 2FA</label>
                    <input type="password" name="current_password" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs">Disable 2FA</button>
            </form>
        @endif
    </div>

    {{-- Change Password Panel (Enforces history of last 5 + strength meter + generator) --}}
    <form method="POST" action="{{ route('account.security.password.policy') }}" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
        @csrf
        <h2 class="text-lg font-extrabold text-slate-900">Change Password</h2>
        <p class="text-xs text-slate-500">Protected against reuse of your last {{ \App\Models\Setting::getValue('security.password_history_count', 5) }} passwords.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Current Password</label>
                <input type="password" name="current_password" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">New Password</label>
                <input type="password" name="password" data-strength required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Confirm New Password</label>
                <input type="password" name="password_confirmation" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm">Update Password</button>
    </form>
</div>
@endsection
