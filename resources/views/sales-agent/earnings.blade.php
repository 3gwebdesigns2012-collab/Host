{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Referral Earnings Ledger — Partner Portal')

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-7xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        <div class="bg-white rounded-2xl border overflow-x-auto">
            <div class="p-4 border-b flex items-center justify-between">
                <h2 class="text-sm font-black">💰 Commission Earnings Ledger ({{ $settings->withholding_tax_percent }}% WHT Deducted)</h2>
                <div class="flex gap-1.5 text-xs">
                    @foreach(['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'paid' => 'Paid'] as $k => $l)
                        <a href="{{ route('sales-agent.earnings', ['status' => $k]) }}" class="px-2.5 py-1 rounded-lg font-bold {{ $status === $k ? 'bg-[#0b1325] text-white' : 'bg-slate-100 text-slate-700' }}">{{ $l }}</a>
                    @endforeach
                </div>
            </div>
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Event / Note</th><th class="px-4 py-3">Gross Comm</th><th class="px-4 py-3">WHT ({{ $settings->withholding_tax_percent }}%)</th><th class="px-4 py-3">Net KES</th><th class="px-4 py-3">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($earnings as $e)
                        <tr>
                            <td class="px-4 py-3 text-slate-500">{{ $e->created_at?->format('d M Y') }}</td>
                            <td class="px-4 py-3"><div class="font-black">{{ $e->event_key }}</div><div class="text-[10px] text-slate-500">{{ $e->notes }}</div></td>
                            <td class="px-4 py-3">KES {{ number_format((float) $e->commission_amount, 2) }}</td>
                            <td class="px-4 py-3 text-red-600">-KES {{ number_format((float) $e->wht_amount, 2) }}</td>
                            <td class="px-4 py-3 font-black text-emerald-700">KES {{ number_format((float) $e->net_amount, 2) }}</td>
                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-100">{{ $e->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">No earnings yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t">{{ $earnings->links() }}</div>
        </div>
    </div>
</div>
@endsection
