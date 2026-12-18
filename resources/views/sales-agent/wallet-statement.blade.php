{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Wallet Statement '.$agent->agent_code.' — '.$brand['trade_name'])

@section('content')
<section class="max-w-4xl mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-lg p-8 space-y-6">
        <div class="flex items-start justify-between border-b-2 border-[#0b1325] pb-4">
            <div>
                <h1 class="text-2xl font-black text-[#0b1325]">Official Referral Partner Wallet Statement</h1>
                <p class="text-xs text-slate-500">{{ $brand['company_legal_name'] }} · Generated {{ now()->format('d M Y, H:i') }}</p>
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-extrabold">🖨 Print / Save PDF</button>
        </div>

        <div class="grid grid-cols-3 gap-4 text-xs bg-slate-50 p-4 rounded-xl">
            <div><span class="text-slate-500">Agent:</span> <strong class="block">{{ $agent->user?->name }} ({{ $agent->agent_code }})</strong></div>
            <div><span class="text-slate-500">Current Balance:</span> <strong class="block text-emerald-700">{{ $wallet->currency }} {{ number_format((float) $wallet->balance, 2) }}</strong></div>
            <div><span class="text-slate-500">Lifetime Credited / Withdrawn:</span> <strong class="block">{{ number_format((float) $wallet->lifetime_credited, 2) }} / {{ number_format((float) $wallet->lifetime_withdrawn, 2) }}</strong></div>
        </div>

        <table class="w-full text-xs text-left">
            <thead class="border-b border-slate-300 text-slate-600">
                <tr><th class="py-2">Date</th><th class="py-2">Type</th><th class="py-2">Description</th><th class="py-2 text-right">Amount</th><th class="py-2 text-right">Balance</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($transactions as $tx)
                    <tr>
                        <td class="py-2 whitespace-nowrap">{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                        <td class="py-2">{{ $tx->type }}</td>
                        <td class="py-2">{{ $tx->description }}</td>
                        <td class="py-2 text-right font-mono {{ (float)$tx->amount >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ number_format((float)$tx->amount, 2) }}</td>
                        <td class="py-2 text-right font-mono font-bold">{{ number_format((float)$tx->balance_after, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
