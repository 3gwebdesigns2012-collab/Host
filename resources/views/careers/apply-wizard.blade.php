{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Apply: '.$job->title.' — '.$brand['trade_name'])

@section('content')
@php
    $dp = is_array($draft?->payload_json) ? $draft->payload_json : [];
    $initUser = auth()->user();
    $initStep = max(1, min(6, (int) ($draft?->current_step ?: 1)));
@endphp
<section class="max-w-4xl mx-auto px-4 py-10"
         x-data="careerWizard({
            step: {{ $initStep }},
            parseUrl: @js(route('careers.apply.parse-resume', $job->slug)),
            draftUrl: @js(route('careers.apply.draft', $job->slug)),
            csrf: @js(csrf_token()),
            draftToken: @js($draft?->draft_token ?? ''),
         })">

    {{-- Header (no public application fee displayed on the application wizard) --}}
    <div class="bg-[#0b1325] text-white rounded-2xl p-6 mb-6 shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('careers.show', $job->slug) }}" class="text-xs text-slate-300 hover:text-white font-semibold">← Back to Job Details</a>
                <h1 class="text-2xl sm:text-3xl font-black mt-1">{{ $job->title }}</h1>
                <p class="text-xs text-slate-300 mt-1">
                    {{ $job->department }} · {{ $job->location }} · {{ $job->employment_type_label }} · {{ $brand['trade_name'] }}
                </p>
            </div>
            <div class="text-right">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-400/20 border border-emerald-300/40 text-emerald-200 text-xs font-extrabold">
                    ✓ Free to Apply · Application Status Updates
                </span>
                <div class="text-[10px] text-slate-400 mt-1">
                    Apply smoothly now — sign in after email confirmation to verify your account
                </div>
            </div>
        </div>

        {{-- 6-Step Progress Bar --}}
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-1.5 mt-5">
            @foreach([
                1 => '1. Info',
                2 => '2. CV Upload',
                3 => '3. Cover Letter',
                4 => '4. Screening',
                5 => '5. Referral',
                6 => '6. Submit',
            ] as $sn => $label)
                <button type="button" @click="step = {{ $sn }}"
                        :class="step === {{ $sn }} ? 'bg-[#dc2626] text-white' : (step > {{ $sn }} ? 'bg-emerald-600/80 text-white' : 'bg-white/10 text-slate-300')"
                        class="px-2 py-1.5 rounded-lg text-[10px] font-bold transition truncate text-center">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if($errors->any())
        <div class="mb-5 bg-red-50 border border-red-200 text-red-800 rounded-xl p-4 text-xs space-y-1">
            <div class="font-extrabold">Please fix the following before submitting:</div>
            @foreach($errors->all() as $err)
                <div>• {{ $err }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('careers.apply', $job->slug) }}" enctype="multipart/form-data"
          class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        @csrf
        <input type="hidden" name="draft_token" :value="draftToken">

        {{-- STEP 1: Personal Info --}}
        <div x-show="step === 1" class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 1 of 6 — Personal Information</h2>
            <p class="text-xs text-slate-500">Provide your legal name and reachable contact details. Your portal account will be created automatically and login details emailed to you once submitted.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Full Name *</label>
                    <input type="text" name="applicant_name" x-model="form.applicant_name"
                           value="{{ old('applicant_name', $dp['applicant_name'] ?? $initUser?->name ?? '') }}" required
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Email Address *</label>
                    <input type="email" name="applicant_email" x-model="form.applicant_email"
                           value="{{ old('applicant_email', $dp['applicant_email'] ?? $initUser?->email ?? '') }}" required
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Phone / WhatsApp Number *</label>
                    <input type="text" name="applicant_phone" x-model="form.applicant_phone"
                           value="{{ old('applicant_phone', $dp['applicant_phone'] ?? $initUser?->phone ?? '') }}" required
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">City / County / Region</label>
                    <input type="text" name="applicant_county" x-model="form.applicant_county"
                           value="{{ old('applicant_county', $dp['applicant_county'] ?? $initUser?->county ?? '') }}"
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                </div>
            </div>
        </div>

        {{-- STEP 2: Resume Upload (Upload-only, PDF/DOC/DOCX <= 10MB) + AI Parse --}}
        <div x-show="step === 2" x-cloak class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 2 of 6 — Upload Resume / CV (AI-Parsed)</h2>
            <p class="text-xs text-slate-500">Direct file upload only (no external Google Drive/Dropbox links). Accepted formats: <strong>PDF, DOC, DOCX</strong> up to <strong>10 MB</strong>. Our AI will extract your skills, education, and experience automatically.</p>
            <div class="border-2 border-dashed border-slate-300 hover:border-[#dc2626] rounded-2xl p-6 text-center bg-slate-50 transition">
                <input type="file" name="resume" id="wizard_resume_input" accept=".pdf,.doc,.docx,.txt" required
                       @change="parseResume($event)"
                       class="block w-full text-xs text-slate-600 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-extrabold file:bg-[#0b1325] file:text-white hover:file:bg-slate-800 cursor-pointer">
                <p class="text-[11px] text-slate-400 mt-2">Stored encrypted in private server storage; PII is redacted before AI analysis.</p>
            </div>
            <div x-show="parsing" class="p-3 rounded-xl bg-sky-50 border border-sky-200 text-sky-900 text-xs font-bold">
                🤖 Analyzing your resume with AI parser...
            </div>
            <template x-if="parsed">
                <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-black text-emerald-900">✅ Resume Parsed Successfully</span>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-700 text-white font-bold"
                              x-text="'Completeness: ' + (parsed.metrics?.completeness_score || 0) + '%'"></span>
                    </div>
                    <div class="text-emerald-900" x-show="parsed.total_experience_years">
                        <strong>Estimated Experience:</strong> <span x-text="parsed.total_experience_years + ' year(s)'"></span>
                    </div>
                    <div x-show="parsed.skills && parsed.skills.length" class="flex flex-wrap gap-1.5">
                        <template x-for="sk in parsed.skills.slice(0, 12)" :key="sk">
                            <span class="px-2 py-0.5 rounded-md bg-white border border-emerald-300 text-emerald-900 font-semibold" x-text="sk"></span>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- STEP 3: Cover Letter --}}
        <div x-show="step === 3" x-cloak class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 3 of 6 — Cover Letter</h2>
            <p class="text-xs text-slate-500">Share a concise pitch highlighting why you are an exceptional fit for <strong>{{ $job->title }}</strong>.</p>
            <textarea name="cover_letter" rows="7" x-model="form.cover_letter"
                      placeholder="Introduce your relevant experience, achievements, and motivation..."
                      class="w-full border border-slate-300 rounded-xl p-3.5 text-sm tinymce-editor">{{ old('cover_letter', $dp['cover_letter'] ?? '') }}</textarea>
        </div>

        {{-- STEP 4: Screening Questions --}}
        <div x-show="step === 4" x-cloak class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 4 of 6 — Role Screening Questions</h2>
            <p class="text-xs text-slate-500">Objective responses assist both our hiring managers and our bias-mitigated AI evaluation engine.</p>
            @foreach($questions as $qi => $qText)
                <div>
                    <label class="block text-xs font-bold text-slate-800 mb-1">{{ ($qi + 1).'. '.(is_array($qText) ? ($qText['question'] ?? '') : $qText) }}</label>
                    <textarea name="screening_answers[q{{ $qi }}]" rows="2"
                              class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm">{{ old("screening_answers.q{$qi}") }}</textarea>
                </div>
            @endforeach
        </div>

        {{-- STEP 5: Referral Partner Code (Optional) --}}
        <div x-show="step === 5" x-cloak class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 5 of 6 — Referral Partner Code (Optional)</h2>
            <p class="text-xs text-slate-500">If a services referral partner invited you, enter their code here. The code is for referral attribution only and never changes free application access.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Services Referral Partner Code</label>
                    <input type="text" name="referral_code" x-model="form.referral_code"
                           value="{{ old('referral_code', request('ref', $dp['referral_code'] ?? '')) }}"
                           placeholder="e.g. AGENT123"
                           class="w-full uppercase border border-slate-300 rounded-xl px-3.5 py-2.5">
                </div>
            </div>
        </div>

        {{-- STEP 6: Review, Consent & Submit --}}
        <div x-show="step === 6" x-cloak class="space-y-4">
            <h2 class="text-xl font-black text-slate-900">Step 6 of 6 — Review &amp; Submit Application</h2>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div><span class="text-slate-500">Position:</span> <strong class="block text-slate-900">{{ $job->title }}</strong></div>
                <div><span class="text-slate-500">Applicant Name:</span> <strong class="block text-slate-900" x-text="form.applicant_name || '—'"></strong></div>
                <div><span class="text-slate-500">Email:</span> <strong class="block text-slate-900" x-text="form.applicant_email || '—'"></strong></div>
                <div><span class="text-slate-500">Phone:</span> <strong class="block text-slate-900" x-text="form.applicant_phone || '—'"></strong></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Next Step After Submit:</span> <strong class="block text-emerald-700">Your account is created immediately &amp; login credentials + 6-digit OTP are emailed to you. Sign in to review your application status and next steps.</strong></div>
            </div>

            <div class="space-y-2.5 text-xs text-slate-700">
                <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 cursor-pointer">
                    <input type="checkbox" name="terms_accepted" value="1" required class="mt-0.5 rounded text-[#dc2626]">
                    <span>I certify that all information and my uploaded CV are accurate and consent to recruitment evaluation and automated account provisioning under the <a href="{{ route('privacy') }}" target="_blank" class="underline font-bold">Privacy Policy</a> and <a href="{{ route('terms') }}" target="_blank" class="underline font-bold">Terms of Service</a>.</span>
                </label>
            </div>

            @include('partials.captcha-widget', ['formKey' => 'careers_apply'])

            <button type="submit"
                    class="w-full py-3.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-sm shadow-lg transition">
                ✅ Submit Application &amp; Create My Account →
            </button>
        </div>

        {{-- Wizard Navigation Controls --}}
        <div class="pt-5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <button type="button" @click="if(step > 1) step--" x-show="step > 1"
                    class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50">
                ← Previous Step
            </button>
            <div class="flex items-center gap-2 ml-auto">
                <button type="button" @click="saveDraft()"
                        class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50">
                    💾 Save Draft
                </button>
                <span x-show="draftSavedMsg" x-text="draftSavedMsg" class="text-[11px] font-bold text-emerald-700"></span>
                <button type="button" @click="if(step < 6) step++" x-show="step < 6"
                        class="px-5 py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-extrabold">
                    Next Step →
                </button>
            </div>
        </div>
    </form>
