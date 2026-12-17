{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', $heading ?? 'Client & Business Accounts')
@section('heading', $heading ?? 'Client & Business Account Management')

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
<div class="flex flex-wrap items-center justify-between gap-3 mb-4 text-xs">
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.users.online') }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold shadow-sm">
            <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
            <span>{{ number_format($onlineCount ?? 0) }} Online Now — View Live Monitor →</span>
        </a>
        <a href="{{ route('admin.users.index', ['online' => ($onlineOnly ?? false) ? null : 1]) }}"
           class="px-3.5 py-2 rounded-xl font-bold border {{ ($onlineOnly ?? false) ? 'bg-[#0b1325] text-white border-[#0b1325]' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50' }}">
            {{ ($onlineOnly ?? false) ? '✓ Showing Online Only' : 'Filter Online Only' }}
        </a>
    </div>
    <span class="text-slate-500 font-semibold">Showing {{ $users->total() }} total account(s)</span>
</div>

<form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 mb-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
    <input type="text" name="q" value="{{ $q }}" placeholder="Search name, email, phone, organization, tax ID..." class="border border-slate-300 rounded-xl px-3 py-2 lg:col-span-2">
    <select name="role" class="border border-slate-300 rounded-xl px-3 py-2">
        <option value="">All Roles</option>
        @foreach(['admin', 'super_admin', 'moderator', 'support', 'support_staff', 'analyst', 'organization', 'agent', 'sales_agent', 'technical_specialist', 'consultant', 'technology_assessor', 'solutions_partner', 'user'] as $r)
            <option value="{{ $r }}" {{ $role === $r ? 'selected' : '' }}>{{ $accountRoleLabels[$r] ?? ucfirst(str_replace('_', ' ', $r)) }}</option>
        @endforeach
    </select>
    <select name="status" class="border border-slate-300 rounded-xl px-3 py-2">
        <option value="">All Statuses</option>
        @foreach(['active', 'suspended', 'banned', 'pending'] as $s)
            <option value="{{ $s }}" {{ $status === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
        @endforeach
    </select>
    <div class="flex gap-2">
        <button class="flex-1 bg-[#dc2626] text-white font-bold rounded-xl px-3 py-2">Filter</button>
        <a href="{{ route('admin.users.index') }}" class="bg-slate-100 text-slate-700 font-bold rounded-xl px-3 py-2">Reset</a>
    </div>
</form>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase text-[11px]">
                <tr>
                    <th class="px-4 py-3">User / Organization</th>
                    <th class="px-4 py-3">Contact</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Presence &amp; Last Login</th>
                    <th class="px-4 py-3">Account / Verification</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($users as $u)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                @if($u->avatarUrl())
                                    <img src="{{ $u->avatarUrl() }}" alt="{{ $u->name }}" class="w-8 h-8 rounded-full object-cover shrink-0 border {{ $u->isOnline(5) ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200' }}">
                                @else
                                    <span class="w-8 h-8 rounded-full bg-[#0b1325] text-white text-[10px] font-black flex items-center justify-center shrink-0 {{ $u->isOnline(5) ? 'ring-2 ring-emerald-400' : '' }}">{{ $u->initials() }}</span>
                                @endif
                                <div>
                                    <a href="{{ route('admin.users.show', $u->id) }}" class="font-extrabold text-slate-900 hover:text-[#dc2626]">{{ $u->name }}</a>
                                    @if($u->organization_name)<div class="text-[11px] text-slate-500">{{ $u->organization_name }}</div>@endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $u->email }}</div>
                            <div class="text-[11px] text-slate-500">{{ $u->phone ?: '—' }} • {{ $u->county }}</div>
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-100 text-slate-700">{{ $accountRoleLabels[$u->role] ?? ucfirst(str_replace('_', ' ', $u->role)) }}</span></td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($u->isOnline(5))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> ONLINE
                                </span>
                            @elseif($u->last_seen_at)
                                <span class="text-[10px] text-slate-400 font-semibold">Seen {{ $u->last_seen_at->diffForHumans() }}</span>
                            @endif
                            <div class="text-[11px] text-slate-700 font-semibold mt-0.5">
                                @if($u->last_login_at)
                                    {{ $u->last_login_at->format('d M Y, H:i') }}
                                @else
                                    <span class="text-slate-400 font-normal">Never logged in</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 space-y-0.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $u->isAccountVerified() ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $u->isAccountVerified() ? 'Verified' : 'Unverified OTP' }}</span>
                            @if($u->isOrganization())
                                <div class="text-[10px] text-slate-500">Business verification: <strong>{{ strtoupper($u->kyc_status ?? 'unverified') }}</strong></div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ ($u->status === 'active' && !$u->is_banned) ? 'bg-emerald-100 text-emerald-800' : ($u->status === 'suspended' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                                {{ $u->is_banned ? 'banned' : ($u->status ?? 'active') }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                            <a href="{{ route('admin.users.show', $u->id) }}" class="bg-slate-900 text-white px-2.5 py-1 rounded-lg font-bold hover:bg-slate-700">Open Profile</a>
                            @if($u->status !== 'active' || $u->is_banned)
                                <form method="POST" action="{{ route('admin.users.activate', $u->id) }}" class="inline">@csrf @method('PATCH')<button class="text-emerald-700 font-bold hover:underline">Activate</button></form>
                            @else
                                <form method="POST" action="{{ route('admin.users.suspend', $u->id) }}" class="inline">@csrf @method('PATCH')<button class="text-amber-700 font-bold hover:underline">Suspend</button></form>
                                <form method="POST" action="{{ route('admin.users.ban-account', $u->id) }}" class="inline">@csrf @method('PATCH')<button class="text-red-600 font-bold hover:underline">Ban</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No accounts matched.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4 border-t border-slate-100">{{ $users->links() }}</div>
</div>
@endsection
