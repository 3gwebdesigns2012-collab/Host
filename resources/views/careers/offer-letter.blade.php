{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Offer Letter '.$application->application_code.' — '.$brand['trade_name'])

@section('content')
<section class="max-w-3xl mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-lg p-8 space-y-6">
        <div class="flex items-center justify-between border-b-2 border-[#0b1325] pb-4">
            <div>
                <h1 class="text-2xl font-black text-[#0b1325]">Official Offer Letter</h1>
                <p class="text-xs text-slate-500">{{ $brand['company_legal_name'] }} · Ref: {{ $application->application_code }}</p>
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold text-slate-800">🖨 Print PDF</button>
        </div>

        <div class="prose prose-sm max-w-none text-slate-800">
            {!! \App\Support\HtmlSanitizer::clean($application->offer_letter_html ?: '<p>Your formal offer letter is being finalized by our HR team.</p>') !!}
        </div>

        @if($application->offer_signed_at)
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-xs text-emerald-900">
                <div class="font-black">✅ Electronically Signed &amp; Accepted</div>
                <div class="mt-1">Signature: <strong>{{ $application->offer_signature_data }}</strong></div>
                <div>Signed at: {{ $application->offer_signed_at->format('d M Y, H:i') }} · Employee Code: <strong class="font-mono">{{ $application->employee_id_code }}</strong></div>
            </div>
        @elseif($application->offer_letter_html)
            <form method="POST" action="{{ route('careers.offer.sign', $application->application_code) }}" class="no-print p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
                @csrf
                <input type="hidden" name="email" value="{{ $application->applicant_email }}">
                <h2 class="text-sm font-black text-slate-900">Electronic Acceptance &amp; Signature</h2>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Type Your Full Legal Name as Signature *</label>
                    <input type="text" name="typed_signature" required value="{{ $application->applicant_name }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 font-serif italic text-lg">
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="accept_offer" value="1" required class="rounded text-emerald-600">
                    <span>I accept this offer of engagement with {{ $brand['company_legal_name'] }}.</span>
                </label>
                <button type="submit" class="px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">
                    ✍ Sign &amp; Accept Offer
                </button>
            </form>
        @endif
    </div>
</section>
@endsection