</section>

<script>
function careerWizard(cfg) {
    return {
        step: cfg.step,
        draftToken: cfg.draftToken,
        draftSavedMsg: '',
        parsing: false,
        parsed: null,
        form: {
            applicant_name: @js(old('applicant_name', $dp['applicant_name'] ?? $initUser?->name ?? '')),
            applicant_email: @js(old('applicant_email', $dp['applicant_email'] ?? $initUser?->email ?? '')),
            applicant_phone: @js(old('applicant_phone', $dp['applicant_phone'] ?? $initUser?->phone ?? '')),
            applicant_county: @js(old('applicant_county', $dp['applicant_county'] ?? $initUser?->county ?? '')),
            cover_letter: @js(old('cover_letter', $dp['cover_letter'] ?? '')),
            referral_code: @js(old('referral_code', request('ref', $dp['referral_code'] ?? ''))),
        },
        async parseResume(ev) {
            const file = ev.target.files?.[0];
            if (!file) return;
            this.parsing = true;
            try {
                const fd = new FormData();
                fd.append('resume', file);
                fd.append('applicant_name', this.form.applicant_name);
                fd.append('applicant_email', this.form.applicant_email);
                fd.append('applicant_phone', this.form.applicant_phone);
                const r = await fetch(cfg.parseUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' },
                    body: fd
                });
                if (r.ok) {
                    const d = await r.json();
                    this.parsed = d.parsed;
                }
            } finally {
                this.parsing = false;
            }
        },
        async saveDraft() {
            const r = await fetch(cfg.draftUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ ...this.form, current_step: this.step, draft_token: this.draftToken })
            });
            if (r.ok) {
                const d = await r.json();
                this.draftToken = d.draft_token;
                this.draftSavedMsg = 'Draft saved!';
                setTimeout(() => this.draftSavedMsg = '', 3500);
            }
        }
    };
}
</script>
@endsection
