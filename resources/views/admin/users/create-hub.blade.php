{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Admin User Creation Hub — Single & Bulk')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">Admin User Creation Hub</h1>
            <p class="text-xs text-slate-600">
                Create pre-verified (OTP-bypassed) accounts of ANY user type by email — single or bulk CSV. Strong 12-char passwords, welcome emails &amp; forced first-login password reset.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">
                Hourly Rate: {{ $rate['used'] }} / {{ $rate['limit'] }}
            </span>
            <a href="{{ route('admin.users.create-hub.template') }}" class="px-3 py-2 rounded-xl bg-white border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50">
                ⬇ CSV Template
            </a>
            <a href="{{ route('admin.users.create-hub.export') }}" class="px-3 py-2 rounded-xl bg-white border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50">
                📊 Export Log CSV
            </a>
            <a href="{{ route('admin.settings.user-creation') }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-extrabold">
                ⚙️ Email Templates &amp; User Types
            </a>
        </div>
    </div>

    {{-- One-time newly created credentials box --}}
    @if(! empty($lastCreatedCreds))
        <div class="p-4 sm:p-5 rounded-2xl bg-emerald-50 border-2 border-emerald-300 text-emerald-950 space-y-2">
            <div class="font-black text-sm">✅ Temporary Credentials Ready (Copy Now)</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div><span class="font-bold text-emerald-700">Email:</span> <code class="bg-white px-2 py-0.5 rounded font-black">{{ $lastCreatedCreds['email'] }}</code></div>
                <div><span class="font-bold text-emerald-700">Temp Password:</span> <code class="bg-white px-2 py-0.5 rounded font-black">{{ $lastCreatedCreds['password'] }}</code></div>
                <div><span class="font-bold text-emerald-700">Role:</span> <strong class="uppercase">{{ $lastCreatedCreds['role'] }}</strong></div>
                @if(! empty($lastCreatedCreds['agent_code']))
                    <div><span class="font-bold text-emerald-700">Partner Code:</span> <strong>{{ $lastCreatedCreds['agent_code'] }}</strong></div>
                    <div><span class="font-bold text-emerald-700">Referral Code:</span> <strong>{{ $lastCreatedCreds['referral_code'] }}</strong></div>
                    <div><span class="font-bold text-emerald-700">Referral Discount Code:</span> <code class="bg-white px-2 py-0.5 rounded font-black">{{ $lastCreatedCreds['coupon_code'] }}</code></div>
                @endif
            </div>
        </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Total Created</div><div class="text-xl font-black">{{ $stats['total'] }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Pending 1st Login</div><div class="text-xl font-black text-amber-600">{{ $stats['pending'] }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Active Users</div><div class="text-xl font-black text-emerald-600">{{ $stats['active'] }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Emails Opened</div><div class="text-xl font-black text-blue-600">{{ $stats['opened'] }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Expired Invites</div><div class="text-xl font-black text-red-600">{{ $stats['expired'] }}</div></div>
    </div>

    {{-- Two-Column Create Panels: Single + Bulk CSV --}}
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        {{-- Single User Form --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <h2 class="text-base font-black text-slate-900">➕ Create Single Pre-Verified User</h2>
            <form method="POST" action="{{ route('admin.users.create-hub.single') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Email Address *</label>
                        <input type="email" name="email" value="{{ old('email') }}" required placeholder="user@example.co.ke"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">User Type *</label>
                        <select name="user_type" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold">
                            @forelse($userTypes as $ut)
                                <option value="{{ $ut->slug }}" @selected(old('user_type') === $ut->slug)>{{ $ut->icon }} {{ $ut->name }}</option>
                            @empty
                                <option value="individual-client">Individual Client</option>
                                <option value="business-client">Business Client</option>
                                <option value="implementation-partner">Implementation Partner</option>
                                <option value="technology-specialist">Technical Specialist</option>
                                <option value="it-consultant">IT Consultant</option>
                                <option value="technology-assessor">Technology Assessor</option>
                                <option value="solutions-partner">Solutions Partner</option>
                                <option value="services-referral-partner">Services Referral Partner</option>
                                <option value="support">Support Staff</option>
                                <option value="admin">Administrator</option>
                            @endforelse
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Full Name (optional)</label>
                        <input type="text" name="full_name" value="{{ old('full_name') }}" placeholder="Auto-derived from email if blank"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Phone / WhatsApp (optional)</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" placeholder="2547XXXXXXXX"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">County</label>
                        <select name="county" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                            <option value="">-- Optional --</option>
                            @foreach($counties as $c)
                                <option value="{{ $c }}">{{ $c }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Welcome Language</label>
                        <select name="locale" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                            <option value="en">English (EN)</option>
                            <option value="sw">Kiswahili (SW)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Invite Expiry (Days)</label>
                        <input type="number" name="expiry_days" min="1" max="365" value="{{ $settings->default_account_expiry_days }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Custom Password (leave blank to auto-generate strong {{ $settings->password_length }}-char password)</label>
                    <input type="text" name="custom_password" placeholder="Auto-generated strong random password"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Internal Admin Notes</label>
                    <input type="text" name="notes" placeholder="e.g. Onboarded during a client discovery call"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-1 text-[11px] font-semibold text-slate-700">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="otp_bypass" value="1" @checked($settings->default_otp_bypass)> Pre-verify OTP</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="force_password_change" value="1" @checked($settings->default_force_password_change)> Force PW change</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_welcome_email" value="1" @checked($settings->default_send_welcome_email)> Welcome Email</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_welcome_sms" value="1" @checked($settings->default_send_welcome_sms)> Welcome SMS</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_welcome_whatsapp" value="1" @checked($settings->default_send_welcome_whatsapp)> WhatsApp</label>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white text-xs font-black">
                    Create Pre-Verified Account &amp; Send Credentials →
                </button>
            </form>
        </div>

        {{-- Bulk CSV / Paste Creation --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <h2 class="text-base font-black text-slate-900">📥 Bulk User Creation (CSV / Paste Emails)</h2>
            <form method="POST" action="{{ route('admin.users.create-hub.bulk') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Default User Type *</label>
                        <select name="default_user_type" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-semibold">
                            @foreach($userTypes as $ut)
                                <option value="{{ $ut->slug }}">{{ $ut->icon }} {{ $ut->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Default County (used when the row is blank)</label>
                        <select name="default_county" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                            @foreach($counties as $c)
                                <option value="{{ $c }}" @selected(old('default_county', 'Nairobi') === $c)>{{ $c }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Upload CSV File (optional)</label>
                        <input type="file" name="csv_file" accept=".csv,.txt"
                               class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Or Paste Emails / CSV Rows (<code>email, user_type, full_name, phone, county</code>)</label>
                    <textarea name="raw_emails" rows="6" placeholder="client@example.com, individual-client, Alex Mwangi, 254712000001, Nairobi&#10;partner@example.com, services-referral-partner, Grace Wanjiru, 254712000002, Kiambu"
                              class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-mono">{{ session('bulk_raw_text') }}</textarea>
                </div>
                <div class="flex flex-wrap gap-3 text-[11px] font-semibold text-slate-700">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="otp_bypass" value="1" checked> Pre-verify OTP</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="force_password_change" value="1" checked> Force PW change</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_welcome_email" value="1" checked> Send Welcome Email</label>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" formaction="{{ route('admin.users.create-hub.bulk-preview') }}"
                            class="flex-1 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-black">
                        👁 Preview Batch
                    </button>
                    <button type="submit" class="flex-1 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">
                        🚀 Create Valid Users
                    </button>
                </div>
            </form>

            @if(! empty($bulkPreview))
                <div class="border border-slate-200 rounded-xl overflow-x-auto max-h-52">
                    <table class="w-full text-[11px] text-left">
                        <thead class="bg-slate-50 font-black">
                            <tr><th class="px-2.5 py-1.5">Email</th><th class="px-2.5 py-1.5">Type</th><th class="px-2.5 py-1.5">County</th><th class="px-2.5 py-1.5">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($bulkPreview as $row)
                                <tr>
                                    <td class="px-2.5 py-1.5 font-mono">{{ $row['email'] }}</td>
                                    <td class="px-2.5 py-1.5">{{ $row['user_type'] }}</td>
                                    <td class="px-2.5 py-1.5">{{ $row['county'] ?: '—' }}</td>
                                    <td class="px-2.5 py-1.5">
                                        @if($row['valid'])
                                            <span class="text-emerald-700 font-bold">✓ Valid</span>
                                        @else
                                            <span class="text-red-600 font-bold">✕ {{ $row['error'] }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Audit Log Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="text-sm font-black text-slate-900">📜 Admin-Created Accounts Audit Log</h2>
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <input type="text" name="q" value="{{ $q }}" placeholder="Search email / name..." class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs">
                <select name="status" class="px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs">
                    <option value="">All Status</option>
                    @foreach(['pending','active','expired','revoked'] as $st)
                        <option value="{{ $st }}" @selected($statusFilter === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold">Filter</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">User</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">OTP / Email Open</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Expires / 1st Login</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($creations as $c)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="font-black text-slate-900">{{ $c->full_name ?: '—' }}</div>
                                <div class="text-[11px] text-slate-600">{{ $c->email }}</div>
                                @if($c->phone)<div class="text-[10px] text-slate-400">{{ $c->phone }}</div>@endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-800 font-bold text-[10px] uppercase">{{ $c->user_type }}</span>
                            </td>
                            <td class="px-4 py-3 text-[11px]">
                                @if($c->otp_verified_at)<span class="text-emerald-700 font-bold">✓ OTP Verified</span>@endif
                                <div class="text-[10px] text-slate-500">
                                    Email: {{ $c->welcome_email_sent_at ? 'Sent' : 'Not sent' }}
                                    @if($c->welcome_email_opened_at) · <span class="text-blue-700 font-bold">👁 Opened</span> @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase
                                    {{ $c->status === 'active' ? 'bg-emerald-100 text-emerald-800' : ($c->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                                    {{ $c->status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-[11px] text-slate-600">
                                @if($c->first_login_at)
                                    Signed in {{ $c->first_login_at->format('d M Y') }}
                                @else
                                    Exp: {{ $c->expires_at?->format('d M Y') ?? '—' }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                <form method="POST" action="{{ route('admin.users.create-hub.resend', $c) }}" class="inline">@csrf<button class="px-2 py-1 rounded bg-blue-100 text-blue-800 font-bold text-[10px]">Resend</button></form>
                                <form method="POST" action="{{ route('admin.users.create-hub.reset-password', $c) }}" class="inline">@csrf<button class="px-2 py-1 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">Reset PW</button></form>
                                @if($c->status !== 'revoked')
                                    <form method="POST" action="{{ route('admin.users.create-hub.revoke', $c) }}" class="inline">@csrf<button class="px-2 py-1 rounded bg-red-100 text-red-800 font-bold text-[10px]">Revoke</button></form>
                                @else
                                    <form method="POST" action="{{ route('admin.users.create-hub.reactivate', $c) }}" class="inline">@csrf<button class="px-2 py-1 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">Reactivate</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">No admin-created accounts logged yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $creations->links() }}</div>
    </div>
</div>
@endsection
