{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Historical Application Fee Record '.$application->application_code.' — '.$brand['trade_name'])

@section('content')
@php
    $amt = round((float) $application->application_fee_amount, 2);
    $disc = round((float) $application->fee_discount_amount, 2);
    $hasWaiverCode = ! empty($application->fee_waiver_code);
    $hasTx = ! empty($application->application_fee_transaction_id) || ! empty($application->application_fee_gateway_reference);
    $isRefunded = (bool) $application->fee_refunded_at;
    $hasHistoricalFeeRecord = $amt > 0 || $hasTx || $hasWaiverCode || $disc > 0 || ! empty($application->application_fee_invoice_no) || $isRefunded;
    $isDuplicateCovered = ! $isRefunded && (bool) $application->application_fee_paid && $amt <= 0 && ! $hasWaiverCode && ! $hasTx && $disc > 0;
    $isAdminWaived = ! $isRefunded && $amt <= 0 && ($hasWaiverCode || ((bool) $application->application_fee_paid && $disc <= 0 && ! $hasTx));
    $isTrulyPaid = ! $isRefunded && (bool) $application->application_fee_paid && ! $isDuplicateCovered && ! $isAdminWaived;
    $hasHistoricalUnpaidRecord = $hasHistoricalFeeRecord && ! $isRefunded && ! $application->application_fee_paid;
    $isPending = false; // Legacy balances are archival only; no current application fee is payable.

    if ($isRefunded) {
        $badgeLabel = 'REFUNDED';
        $badgeClass = 'bg-amber-100 text-amber-800';
    } elseif ($isTrulyPaid) {
        $badgeLabel = 'PAID RECEIPT';
        $badgeClass = 'bg-emerald-100 text-emerald-800';
    } elseif ($isDuplicateCovered) {
        $badgeLabel = 'COVERED (PRIOR PAYMENT)';
        $badgeClass = 'bg-sky-100 text-sky-800';
    } elseif ($isAdminWaived) {
        $badgeLabel = $hasWaiverCode ? 'WAIVED (ADMIN CODE)' : 'NO FEE REQUIRED';
        $badgeClass = 'bg-indigo-100 text-indigo-800';
    } else {
        $badgeLabel = $hasHistoricalFeeRecord ? 'LEGACY APPLICATION RECORD' : 'NO HISTORICAL FEE';
        $badgeClass = 'bg-slate-100 text-slate-700 border border-slate-300';
    }
@endphp
<section class="max-w-2xl mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-lg p-8 space-y-6">
        <div class="flex items-start justify-between border-b-2 border-[#0b1325] pb-4 gap-3">
            <div>
                <div class="text-xl font-black text-[#0b1325]">{{ $brand['trade_name'] }}</div>
                <div class="text-xs text-slate-500">{{ $brand['company_legal_name'] }}</div>
                @if($brand['email_support'])<div class="text-xs text-slate-500">{{ $brand['email_support'] }}</div>@endif
                @if($brand['phone_primary'])<div class="text-xs text-slate-500">{{ $brand['phone_primary'] }}</div>@endif
            </div>
            <div class="text-right">
                <span class="inline-block px-3 py-1 rounded-full text-xs font-black uppercase {{ $badgeClass }}">
                    {{ $badgeLabel }}
                </span>
                <div class="text-xs font-mono font-bold text-slate-700 mt-2">{{ $application->application_fee_invoice_no ?: $application->application_code }}</div>
                <div class="text-[11px] text-slate-500">{{ ($application->application_fee_paid_at ?? $application->applied_at)?->format('d M Y, H:i') }}</div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 text-xs">
            <div>
                <div class="text-slate-400 font-bold uppercase">Applicant</div>
                <div class="font-bold text-slate-900 mt-0.5">{{ $application->applicant_name }}</div>
                <div class="text-slate-600">{{ $application->applicant_email }}</div>
                <div class="text-slate-600">{{ $application->applicant_phone }}</div>
            </div>
            <div class="text-right">
                <div class="text-slate-400 font-bold uppercase">Application Reference</div>
                <div class="font-mono font-black text-slate-900 mt-0.5">{{ $application->application_code }}</div>
                <div class="text-slate-600">{{ $application->jobPosting?->title }}</div>
                @if($application->application_fee_gateway)
                    <div class="text-slate-500">Gateway: {{ strtoupper($application->application_fee_gateway) }}</div>
                @endif
            </div>
        </div>

        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-950 text-[11px] leading-relaxed">
            <strong>Historical record only:</strong> Employment applications are free. This legacy record is not an invoice, payment request, or proof that any current amount is due.
        </div>

        @if($hasHistoricalFeeRecord)
        <table class="w-full text-xs border-t border-b border-slate-200">
            <thead>
                <tr class="text-left text-slate-500 border-b border-slate-100">
                    <th class="py-2.5">Description</th>
                    <th class="py-2.5 text-right">Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr>
                    <td class="py-3 font-semibold text-slate-800">Legacy application-fee record — {{ $application->jobPosting?->title }}</td>
                    <td class="py-3 text-right font-mono font-bold">{{ $application->application_fee_currency }} {{ number_format($amt + $disc, 2) }}</td>
                </tr>
                @if($disc > 0)
                    <tr class="{{ $isDuplicateCovered ? 'text-sky-800' : 'text-emerald-700' }}">
                        <td class="py-2">
                            @if($hasWaiverCode)
                                Admin Waiver / Discount Code ({{ $application->fee_waiver_code }})
                            @elseif($isDuplicateCovered)
                                Duplicate-Fee Prevention (Covered by Prior Paid Application)
                            @else
                                Discount / Adjustment
                            @endif
                        </td>
                        <td class="py-2 text-right font-mono">- {{ $application->application_fee_currency }} {{ number_format($disc, 2) }}</td>
                    </tr>
                @endif
            </tbody>
            <tfoot>
                <tr class="text-sm font-black {{ $isPending ? 'text-amber-900' : 'text-[#0b1325]' }}">
                    <td class="py-3">Historical amount recorded</td>
                    <td class="py-3 text-right font-mono">{{ $application->application_fee_currency }} {{ number_format($amt, 2) }}</td>
                </tr>
            </tfoot>
        </table>
        @else
            <p class="text-sm text-emerald-800 font-bold">No historical application-fee transaction exists for this application. Employment applications are free.</p>
        @endif

        @if($hasHistoricalUnpaidRecord)
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-[11px] leading-relaxed">
                <strong>Unpaid legacy entry:</strong> This historical balance is not payable. Do not sign in or submit payment for an employment application.
            </div>
        @elseif($isDuplicateCovered)
            <div class="p-3.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-950 text-[11px] leading-relaxed">
                <strong>Covered by Prior Payment:</strong> No duplicate charge was applied because this email had an earlier paid application for this role under the administrator's duplicate-fee prevention rule (no waiver code was issued).
            </div>
        @elseif($hasHistoricalFeeRecord)
            <p class="text-[11px] text-slate-500">
                Historical transaction reference: <span class="font-mono font-bold">{{ $application->feeTransaction?->reference ?? 'N/A' }}</span>
                · Gateway reference: <span class="font-mono">{{ $application->application_fee_gateway_reference ?? 'N/A' }}</span>.
                Retained for historical accounting records only.
            </p>
        @endif

        <div class="flex justify-between items-center no-print pt-2">
            <a href="{{ route('careers.track', ['code' => $application->application_code, 'email' => $application->applicant_email]) }}" class="text-xs font-bold text-slate-600 hover:text-slate-900">← Back to Tracker</a>
            <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white text-xs font-extrabold hover:bg-slate-800">🖨 Print / Save PDF</button>
        </div>
    </div>
</section>
@endsection
