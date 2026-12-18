{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Online Users Monitor')
@section('heading', 'Live Online Users & Recent Logins')

@section('content')
<div class="space-y-6 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-emerald-400 font-black uppercase text-[11px]">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                Real-Time Presence (Throttled 2-min MySQL Heartbeat)
            </div>
            <h2 class="text-2xl font-black mt-1">{{ $onlineUsers->total() }} User(s) Online <span class="text-sm font-semibold text-slate-300">(last {{ $windowMinutes }} min)</span></h2>
            <div class="flex flex-wrap gap-2 mt-2">
                @foreach($byRole as $r => $cnt)
                    <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-white font-bold uppercase text-[10px]">{{ $r }}: {{ $cnt }}</span>
                @endforeach
            </div>
        </div>
        <div class="flex flex-wrap gap-2 font-bold">
            @foreach([5 => '5 min', 15 => '15 min', 60 => '1 hr', 1440 => '24 hrs'] as $mins => $lbl)
                <a href="{{ route('admin.users.online', ['minutes' => $mins]) }}"
                   class="px-3.5 py-2 rounded-xl {{ $windowMinutes === $mins ? 'bg-[#dc2626] text-white' : 'bg-white/10 hover:bg-white/20 text-white' }}">{{ $lbl }}</a>
            @endforeach
            <a href="{{ route('admin.users.index') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white">All Users →</a>
        </div>
    </div>

    <!-- Currently Online Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-black text-sm text-slate-900">🟢 Currently Active Sessions</h3>
            <span class="text-[11px] text-slate-500">Updated {{ now()->format('d M Y, H:i:s') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-slate-50 border-b text-[11px] uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">User</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Current Page</th>
                        <th class="px-4 py-3">Last Activity</th>
                        <th class="px-4 py-3">Last Logged In</th>
                        <th class="px-4 py-3">IP Address</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($onlineUsers as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    @if($u->avatarUrl())
                                        <img src="{{ $u->avatarUrl() }}" alt="{{ $u->name }}" class="w-8 h-8 rounded-full object-cover border-2 border-emerald-500">
                                    @else
                                        <span class="w-8 h-8 rounded-full bg-[#0b1325] text-white text-[10px] font-black flex items-center justify-center border-2 border-emerald-500">{{ $u->initials() }}</span>
                                    @endif
                                    <div>
                                        <a href="{{ route('admin.users.show', $u->id) }}" class="font-extrabold text-slate-900 hover:text-[#dc2626]">{{ $u->name }}</a>
                                        <div class="text-[11px] text-slate-500">{{ $u->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-100">{{ $u->role }}</span></td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-700">{{ $u->last_seen_path ?: '/' }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 text-emerald-700 font-bold">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    {{ $u->last_seen_at?->diffForHumans() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $u->last_login_at?->format('d M Y, H:i') ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-500">{{ $u->last_login_ip ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.users.show', $u->id) }}" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-bold">Profile</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No users active within the last {{ $windowMinutes }} minutes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $onlineUsers->links() }}</div>
    </div>

    <!-- Recent Login History -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 font-black text-sm text-slate-900">🕒 Latest 20 User Logins</div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-slate-50 border-b text-[11px] uppercase text-slate-500">
                    <tr><th class="px-4 py-2.5">User</th><th class="px-4 py-2.5">Role</th><th class="px-4 py-2.5">Last Login Date &amp; Time</th><th class="px-4 py-2.5">IP</th><th class="px-4 py-2.5">Presence</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentLogins as $rl)
                        <tr>
                            <td class="px-4 py-2.5 font-bold"><a href="{{ route('admin.users.show', $rl->id) }}" class="hover:text-[#dc2626]">{{ $rl->name }}</a> <span class="text-slate-400 font-normal">({{ $rl->email }})</span></td>
                            <td class="px-4 py-2.5 uppercase font-bold text-[10px]">{{ $rl->role }}</td>
                            <td class="px-4 py-2.5">{{ $rl->last_login_at?->format('d M Y, H:i:s') }} <span class="text-slate-400">({{ $rl->last_login_at?->diffForHumans() }})</span></td>
                            <td class="px-4 py-2.5 font-mono text-[11px]">{{ $rl->last_login_ip ?: '—' }}</td>
                            <td class="px-4 py-2.5">
                                @if($rl->isOnline(5))
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800">● ONLINE</span>
                                @else
                                    <span class="text-slate-400 text-[11px]">Offline</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">No login timestamps recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
