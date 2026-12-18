{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Application '.$application->application_code.' — '.$brand['trade_name'])

@section('content')
@php
    $parsed = is_array($application->resume_parsed_json) ? $application->resume_parsed_json : [];
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.careers.applications') }}" class="text-xs font-bold text-slate-500 hover:text-slate-900">← Back to Applications Queue</a>
            <h1 class="text-2xl font-black text-slate-900 mt-1">{{ $application->applicant_name }} <span class="text-sm font-mono text-slate-400">({{ $application->application_code }})</span></h1>
            <p class="text-xs text-slate-500">{{ $application->jobPosting?->title }} · {{ $application->applicant_email }} · {{ $application->applicant_phone }} · {{ $application->applicant_county }}</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs font-bold">
            <form method="POST" action="{{ route('admin.careers.applications.ai-sort', $application) }}">@csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-sky-600 text-white">🤖 Run AI Sort</button>
            </form>
            <form method="POST" action="{{ route('admin.careers.applications.reparse', $application) }}">@csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-800 text-white">↻ Re-Parse Resume</button>
            </form>
            @if($application->resume_path)
                <a href="{{ route('admin.careers.applications.resume', $application) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white">⬇ Download CV</a>
            @endif
            <a href="{{ route('admin.careers.applications.gdpr-export', $application) }}" class="px-3.5 py-2 rounded-xl bg-slate-100 text-slate-800">GDPR JSON</a>
        </div>
    </div>

    {{-- Top Grid: AI Score + Fee Status + Auto-Account --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
            <div class="flex items-center justify-between">
                <span class="font-bold text-slate-500 uppercase">Bias-Mitigated AI Score</span>
                <span class="px-2.5 py-0.5 rounded-full font-black {{ $application->aiScoreBadgeClass() }}">
                    {{ $application->ai_sort_score !== null ? $application->ai_sort_score.'/100' : 'Not Scored' }}
                </span>
            </div>
            <div class="text-sm font-black uppercase text-slate-900">
                Recommendation: {{ $application->ai_sort_recommendation ?? 'Pending' }}
            </div>
            <p class="text-slate-600 leading-relaxed">{{ $application->ai_sort_summary ?: 'Click "Run AI Sort" above to generate an objective 3-sentence candidate assessment.' }}</p>
            <form method="POST" action="{{ route('admin.careers.applications.review', $application) }}" class="pt-2 flex items-center gap-2">
                @csrf
                <button type="submit" name="ai_sort_feedback" value="up" class="px-2.5 py-1 rounded-lg border {{ $application->ai_sort_feedback === 'up' ? 'bg-emerald-100 border-emerald-400' : 'bg-slate-50' }}">👍 Helpful</button>
                <button type="submit" name="ai_sort_feedback" value="down" class="px-2.5 py-1 rounded-lg border {{ $application->ai_sort_feedback === 'down' ? 'bg-red-100 border-red-400' : 'bg-slate-50' }}">👎 Inaccurate</button>
            </form>
        </div>

        @php
            $adAmt = round((float) $application->application_fee_amount, 2);
            $hasHistoricalFeeRecord = $adAmt > 0
                || ! empty($application->application_fee_transaction_id)
                || ! empty($application->application_fee_gateway_reference)
                || (bool) $application->fee_refunded_at;
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
            <div class="font-bold text-slate-500 uppercase">Application Charges</div>
            @if($hasHistoricalFeeRecord)
                <div class="text-xl font-black text-slate-900">
                    {{ $application->application_fee_currency }} {{ number_format($adAmt, 2) }}
                    <span class="text-xs px-2 py-0.5 rounded-full {{ $application->fee_refunded_at ? 'bg-amber-100 text-amber-800' : ($application->application_fee_paid ? 'bg-slate-100 text-slate-700' : 'bg-slate-100 text-slate-700') }}">
                        {{ $application->fee_refunded_at ? 'HISTORICAL REFUND' : ($application->application_fee_paid ? 'HISTORICAL PAYMENT' : 'HISTORICAL / NOT COLLECTIBLE') }}
                    </span>
                </div>
                <div class="text-slate-600">Legacy invoice: <span class="font-mono font-bold">{{ $application->application_fee_invoice_no ?? 'N/A' }}</span> · Gateway: {{ $application->application_fee_gateway ?? 'N/A' }}</div>
                <div class="flex flex-wrap gap-2 pt-2">
                    <a href="{{ route('careers.receipt', $application->application_code) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-100 font-bold text-slate-800">View historical receipt</a>
                    @if($application->application_fee_paid && $adAmt > 0 && ! $application->fee_refunded_at)
                        <form method="POST" action="{{ route('admin.careers.applications.refund', $application) }}">@csrf
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-100 text-amber-900 font-bold">Refund historical fee</button>
                        </form>
                    @endif
                </div>
            @else
                <p class="text-emerald-800 font-bold">No application fee was charged. Applying for employment is free.</p>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
            <div class="font-bold text-slate-500 uppercase">Auto-Provisioned Account</div>
            @if($application->autoCreatedUser)
                <div class="font-black text-slate-900">{{ $application->autoCreatedUser->email }}</div>
                <div class="text-slate-600">Role: <strong>{{ $application->autoCreatedUser->role }}</strong> · First-Login OTP: <strong>{{ $application->autoCreatedUser->must_confirm_otp_on_first_login ? 'Pending' : 'Confirmed' }}</strong></div>
                @if($application->autoCreatedUser->salesAgentProfile)
                    <div class="text-emerald-700 font-bold">Agent Gate: {{ strtoupper($application->autoCreatedUser->salesAgentProfile->verification_gate_status ?? 'unverified') }}</div>
                @endif
            @else
                <div class="text-slate-400">No linked user account yet.</div>
            @endif
            <div class="pt-1 text-slate-500">Current Stage: <strong class="uppercase text-[#dc2626]">{{ $application->status }}</strong></div>
        </div>
    </div>

    {{-- Parsed Resume & Cover Letter --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <h2 class="text-sm font-black text-slate-900">📄 Parsed Resume Data (Confidence: {{ $application->resume_parse_confidence ?? '—' }}%)</h2>
            <div class="grid grid-cols-2 gap-2 bg-slate-50 p-3 rounded-xl">
                <div>Experience: <strong>{{ $parsed['total_experience_years'] ?? 0 }} yrs</strong></div>
                <div>Completeness: <strong>{{ data_get($parsed, 'metrics.completeness_score', 0) }}%</strong></div>
                <div>Readability: <strong>{{ data_get($parsed, 'metrics.readability_score', 0) }}/100</strong></div>
                <div>Engine: <strong>{{ data_get($parsed, 'metrics.parser_engine', 'n/a') }}</strong></div>
            </div>
            @if(! empty($parsed['skills']))
                <div class="flex flex-wrap gap-1.5">
                    @foreach($parsed['skills'] as $sk)
                        <span class="px-2 py-0.5 rounded-md bg-sky-50 border border-sky-200 text-sky-900 font-semibold">{{ $sk }}</span>
                    @endforeach
                </div>
            @endif
            @if(! empty($parsed['education']))
                <div>
                    <div class="font-bold text-slate-700">Education</div>
                    @foreach($parsed['education'] as $ed)<div>• {{ is_array($ed) ? ($ed['degree'] ?? '') : $ed }}</div>@endforeach
                </div>
            @endif
            <div>
                <div class="font-bold text-slate-700 mb-1">Cover Letter</div>
                <div class="p-3 rounded-xl bg-slate-50 text-slate-700 whitespace-pre-line">{{ $application->cover_letter ?: 'No cover letter supplied.' }}</div>
            </div>
        </div>

        {{-- Status Override, Interview & Offer Letter --}}
        <div class="space-y-4">
            <form method="POST" action="{{ route('admin.careers.applications.review', $application) }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                @csrf
                <h2 class="text-sm font-black text-slate-900">Override Status &amp; Add Internal Note</h2>
                <div class="grid grid-cols-2 gap-2">
                    <select name="status" class="rounded-xl border px-3 py-2">
                        @foreach(['pending','under_review','reviewed','shortlisted','interviewed','offered','hired','rejected'] as $st)
                            <option value="{{ $st }}" {{ $application->status === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$st)) }}</option>
                        @endforeach
                    </select>
                    <select name="ai_sort_recommendation" class="rounded-xl border px-3 py-2">
                        @foreach(['shortlist','maybe','reject'] as $rec)
                            <option value="{{ $rec }}" {{ $application->ai_sort_recommendation === $rec ? 'selected' : '' }}>AI Rec: {{ ucfirst($rec) }}</option>
                        @endforeach
                    </select>
                </div>
                <textarea name="note" rows="2" placeholder="Add private HR reviewer note..." class="w-full rounded-xl border p-2.5 tinymce-editor"></textarea>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-bold">Save Review</button>
            </form>

            <form method="POST" action="{{ route('admin.careers.applications.interview', $application) }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                @csrf
                <h2 class="text-sm font-black text-slate-900">📅 Schedule Interview &amp; Feedback</h2>
                <div class="grid grid-cols-2 gap-2">
                    <input type="datetime-local" name="interview_at" value="{{ $application->interview_at?->format('Y-m-d\TH:i') }}" required class="rounded-xl border px-3 py-2">
                    <input type="text" name="interview_location" value="{{ $application->interview_location }}" placeholder="Office / Google Meet" class="rounded-xl border px-3 py-2">
                </div>
                <input type="url" name="interview_link" value="{{ $application->interview_link }}" placeholder="https://meet.google.com/..." class="w-full rounded-xl border px-3 py-2">
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Schedule &amp; Invite</button>
            </form>

            <form method="POST" action="{{ route('admin.careers.applications.offer', $application) }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                @csrf
                <h2 class="text-sm font-black text-slate-900">📝 Generate Offer Letter (PDF + E-Sign)</h2>
                <input type="number" step="0.01" name="offer_salary_kes" value="{{ $application->offer_salary_kes }}" required placeholder="Compensation amount ({{ $application->application_fee_currency }})" class="w-full rounded-xl border px-3 py-2">
                <div class="flex items-center gap-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#dc2626] text-white font-bold">Send Offer Letter</button>
                    @if($application->offer_letter_html)
                        <a href="{{ route('careers.offer.view', $application->application_code) }}" target="_blank" class="px-3 py-2 rounded-xl bg-slate-100 font-bold">Preview Offer</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Timeline & GDPR Delete --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row justify-between gap-4 text-xs">
        <div class="space-y-1.5 flex-1">
            <h2 class="text-sm font-black text-slate-900">Audit Timeline</h2>
            @forelse(array_reverse((array) ($application->timeline_json ?? [])) as $ev)
                <div class="border-l-2 border-slate-300 pl-3 py-0.5">
                    <strong class="uppercase text-slate-800">{{ $ev['event'] ?? '' }}</strong>
                    <span class="text-slate-400">· {{ $ev['actor'] ?? 'System' }} · {{ $ev['at'] ?? '' }}</span>
                    <div class="text-slate-600">{{ $ev['detail'] ?? '' }}</div>
                </div>
            @empty
                <div class="text-slate-400">No timeline entries yet.</div>
            @endforelse
        </div>
        <form method="POST" action="{{ route('admin.careers.applications.gdpr-delete', $application) }}" onsubmit="return confirm('Permanently erase this candidate record and CV?')">
            @csrf @method('DELETE')
            <button type="submit" class="px-4 py-2 rounded-xl bg-red-50 border border-red-200 text-red-700 font-bold hover:bg-red-100">🗑 GDPR / KDPA Erase Record</button>
        </form>
    </div>
</div>
@endsection
