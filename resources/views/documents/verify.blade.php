{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', \App\Support\SeoMetaResolver::pageTitle($seo ?? \App\Support\SeoMetaResolver::forCurrentRoute()) ?? ('Verify Remitova Service Documents | '.\App\Support\BrandingConfig::site()['trade_name']))

@section('content')
<section class="w-full px-4 md:px-8 lg:px-12 xl:px-16 py-10 sm:py-14">
    <div class="max-w-4xl mx-auto space-y-8">
        <div class="bg-[#0b1325] text-white rounded-3xl p-6 sm:p-10 shadow-xl relative overflow-hidden">
            <div class="h-1.5 kenya-gradient-border absolute top-0 inset-x-0"></div>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider px-3 py-1 rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">
                        🛡️ Official Remitova Document Registry
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-black mt-3">Verify a Remitova Document</h1>
                    <p class="text-sm text-slate-300 mt-1.5 max-w-2xl">
                        Use a reference, QR code or barcode to check whether a Remitova service proposal, project report, invoice, support record or approved professional document matches an issued company record.
                    </p>
                </div>
                <div class="bg-white/10 border border-white/15 rounded-2xl px-5 py-3 text-center">
                    <div class="text-2xl font-black text-emerald-300">{{ number_format($recentCount) }}</div>
                    <div class="text-[11px] text-slate-300 font-semibold">Valid Issued Docs</div>
                </div>
            </div>

            <form method="GET" action="{{ route('documents.verify.index') }}" class="mt-6 flex flex-col sm:flex-row gap-3">
                <input
                    type="text"
                    name="code"
                    value="{{ $query }}"
                    required
                    placeholder="Enter a document reference, barcode or SHA-256 fingerprint (e.g. RMT-DOC-2026-XXXXXX)"
                    class="flex-1 min-h-[48px] px-4 rounded-xl bg-white text-slate-900 font-mono text-sm border-0 focus:ring-2 focus:ring-red-500"
                >
                <button type="submit" class="min-h-[48px] px-7 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow-lg transition shrink-0">
                    Verify Document →
                </button>
            </form>
        </div>

        @if($searched)
            @if($doc)
                @php($valid = $doc->isValid())
                <div class="bg-white rounded-3xl border-2 {{ $valid ? 'border-emerald-500' : 'border-red-500' }} shadow-lg overflow-hidden">
                    <div class="{{ $valid ? 'bg-emerald-600' : 'bg-red-600' }} text-white px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl">{{ $valid ? '✅' : '⚠️' }}</span>
                            <div>
                                <h2 class="text-lg font-black">{{ $valid ? 'AUTHENTIC COMPANY DOCUMENT VERIFIED' : 'DOCUMENT '.strtoupper($doc->status) }}</h2>
                                <p class="text-xs opacity-90">
                                    {{ $valid ? 'This document matches an official record issued and stored by '.\App\Support\BrandingConfig::site()['trade_name'].'.' : 'Warning: This document is marked '.$doc->status.' in our company registry.' }}
                                </p>
                            </div>
                        </div>
                        <span class="text-xs font-mono font-bold bg-black/20 px-3 py-1.5 rounded-lg">{{ $doc->verification_code }}</span>
                    </div>

                    <div class="p-6 sm:p-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="lg:col-span-2 space-y-3 text-sm">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Document Title</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ $doc->title }}</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Document Type</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ ucwords(str_replace('_', ' ', $doc->document_type)) }}</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Reference Number</div>
                                    <div class="font-mono font-bold text-slate-900 mt-0.5">{{ $doc->reference_number }}</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Issued To / Holder</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ $doc->holder_name ?: 'Authorized Party' }}</div>
                                </div>
                                @if($doc->amount_kes !== null)
                                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                        <div class="text-[11px] font-bold uppercase text-slate-400">Recorded Amount</div>
                                        <div class="font-black text-emerald-700 mt-0.5">{{ $doc->currency }} {{ number_format((float) $doc->amount_kes, 2) }}</div>
                                    </div>
                                @endif
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Issued Date</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ $doc->issued_at?->format('d M Y, H:i') }} EAT</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Authorized Signatory</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ $doc->signatory_name }}</div>
                                    <div class="text-xs text-slate-500">{{ $doc->signatory_title }}</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400">Verification Scans</div>
                                    <div class="font-bold text-slate-900 mt-0.5">{{ number_format($doc->scan_count) }} scan(s)</div>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-900 text-slate-200 font-mono text-[11px] break-all">
                                <span class="text-slate-400">SHA-256 Fingerprint:</span> {{ $doc->sha256_hash }}
                            </div>

                            @if(!empty($doc->metadata_json))
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <div class="text-[11px] font-bold uppercase text-slate-400 mb-2">Additional Recorded Metadata</div>
                                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 text-xs">
                                        @foreach($doc->metadata_json as $mk => $mv)
                                            @if($mv !== null && $mv !== '' && !is_array($mv) && !in_array(strtolower((string) $mk), ['test_mode', 'is_test', 'sandbox', 'effective_environment'], true))
                                                <div class="flex justify-between gap-2 py-0.5 border-b border-slate-100">
                                                    <dt class="text-slate-500 capitalize">{{ str_replace('_', ' ', (string) $mk) }}:</dt>
                                                    <dd class="font-semibold text-slate-800">{{ is_bool($mv) ? ($mv ? 'Yes' : 'No') : $mv }}</dd>
                                                </div>
                                            @endif
                                        @endforeach
                                    </dl>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-col items-center justify-center gap-4 p-5 rounded-2xl bg-slate-50 border border-slate-200 text-center">
                            @if($qrUri)
                                <img src="{{ $qrUri }}" alt="QR Seal" class="w-36 h-36 bg-white p-2 rounded-xl border border-slate-300" draggable="false">
                            @endif
                            @if($barcodeUri)
                                <img src="{{ $barcodeUri }}" alt="Barcode Seal" class="w-full max-w-[240px] bg-white p-2 rounded-lg border border-slate-300" draggable="false">
                            @endif
                            <p class="text-[11px] text-slate-500">Match this code &amp; SHA-256 hash against the printed PDF document.</p>
                        </div>
                    </div>
                </div>
            @else
                <div class="bg-red-50 border-2 border-red-300 rounded-3xl p-8 text-center">
                    <div class="text-4xl mb-2">🚫</div>
                    <h2 class="text-xl font-black text-red-900">Document Not Found in Our Registry</h2>
                    <p class="text-sm text-red-800 mt-2 max-w-xl mx-auto">
                        No official document matched <strong class="font-mono">{{ $query }}</strong>. Check for typing mistakes, or contact our head office immediately before making any payment — unverified documents may be forged.
                    </p>
                </div>
            @endif
        @endif

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <div class="text-xl mb-2">📄</div>
                <h3 class="font-extrabold text-slate-900">Service &amp; Project Documents</h3>
                <p class="text-xs text-slate-600 mt-1">Check an issued project brief, service proposal, delivery report or other Remitova document using its reference or QR code.</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <div class="text-xl mb-2">🧾</div>
                <h3 class="font-extrabold text-slate-900">Invoices &amp; Payment Records</h3>
                <p class="text-xs text-slate-600 mt-1">Check available Remitova invoice and payment references. Payment-provider confirmation remains the source of truth for settlement.</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <div class="text-xl mb-2">🔧</div>
                <h3 class="font-extrabold text-slate-900">Professional &amp; Security Records</h3>
                <p class="text-xs text-slate-600 mt-1">Confirm supported technology-partner verification records and authorized security or service documents issued by Remitova.</p>
            </div>
        </div>
    </div>
</section>
@endsection
