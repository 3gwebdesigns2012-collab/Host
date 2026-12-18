{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'User Profile: '.$user->name)
@section('heading', 'User Profile — '.$user->name)

@section('content')
@php
    $accountRoleLabels = [
        'organization' => 'Organization account', 'dealer' => 'Organization account', 'agent' => 'Implementation partner',
        'sales_agent' => 'Services referral partner', 'technical_specialist' => 'IT service specialist', 'mechanic' => 'IT service specialist',
        'consultant' => 'IT consultant', 'technology_assessor' => 'Technology assessor', 'valuer' => 'Technology assessor',
        'solutions_partner' => 'Solutions partner', 'insurance_agent' => 'Solutions partner', 'support_staff' => 'Support staff',
        'super_admin' => 'Super administrator',
    ];
@endphp
<!-- Quick Status Controls -->
<div class="bg-white rounded-2xl border border-slate-200 p-5 mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3.5">
        @if($user->avatarUrl())
            <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="w-14 h-14 rounded-full object-cover border-2 {{ $user->isOnline(5) ? 'border-emerald-500' : 'border-slate-200' }}">
        @else
            <span class="w-14 h-14 rounded-full bg-[#0b1325] text-white font-black text-lg flex items-center justify-center border-2 {{ $user->isOnline(5) ? 'border-emerald-500' : 'border-slate-200' }}">{{ $user->initials() }}</span>
        @endif
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-extrabold text-slate-900">{{ $user->name }}</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-slate-900 text-white">{{ $accountRoleLabels[$user->role] ?? ucfirst(str_replace('_', ' ', $user->role)) }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase {{ ($user->status === 'active' && !$user->is_banned) ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">{{ $user->is_banned ? 'banned' : $user->status }}</span>
                @if($user->isOnline(5))
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-600 text-white">● ONLINE NOW</span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1">
                {{ $user->email }} • {{ $user->phone ?: 'No phone' }} • Joined {{ optional($user->created_at)->format('d M Y') }} • {{ $remitovaOrdersCount }} service orders
                @if($user->last_login_at) • Last login: <strong class="text-slate-700">{{ $user->last_login_at->format('d M Y, H:i') }}</strong> ({{ $user->last_login_ip ?: 'N/A' }})@endif
                @if($user->last_seen_at) • Seen {{ $user->last_seen_at->diffForHumans() }}@endif
            </p>
        </div>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-bold">
        <form method="POST" action="{{ route('admin.users.activate', $user->id) }}">@csrf @method('PATCH')<button class="bg-emerald-600 text-white px-3 py-2 rounded-lg hover:bg-emerald-700">✓ Activate</button></form>
        <form method="POST" action="{{ route('admin.users.verify-account', $user->id) }}">@csrf @method('PATCH')<button class="bg-sky-600 text-white px-3 py-2 rounded-lg hover:bg-sky-700">🛡 Verify OTP &amp; KYC</button></form>
        <form method="POST" action="{{ route('admin.users.suspend', $user->id) }}">@csrf @method('PATCH')<button class="bg-amber-500 text-white px-3 py-2 rounded-lg hover:bg-amber-600">⏸ Suspend</button></form>
        <form method="POST" action="{{ route('admin.users.ban-account', $user->id) }}">@csrf @method('PATCH')<button class="bg-red-600 text-white px-3 py-2 rounded-lg hover:bg-red-700">🚫 Ban</button></form>
        @if($user->id !== auth()->id())
            @if(! $user->isAdmin())
                <div x-data="{ impOpen: false }" class="inline">
                    <button type="button" @click="impOpen = true" class="bg-slate-900 text-white px-3 py-2 rounded-lg hover:bg-slate-700">👤 Impersonate</button>
                    <div x-show="impOpen" x-cloak class="fixed inset-0 z-[100] bg-slate-950/70 flex items-center justify-center p-4">
                        <form method="POST" action="{{ route('admin.users.impersonate', $user->id) }}" class="bg-white text-slate-900 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                            @csrf
                            <h3 class="text-base font-black text-red-700">⚠ Audited Impersonation Warning</h3>
                            <p class="text-xs text-slate-600">You are about to view the platform as <strong>{{ $user->name }}</strong> ({{ $user->email }}). Session auto-expires after {{ \App\Models\Setting::getValue('security.impersonation_timeout_minutes', 30) }} min and blocks password, email, 2FA, payment &amp; delete actions.</p>
                            <div>
                                <label class="block text-xs font-bold mb-1">Mandatory Support Reason *</label>
                                <input type="text" name="reason" required minlength="5" maxlength="300" placeholder="e.g. Ticket #1042 — verify service access issue" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-normal">
                            </div>
                            <label class="flex items-center gap-2 text-xs font-bold">
                                <input type="checkbox" name="read_only" value="1" checked> Start in READ-ONLY safe mode (recommended)
                            </label>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" @click="impOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 text-xs">Cancel</button>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white text-xs font-extrabold">Start Audited Session</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
            <form method="POST" action="{{ route('admin.users.destroy', $user->id) }}" onsubmit="return confirm('Soft-delete this user?')">@csrf @method('DELETE')<button class="border border-red-300 text-red-700 px-3 py-2 rounded-lg hover:bg-red-50">Delete</button></form>
        @endif
    </div>
</div>

<!-- Full Profile Editor -->
<form method="POST" action="{{ route('admin.users.update', $user->id) }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 mb-6 space-y-5 text-xs">
    @csrf @method('PUT')
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
        <h3 class="text-sm font-extrabold text-slate-900">Edit Account & Organization Details</h3>
        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 text-white font-bold cursor-pointer">
                <span>📷 Upload Profile Photo</span>
                <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp,.gif" class="hidden">
            </label>
            @if($user->avatarUrl())
                <label class="inline-flex items-center gap-1 text-red-600 font-bold cursor-pointer"><input type="checkbox" name="remove_avatar" value="1"> Remove photo</label>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div><label class="block font-bold mb-1">Full Name *</label><input type="text" name="name" value="{{ old('name', $user->name) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Email *</label><input type="email" name="email" value="{{ old('email', $user->email) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Phone</label><input type="text" name="phone" value="{{ old('phone', $user->phone) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">WhatsApp Number</label><input type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $user->whatsapp_number) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div>
            <label class="block font-bold mb-1">Role *</label>
            @php $editableRole = ['dealer' => 'organization', 'mechanic' => 'technical_specialist', 'valuer' => 'technology_assessor', 'insurance_agent' => 'solutions_partner'][$user->role] ?? $user->role; @endphp
            <select name="role" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                @foreach(['user', 'agent', 'organization', 'sales_agent', 'technical_specialist', 'consultant', 'technology_assessor', 'solutions_partner', 'analyst', 'support', 'support_staff', 'moderator', 'admin', 'super_admin'] as $r)
                    <option value="{{ $r }}" {{ old('role', $editableRole) === $r ? 'selected' : '' }}>{{ $accountRoleLabels[$r] ?? ucfirst(str_replace('_', ' ', $r)) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block font-bold mb-1">Account Status *</label>
            <select name="status" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                @foreach(['active', 'pending', 'suspended', 'banned'] as $s)
                    <option value="{{ $s }}" {{ old('status', $user->status) === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
        </div>
        <div><label class="block font-bold mb-1">Business / Organization Name</label><input type="text" name="organization_name" value="{{ old('organization_name', $user->organization_name) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Workspace Slug</label><input type="text" name="slug" value="{{ old('slug', $user->slug) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div>
            <label class="block font-bold mb-1">KYC Status *</label>
            <select name="kyc_status" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                @foreach(['unverified', 'pending', 'verified', 'rejected'] as $k)
                    <option value="{{ $k }}" {{ old('kyc_status', $user->kyc_status ?? 'unverified') === $k ? 'selected' : '' }}>{{ ucfirst($k) }}</option>
                @endforeach
            </select>
        </div>
        <div><label class="block font-bold mb-1">Business Reg No.</label><input type="text" name="business_reg_no" value="{{ old('business_reg_no', $user->business_reg_no) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">KRA PIN</label><input type="text" name="kra_pin" value="{{ old('kra_pin', $user->kra_pin) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Masked ID / Passport</label><input type="text" name="national_id_masked" value="{{ old('national_id_masked', $user->national_id_masked) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div>
            <label class="block font-bold mb-1">County</label>
            <select name="county" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                @foreach($counties as $c)
                    <option value="{{ $c }}" {{ old('county', $user->county) === $c ? 'selected' : '' }}>{{ $c }}</option>
                @endforeach
            </select>
        </div>
        <div><label class="block font-bold mb-1">Town</label><input type="text" name="town" value="{{ old('town', $user->town) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Physical Address</label><input type="text" name="address" value="{{ old('address', $user->address) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Wallet Balance (account currency)</label><input type="number" step="0.01" name="wallet_balance" value="{{ old('wallet_balance', $user->wallet_balance) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div><label class="block font-bold mb-1">Reset Password (optional)</label><input type="password" name="new_password" placeholder="Leave blank to keep current" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div class="md:col-span-3"><label class="block font-bold mb-1">Suspension / Ban Reason</label><input type="text" name="suspension_reason" value="{{ old('suspension_reason', $user->suspension_reason) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
        <div class="md:col-span-3"><label class="block font-bold mb-1">Organization / Service Profile</label><textarea name="bio" rows="3" class="w-full border border-slate-300 rounded-xl px-3 py-2 tinymce-editor">{{ old('bio', $user->bio) }}</textarea></div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-4 pt-3 border-t border-slate-100">
        <div class="flex gap-5 font-semibold">
            <label class="flex items-center gap-2"><input type="checkbox" name="is_verified" value="1" {{ $user->is_verified ? 'checked' : '' }}> Verified Badge</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="mark_account_verified" value="1" {{ $user->isAccountVerified() ? 'checked' : '' }}> Unified Account OTP Verified</label>
        </div>
        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold px-6 py-2.5 rounded-xl">Save Full User Profile →</button>
    </div>
</form>

<!-- Remitova Service Orders & Recent SMS Logs -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">Recent Remitova Orders ({{ $remitovaOrdersCount }})</h3>
        <div class="divide-y divide-slate-100">
            @forelse($remitovaOrders as $order)
                <div class="py-2.5 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-slate-900">{{ $order->service_name ?: 'Service request' }} · {{ $order->number }}</p>
                        <p class="text-[11px] text-slate-500">{{ date('d M Y', strtotime((string) $order->created_at)) }}</p>
                    </div>
                </div>
            @empty
                <p class="text-slate-500 py-4">No Remitova service orders for this account.</p>
            @endforelse
        </div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <h3 class="text-sm font-extrabold text-slate-900 mb-3">Recent SMS Logs</h3>
        <div class="divide-y divide-slate-100">
            @forelse($smsLogs as $sms)
                <div class="py-2.5">
                    <div class="flex justify-between"><span class="font-bold">{{ $sms->type }} • {{ strtoupper($sms->provider) }}</span><span class="text-[10px] uppercase font-bold text-emerald-700">{{ $sms->status }}</span></div>
                    <p class="text-slate-600 mt-0.5">{{ $sms->message }}</p>
                </div>
            @empty
                <p class="text-slate-500 py-4">No SMS messages recorded for this phone number.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
