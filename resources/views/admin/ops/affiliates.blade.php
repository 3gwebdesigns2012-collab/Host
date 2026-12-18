{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Referral / Affiliate Tiers & Payouts')
@section('content')
<div class="space-y-6 text-xs">
    <h1 class="text-2xl font-black text-slate-900">🤝 Referral / Affiliate Program &amp; Payouts</h1>
    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach($tiers as $t)
            <div class="bg-white rounded-2xl border p-4">
                <div class="text-2xl">{{ $t->icon }}</div>
                <div class="font-black text-sm mt-1">{{ $t->name }}</div>
                <div class="text-emerald-700 font-extrabold">{{ $t->commission_percent }}% · KES {{ number_format($t->signup_bonus_kes) }} bonus</div>
                <div class="text-[11px] text-slate-500 mt-1">Min {{ $t->min_referrals }} referrals · Min payout KES {{ number_format($t->min_payout_kes) }}</div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border overflow-x-auto">
        <div class="p-4 border-b font-black text-sm">Affiliate Payout Requests</div>
        <table class="w-full">
            <thead class="bg-slate-50 border-b text-left text-[11px] uppercase text-slate-500"><tr><th class="p-3">Ref</th><th class="p-3">Partner</th><th class="p-3">Destination</th><th class="p-3 text-right">Amount</th><th class="p-3">Status</th><th class="p-3 text-right">Action</th></tr></thead>
            <tbody class="divide-y">
                @forelse($payouts as $po)
                    <tr>
                        <td class="p-3 font-mono font-bold">{{ $po->reference }}</td>
                        <td class="p-3">{{ $po->user?->name }}</td>
                        <td class="p-3">{{ strtoupper($po->method) }}: {{ $po->destination }}</td>
                        <td class="p-3 text-right font-bold">KES {{ number_format($po->amount_kes) }}</td>
                        <td class="p-3 uppercase font-black">{{ $po->status }}</td>
                        <td class="p-3 text-right">
                            <form method="POST" action="{{ route('admin.ops.affiliates.payout.approve', $po) }}" class="inline-flex gap-1">
                                @csrf
                                <input type="text" name="external_ref" placeholder="M-Pesa Ref" class="border rounded px-2 py-1 w-24">
                                <select name="status" class="border rounded px-2 py-1"><option value="approved">Approve</option><option value="paid" selected>Mark Paid</option><option value="rejected">Reject</option></select>
                                <button class="px-2.5 py-1 rounded bg-emerald-600 text-white font-bold">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-slate-500">No affiliate payout requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $payouts->links() }}</div>
</div>
@endsection
