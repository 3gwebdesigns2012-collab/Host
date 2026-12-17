{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Admin Audit Log — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', '🛡️ Admin Settings & Configuration Audit Log')

@section('content')
<div class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('admin.audit-log.index') }}" class="flex flex-wrap gap-2 text-xs">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Search key, admin, value..." class="min-h-[38px] px-3 rounded-lg border border-slate-300">
            <select name="group" class="min-h-[38px] px-2.5 rounded-lg border border-slate-300">
                <option value="">All Groups</option>
                @foreach($logGroups as $g)
                    <option value="{{ $g }}" @selected(request('group') === $g)>{{ $g }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ request('from') }}" class="min-h-[38px] px-2.5 rounded-lg border border-slate-300">
            <input type="date" name="to" value="{{ request('to') }}" class="min-h-[38px] px-2.5 rounded-lg border border-slate-300">
            <button type="submit" class="min-h-[38px] px-4 rounded-lg bg-slate-900 text-white font-bold">Filter</button>
        </form>
        <a href="{{ route('admin.audit-log.export') }}" class="inline-flex items-center min-h-[38px] px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">⬇ Export CSV</a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 uppercase">
                    <tr>
                        <th class="px-4 py-3">Timestamp</th>
                        <th class="px-3 py-3">Admin</th>
                        <th class="px-3 py-3">Group / Key</th>
                        <th class="px-3 py-3">Action</th>
                        <th class="px-3 py-3">Old Value</th>
                        <th class="px-3 py-3">New Value</th>
                        <th class="px-3 py-3">IP Address</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($logs as $log)
                        <tr>
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-500">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td class="px-3 py-2.5 font-semibold">{{ $log->user_name ?? 'System' }} <span class="block text-[10px] text-slate-400">{{ $log->user_email }}</span></td>
                            <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded bg-slate-100 font-bold text-[10px]">{{ $log->group }}</span> <code class="block text-[11px] text-slate-900 mt-0.5">{{ $log->setting_key }}</code></td>
                            <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">{{ $log->action }}</span></td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-slate-500 max-w-[180px] truncate">{{ $log->old_value ?? '—' }}</td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-emerald-800 font-semibold max-w-[180px] truncate">{{ $log->new_value ?? '—' }}</td>
                            <td class="px-3 py-2.5 font-mono text-[10px] text-slate-500">{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No configuration changes logged yet. Update any setting in Fees, Features or API Keys to create an audit record.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div>{{ $logs->links() }}</div>
</div>
@endsection
