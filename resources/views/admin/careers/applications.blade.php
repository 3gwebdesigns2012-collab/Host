{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Job Applications Queue — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">Job Applications Queue</h1>
            <p class="text-xs text-slate-600">Review uploaded PDF/DOC CVs, schedule interviews, extend offers, record notes &amp; convert hired candidates into pre-verified platform accounts.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.careers.applications.bulk-ai') }}" class="inline">
                @csrf
                <input type="hidden" name="bulk_action" value="ai_sort">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">🤖 Bulk AI Sort Unscored</button>
            </form>
            <a href="{{ route('admin.settings.careers') }}" class="px-3.5 py-2 rounded-xl bg-amber-100 text-amber-950 text-xs font-bold">⚙️ Careers &amp; AI Settings</a>
            <a href="{{ route('admin.careers.templates') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">✉️ Templates (100)</a>
            <a href="{{ route('admin.careers.applications.export') }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 text-xs font-bold">⬇ Export CSV</a>
            <a href="{{ route('admin.careers.index') }}" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">← Job Postings</a>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 text-xs">
        @foreach(['' => 'All ('.$counts['all'].')', 'pending' => 'Pending ('.$counts['pending'].')', 'shortlisted' => 'Shortlisted ('.$counts['shortlisted'].')', 'interviewed' => 'Interviewed ('.$counts['interviewed'].')', 'offered' => 'Offered ('.$counts['offered'].')', 'hired' => 'Hired ('.$counts['hired'].')', 'rejected' => 'Rejected ('.$counts['rejected'].')'] as $key => $label)
            <a href="{{ route('admin.careers.applications', ['status' => $key, 'job_id' => $jobId, 'q' => $q]) }}"
               class="px-3 py-1.5 rounded-xl font-bold {{ $status === $key ? 'bg-[#0b1325] text-white' : 'bg-white border border-slate-200 text-slate-700' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search code, name, email, phone..." class="px-3 py-2 rounded-xl border border-slate-300 text-xs w-64 bg-white">
        <select name="job_id" class="px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white">
            <option value="">All Job Postings</option>
            @foreach($jobs as $jb)<option value="{{ $jb->id }}" @selected((string) $jobId === (string) $jb->id)>{{ $jb->title }}</option>@endforeach
        </select>
        <button class="px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold">Filter</button>
    </form>

    <div class="space-y-4">
        @forelse($applications as $app)
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-[11px] font-black px-2 py-0.5 rounded bg-slate-100">{{ $app->application_code }}</span>
                            <span class="font-black text-slate-900">{{ $app->applicant_name }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $app->status === 'hired' ? 'bg-emerald-100 text-emerald-800' : ($app->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">{{ $app->status }}</span>
                            @if($app->ai_sort_score !== null)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $app->aiScoreBadgeClass() }}">🤖 {{ $app->ai_sort_score }}/100 ({{ strtoupper($app->ai_sort_recommendation ?? '') }})</span>
                            @endif
                            @if((float) $app->application_fee_amount > 0)
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-[10px] font-bold">Historical fee record: {{ $app->application_fee_currency }} {{ number_format((float) $app->application_fee_amount, 2) }} {{ $app->fee_refunded_at ? '(Refunded)' : ($app->application_fee_paid ? '(Paid)' : '(Not collectible)') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold">No application fee</span>
                            @endif
                            @if($app->user_id)<span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[10px] font-bold">✓ Linked User #{{ $app->user_id }} ({{ $app->user?->role }})</span>@endif
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            <strong>{{ $app->jobPosting?->title }}</strong> · {{ $app->applicant_email }} · {{ $app->applicant_phone }} · {{ $app->applicant_county ?: '—' }}
                            @if($app->referringAgent) · <span class="text-emerald-700 font-bold">Ref: {{ $app->referringAgent->agent_code }}</span>@endif
                        </div>
                        @if($app->ai_sort_summary)
                            <div class="text-[11px] text-slate-600 mt-1 italic">AI Summary: {{ \Illuminate\Support\Str::limit($app->ai_sort_summary, 180) }}</div>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.careers.applications.show', $app) }}" class="px-3 py-1.5 rounded-xl bg-[#0b1325] text-white text-xs font-bold">🔍 Open AI Review</a>
                        @if($app->resume_path)
                            <a href="{{ route('admin.careers.applications.resume', $app) }}" class="px-3 py-1.5 rounded-xl bg-blue-600 text-white text-xs font-bold">📄 Download CV</a>
                        @else
                            <span class="text-[11px] text-slate-400">No CV file</span>
                        @endif
                    </div>
                </div>

                @if($app->cover_letter)
                    <p class="text-xs text-slate-600 bg-slate-50 p-3 rounded-xl border border-slate-100">{{ \Illuminate\Support\Str::limit($app->cover_letter, 360) }}</p>
                @endif

                <form method="POST" action="{{ route('admin.careers.applications.update', $app) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2 pt-2 border-t border-slate-100 text-xs">
                    @csrf
                    <select name="status" class="px-2.5 py-1.5 rounded-lg border border-slate-300 font-semibold">
                        @foreach(['pending','reviewed','shortlisted','interviewed','offered','hired','rejected'] as $st)
                            <option value="{{ $st }}" @selected($app->status === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                    <input type="datetime-local" name="interview_at" value="{{ $app->interview_at?->format('Y-m-d\TH:i') }}" class="px-2.5 py-1.5 rounded-lg border border-slate-300" title="Interview Date/Time">
                    <input type="number" name="offer_salary_kes" value="{{ $app->offer_salary_kes }}" placeholder="Offer KES" class="px-2.5 py-1.5 rounded-lg border border-slate-300">
                    <input type="text" name="note" placeholder="Add internal note..." class="px-2.5 py-1.5 rounded-lg border border-slate-300">
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-800 px-2">
                        @if(! $app->user_id)
                            <input type="checkbox" name="convert_to_account" value="1"> Hire &amp; Create Account
                        @else
                            Account Active ✓
                        @endif
                    </label>
                    <button class="px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-black">Update</button>
                </form>

                @if($app->timelineNotes->isNotEmpty())
                    <div class="text-[11px] text-slate-500 space-y-0.5 pl-2 border-l-2 border-slate-200">
                        @foreach($app->timelineNotes->take(3) as $tn)
                            <div><strong>{{ $tn->admin?->name ?? 'Admin' }}</strong> ({{ $tn->created_at->format('d M') }}): {{ $tn->note }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border p-12 text-center text-slate-500 text-sm">No job applications match your filters.</div>
        @endforelse
    </div>
    <div>{{ $applications->links() }}</div>
</div>
@endsection
