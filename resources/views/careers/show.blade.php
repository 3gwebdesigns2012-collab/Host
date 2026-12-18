{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', $job->title.' — Careers | '.config('app.name', \App\Support\BrandingConfig::site()['trade_name']))

@push('head')
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="bg-slate-50 py-10 min-h-[80vh]">
    <div class="kad-full max-w-6xl mx-auto px-4 space-y-6">
        <a href="{{ route('careers') }}" class="inline-flex items-center gap-1 text-xs font-black text-slate-600 hover:text-[#dc2626]">← All Open Positions</a>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Job Details --}}
            <div class="lg:col-span-2 space-y-5">
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-4">
                    <div class="flex flex-wrap gap-2 text-[11px] font-black uppercase">
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">{{ $job->department }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $job->employment_type_label }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">{{ ucfirst($job->work_mode) }}</span>
                        @if($job->auto_create_account)
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">⚡ Instant Pre-Verified Account &amp; 10% Coupon</span>
                        @endif
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-slate-900">{{ $job->title }}</h1>
                    <div class="flex flex-wrap gap-4 text-xs font-bold text-slate-600">
                        <span>📍 {{ $job->location }}</span>
                        <span class="text-emerald-700">💰 {{ $job->salary_display }}</span>
                        @if($job->deadline)<span>⏳ Closes {{ $job->deadline->format('d M Y') }}</span>@endif
                    </div>
                    <div class="prose prose-sm max-w-none text-slate-700 pt-3 border-t border-slate-100">
                        {!! \App\Support\HtmlSanitizer::clean($job->description) !!}
                        @if($job->responsibilities)
                            <h3 class="text-base font-black text-slate-900 mt-5">Key Responsibilities</h3>
                            {!! \App\Support\HtmlSanitizer::clean($job->responsibilities) !!}
                        @endif
                        @if($job->requirements)
                            <h3 class="text-base font-black text-slate-900 mt-5">Requirements</h3>
                            {!! \App\Support\HtmlSanitizer::clean($job->requirements) !!}
                        @endif
                    </div>
                </div>
            </div>

            {{-- Application Form (Direct Resume File Upload ONLY — No External URL) --}}
            <div>
                <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-sm space-y-4 sticky top-24">
                    <div>
                        <h2 class="text-lg font-black text-slate-900">Apply for this Position</h2>
                        <p class="text-[11px] text-slate-500">Direct CV/Resume upload required (PDF, DOC or DOCX, max {{ $resumeMaxMb }} MB). External links are not accepted.</p>
                    </div>

                    @if(session('error'))
                        <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-bold">{{ session('error') }}</div>
                    @endif
                    @if($errors->any())
                        <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-semibold">
                            <ul class="list-disc pl-4 space-y-0.5">
                                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="p-3.5 rounded-2xl bg-[#0b1325] text-white text-xs flex flex-col gap-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-black">🚀 Guided Application Wizard</span>
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-400/20 border border-emerald-300/40 text-emerald-200 text-[10px] font-black">Instant Account Creation</span>
                        </div>
                        <p class="text-slate-300 text-[11px]">Upload your CV for instant AI parsing, save drafts, and receive your portal login details &amp; 6-digit OTP immediately by email — then sign in to verify your account and get started.</p>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('careers.apply.wizard', $job->slug) }}" class="px-4 py-2 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black">Launch Application Wizard →</a>
                            <a href="{{ route('careers.fee-policy') }}" class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold">Hiring Policy</a>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('careers.apply', $job->slug) }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                        @csrf
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Full Name *</label>
                            <input type="text" name="applicant_name" value="{{ old('applicant_name') }}" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Email Address *</label>
                            <input type="email" name="applicant_email" value="{{ old('applicant_email') }}" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Phone / WhatsApp (M-Pesa) *</label>
                            <input type="text" name="applicant_phone" value="{{ old('applicant_phone') }}" required placeholder="2547XXXXXXXX" class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">County</label>
                            <select name="applicant_county" class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                                @foreach($counties as $c)
                                    <option value="{{ $c }}" @selected(old('applicant_county') === $c)>{{ $c }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-dashed border-slate-300">
                            <label for="resume-upload" class="block font-black text-slate-800 mb-1">📄 Upload CV / Resume * (PDF, DOC, DOCX)</label>
                            <input id="resume-upload" type="file" name="resume" required accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                   class="w-full text-[11px] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#0b1325] file:text-white file:font-bold">
                            <div class="text-[10px] text-slate-500 mt-1">Max {{ $resumeMaxMb }} MB. File upload only.</div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Cover Letter (optional)</label>
                            <textarea name="cover_letter" rows="3" placeholder="Tell us about your relevant experience..." class="w-full px-3 py-2 rounded-xl border border-slate-300 tinymce-editor">{{ old('cover_letter') }}</textarea>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Services Referral Partner Code (optional)</label>
                            <input type="text" name="referral_code" value="{{ old('referral_code', $prefillRef) }}" placeholder="Enter a referral code (optional)" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono uppercase">
                        </div>
                        @include('partials.captcha-widget', ['formKey' => 'careers_apply'])
<button type="submit" class="w-full py-3 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-black text-sm">
                            Submit Application →
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
