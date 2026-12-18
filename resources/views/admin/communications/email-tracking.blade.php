{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Email Open Tracking Logs')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">👁 Outbound Email Open Tracking</h1>
            <p class="text-sm text-slate-500">Logs IP address, location, device/client &amp; exact minutes after sending. Automatically alerts Admin Alert Email on first open — <strong>Admin opens are never tracked.</strong></p>
        </div>
        <div class="flex gap-2 text-xs font-bold">
            <span class="px-3 py-1.5 rounded-xl bg-slate-900 text-white">Sent: {{ number_format($stats['total_sent']) }}</span>
            <span class="px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-900">Opened: {{ number_format($stats['total_opened']) }}</span>
            <span class="px-3 py-1.5 rounded-xl bg-sky-100 text-sky-900">Avg Open: {{ $stats['avg_minutes'] }} min</span>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm overflow-x-auto space-y-4">
        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="py-2 pr-3">Recipient</th>
                    <th class="py-2 pr-3">Subject</th>
                    <th class="py-2 pr-3">Sent</th>
                    <th class="py-2 pr-3">Opens</th>
                    <th class="py-2 pr-3">Min After Sent</th>
                    <th class="py-2 pr-3">IP &amp; Location</th>
                    <th class="py-2 pr-3">Device / Client</th>
                    <th class="py-2">Admin Alerted</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $log)
                    <tr>
                        <td class="py-2.5 pr-3 font-bold text-slate-900">{{ $log->recipient_email }}</td>
                        <td class="py-2.5 pr-3">{{ \Illuminate\Support\Str::limit((string) $log->subject, 48) }}</td>
                        <td class="py-2.5 pr-3 text-slate-500">{{ $log->sent_at?->format('M d, H:i') }}</td>
                        <td class="py-2.5 pr-3">
                            <span class="px-2 py-0.5 rounded-full font-bold {{ $log->open_count > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                {{ $log->open_count > 0 ? $log->open_count.'× Opened' : 'Unopened' }}
                            </span>
                        </td>
                        <td class="py-2.5 pr-3 font-mono">{{ $log->minutes_to_first_open !== null ? $log->minutes_to_first_open.' min' : '—' }}</td>
                        <td class="py-2.5 pr-3">
                            @if($log->last_open_ip)
                                <div class="font-mono">{{ $log->last_open_ip }}</div>
                                <div class="text-slate-500">{{ $log->last_open_location }}</div>
                            @else — @endif
                        </td>
                        <td class="py-2.5 pr-3 text-slate-600">{{ $log->last_open_device ?: '—' }}</td>
                        <td class="py-2.5">{{ $log->admin_notified ? '✅ Yes' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-slate-400">No tracked outbound emails yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div>{{ $logs->links() }}</div>
    </div>
</div>
@endsection
