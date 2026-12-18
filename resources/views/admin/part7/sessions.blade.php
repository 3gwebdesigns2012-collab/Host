{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Active Sessions & Queue Console')
@section('heading', 'Active Sessions, Revocation & Queue Monitor (Pillar CI)')

@section('content')
<div class="space-y-5 text-xs">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white border rounded-2xl p-4"><span class="text-slate-500 font-bold">Stored DB Sessions</span><p class="text-2xl font-black mt-1">{{ $sessions->count() }}</p></div>
        <div class="bg-white border rounded-2xl p-4"><span class="text-sky-700 font-bold">Queued Background Jobs</span><p class="text-2xl font-black text-sky-700 mt-1">{{ $queuedJobs }}</p></div>
        <div class="bg-white border rounded-2xl p-4"><span class="text-red-700 font-bold">Failed Queue Jobs</span><p class="text-2xl font-black text-red-700 mt-1">{{ $failedJobs }}</p></div>
    </div>

    <div class="flex flex-wrap gap-2 font-bold">
        <a href="{{ route('admin.users.online') }}" class="px-4 py-2 rounded-xl bg-emerald-600 text-white">🟢 Live Online Users</a>
        <a href="{{ route('admin.cron.index') }}" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white">⏱️ Cron Jobs Console</a>
        <form method="POST" action="{{ route('admin.system.optimize-cache') }}">@csrf<button class="px-4 py-2 rounded-xl bg-sky-600 text-white">⚡ Refresh App Caches</button></form>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-slate-50 border-b text-[10px] uppercase text-slate-500">
                <tr><th class="px-4 py-2.5">User</th><th class="px-4 py-2.5">IP</th><th class="px-4 py-2.5">User Agent</th><th class="px-4 py-2.5">Last Activity</th><th class="px-4 py-2.5 text-right">Action</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sessions as $s)
                    <tr>
                        <td class="px-4 py-2 font-bold">{{ $s->name ?: 'Guest' }} <span class="text-slate-400 font-normal">{{ $s->email }}</span></td>
                        <td class="px-4 py-2 font-mono">{{ $s->ip_address ?: '—' }}</td>
                        <td class="px-4 py-2 text-slate-500 truncate max-w-xs">{{ \Illuminate\Support\Str::limit((string) $s->user_agent, 65) }}</td>
                        <td class="px-4 py-2">{{ date('d M Y H:i', (int) $s->last_activity) }}</td>
                        <td class="px-4 py-2 text-right">
                            <form method="POST" action="{{ route('admin.part7.sessions.revoke', $s->id) }}" onsubmit="return confirm('Revoke this session?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 font-bold hover:underline">Revoke</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">No active database sessions (or session driver is array/file).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
