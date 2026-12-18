{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'User Creation Settings & User Types Registry')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">User Creation Settings &amp; Types Registry</h1>
            <p class="text-xs text-slate-600">Customize EN/SW account-invitation templates, password strength, verification defaults, hourly rate limits and the extensible user-role matrix.</p>
        </div>
        <a href="{{ route('admin.users.create-hub') }}" class="px-4 py-2 rounded-xl bg-[#dc2626] text-white text-xs font-black">
            ← Back to Create Users Hub
        </a>
    </div>

    {{-- Settings & EN/SW Welcome Templates --}}
    <form method="POST" action="{{ route('admin.settings.user-creation.save') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
        @csrf
        <h2 class="text-base font-black text-slate-900">✉️ Welcome Email Templates &amp; Defaults</h2>
        <div class="text-[11px] bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-700">
            <strong>Available Variables:</strong>
            <code>{name}</code> <code>{email}</code> <code>{password}</code> <code>{user_type}</code> <code>{login_url}</code>
            <code>{expiry_date}</code> <code>{company_name}</code> <code>{support_email}</code> <code>{support_whatsapp}</code> <code>{agent_extras}</code>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Welcome Email Subject</label>
            <input type="text" name="welcome_email_subject" value="{{ $settings->welcome_email_subject }}" required
                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold">
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">English HTML Template (EN)</label>
                <textarea name="welcome_email_template" rows="9" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">{{ $settings->welcome_email_template }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Kiswahili HTML Template (SW)</label>
                <textarea name="welcome_email_template_sw" rows="9" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">{{ $settings->welcome_email_template_sw }}</textarea>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 pt-2">
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Password Length</label>
                <input type="number" name="password_length" min="10" max="32" value="{{ $settings->password_length }}" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Default Expiry (Days)</label>
                <input type="number" name="default_account_expiry_days" min="1" max="365" value="{{ $settings->default_account_expiry_days }}" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Max Creations / Hour</label>
                <input type="number" name="max_creations_per_hour" min="1" max="5000" value="{{ $settings->max_creations_per_hour }}" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Referral Partner Discount %</label>
                <input type="number" step="0.5" name="default_agent_coupon_percent" min="1" max="80" value="{{ $settings->default_agent_coupon_percent }}" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs font-semibold text-slate-700 pt-1">
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="default_otp_bypass" value="1" @checked($settings->default_otp_bypass)> Default OTP Verified</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="default_force_password_change" value="1" @checked($settings->default_force_password_change)> Force 1st-Login PW Change</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="default_send_welcome_email" value="1" @checked($settings->default_send_welcome_email)> Send Welcome Email</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="default_send_welcome_sms" value="1" @checked($settings->default_send_welcome_sms)> Send Welcome SMS</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="default_send_welcome_whatsapp" value="1" @checked($settings->default_send_welcome_whatsapp)> Send WhatsApp</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="auto_generate_referral_code" value="1" @checked($settings->auto_generate_referral_code)> Auto Referral Code</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="auto_generate_agent_coupon" value="1" @checked($settings->auto_generate_agent_coupon)> Auto Referral Discount</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="require_2fa_for_bulk" value="1" @checked($settings->require_2fa_for_bulk)> Require 2FA for Bulk</label>
        </div>

        <div class="flex items-center justify-between pt-2">
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">
                Save User Creation Settings
            </button>
        </div>
    </form>

    {{-- Test Welcome Email --}}
    <form method="POST" action="{{ route('admin.settings.user-creation.test-email') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-end gap-3">
        @csrf
        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Send Test Welcome Email</label>
            <input type="email" name="test_email" required placeholder="admin@remitova.co.ke" class="px-3 py-2 rounded-xl border border-slate-300 text-xs w-64">
        </div>
        <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Language</label>
            <select name="locale" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
                <option value="en">English</option>
                <option value="sw">Kiswahili</option>
            </select>
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-extrabold">📨 Send Test</button>
    </form>

    {{-- User Types Permissions Matrix --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200">
            <h2 class="text-base font-black text-slate-900">🗂️ Extensible User Types &amp; Permissions Matrix</h2>
            <p class="text-xs text-slate-500">Note: Referral partners have <strong>no public profile</strong>; role-specific permissions are enforced by the platform.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr>
                        <th class="px-4 py-3">User Type</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">KYC</th>
                        <th class="px-4 py-3">Public Profile</th>
                        <th class="px-4 py-3">Commission / Coupon</th>
                        <th class="px-4 py-3">WHT %</th>
                        <th class="px-4 py-3">Login Redirect</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($userTypes as $ut)
                        <tr>
                            <td class="px-4 py-2.5 font-black">{{ $ut->icon }} {{ $ut->name }} <div class="text-[10px] text-slate-400 font-normal">{{ $ut->slug }}</div></td>
                            <td class="px-4 py-2.5"><code>{{ $ut->role }}</code></td>
                            <td class="px-4 py-2.5">{{ $ut->requires_kyc ? '✅ Required' : '—' }}</td>
                            <td class="px-4 py-2.5">{{ $ut->has_public_profile ? '🌐 Public' : '🔒 Private Only' }}</td>
                            <td class="px-4 py-2.5">{{ $ut->can_earn_commission ? '💰 Yes' : '—' }} {{ $ut->has_coupon ? '+ 🎟️ Coupon' : '' }}</td>
                            <td class="px-4 py-2.5 font-bold">{{ number_format((float) $ut->withholding_tax_percent, 1) }}%</td>
                            <td class="px-4 py-2.5 font-mono text-[11px]">{{ $ut->redirect_after_login }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Add / Update Custom User Type --}}
    <form method="POST" action="{{ route('admin.settings.user-creation.types.save') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
        @csrf
        <h3 class="text-sm font-black text-slate-900">➕ Add or Update User Type</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <input type="text" name="name" required placeholder="Type Name (e.g. Cloud Services Partner)" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="text" name="role" required placeholder="Role slug (e.g. user or business client)" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="text" name="redirect_after_login" required value="/account/dashboard" placeholder="Redirect path" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="number" step="0.5" name="withholding_tax_percent" required value="0" placeholder="WHT %" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="number" name="inquiry_rate_limit_daily" required value="50" placeholder="Daily limit" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="text" name="icon" value="👤" placeholder="Emoji icon" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="text" name="description" placeholder="Short description" class="px-3 py-2 rounded-xl border border-slate-300 text-xs col-span-2">
        </div>
        <div class="flex flex-wrap gap-4 text-xs font-semibold">
            <label><input type="checkbox" name="requires_kyc" value="1"> Requires KYC</label>
            <label><input type="checkbox" name="has_public_profile" value="1"> Has Public Profile</label>
            <label><input type="checkbox" name="can_earn_commission" value="1"> Earns Commission</label>
            <label><input type="checkbox" name="has_coupon" value="1"> Has Coupon</label>
            <label><input type="checkbox" name="is_active" value="1" checked> Active</label>
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-black">Save User Type</button>
    </form>
</div>
@endsection
