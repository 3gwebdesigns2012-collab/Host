{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('heading', 'IT Professional Profile')

@section('title', 'IT Professional Profile Builder — ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
@php
    $toPipe = static function (?array $rows, array $keys): string {
        if (! is_array($rows)) return '';
        return implode("\n", array_map(static function ($row) use ($keys): string {
            if (! is_array($row)) return (string) $row;
            return implode(' | ', array_map(static fn ($key) => $row[$key] ?? '', $keys));
        }, $rows));
    };
@endphp
<div class="bg-slate-50 py-8 min-h-[75vh]">
    <div class="kad-full max-w-5xl mx-auto space-y-6">
        <div class="bg-[#0b1325] text-white rounded-3xl p-6 sm:p-8 flex flex-wrap items-center justify-between gap-4 shadow-xl">
            <div>
                <span class="px-3 py-1 rounded-full bg-amber-400/20 text-amber-300 text-[11px] font-black uppercase">🧰 10-Step Professional Builder</span>
                <h1 class="text-2xl sm:text-3xl font-black mt-2">Verified IT Profile, QR Card &amp; Portfolio</h1>
                <p class="text-xs text-slate-300 mt-1">Completeness: <strong class="text-emerald-300">{{ $profile->completeness_percent }}%</strong> · Trust Points: <strong class="text-amber-300">{{ number_format($profile->points) }}</strong> · KYC: <strong class="uppercase">{{ $profile->kyc_status }}</strong></p>
            </div>
            @if($profile->is_published)
                <a href="{{ route('professionals.show', $profile->slug) }}" class="px-4 py-2.5 rounded-xl bg-emerald-500 text-white font-extrabold text-xs">View Public Profile ↗</a>
            @endif
        </div>

        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold">✅ {{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="p-4 rounded-2xl bg-red-50 border border-red-300 text-red-900 text-xs">
                @foreach($errors->all() as $e)<div>• {{ $e }}</div>@endforeach
            </div>
        @endif

        {{-- 10-step bar --}}
        <div class="grid grid-cols-2 sm:grid-cols-5 lg:grid-cols-10 gap-1.5">
            @foreach($steps as $num => $lbl)
                <a href="{{ route('professional.wizard', $num) }}"
                   class="p-2 rounded-xl border text-center {{ $activeStep === $num ? 'bg-[#dc2626] text-white border-[#dc2626]' : ($num < $profile->wizard_step ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-white border-slate-200 text-slate-600') }}">
                    <div class="text-[9px] font-black">{{ $num }}/10</div>
                    <div class="text-[9.5px] font-bold truncate">{{ $lbl }}</div>
                </a>
            @endforeach
        </div>

        <form method="POST" action="{{ route('professional.wizard.save', $activeStep) }}" enctype="multipart/form-data" class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 shadow-sm space-y-5 text-xs">
            @csrf
            <h2 class="text-xl font-black text-[#0b1325]">Step {{ $activeStep }} of 10: {{ $steps[$activeStep] }}</h2>

            @if($activeStep === 1)
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Technology Service Type *</label>
                        <select name="portal_type_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-bold">
                            @foreach($portalTypes as $pt)
                                <option value="{{ $pt->id }}" @selected((int) $profile->portal_type_id === (int) $pt->id)>{{ $pt->icon }} {{ $pt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="block font-bold mb-1">Full Name *</label><input type="text" name="full_name" required value="{{ old('full_name', $profile->full_name) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Professional Headline *</label><input type="text" name="headline" required value="{{ old('headline', $profile->headline) }}" placeholder="e.g. Senior Software Engineer or Cloud Architect" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Organization / Technology Company</label><input type="text" name="organization_name" value="{{ old('organization_name', $profile->organization_name) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Years of Experience</label><input type="number" name="years_experience" min="0" max="60" value="{{ old('years_experience', $profile->years_experience) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
            @elseif($activeStep === 2)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div><label class="block font-bold mb-1">Email *</label><input type="email" name="email" required value="{{ old('email', $profile->email) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Phone *</label><input type="text" name="phone" required value="{{ old('phone', $profile->phone) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">WhatsApp</label><input type="text" name="whatsapp" value="{{ old('whatsapp', $profile->whatsapp) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-200">
                    <div><label class="block font-bold mb-1">Profile Portrait Upload (JPG/PNG/WebP)</label><input type="file" name="photo_file" accept=".jpg,.jpeg,.png,.webp" class="w-full bg-white p-2 rounded-xl border"></div>
                    <div><label class="block font-bold mb-1">Cover Banner Upload (JPG/PNG/WebP)</label><input type="file" name="cover_file" accept=".jpg,.jpeg,.png,.webp" class="w-full bg-white p-2 rounded-xl border"></div>
                </div>
            @elseif($activeStep === 3)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div><label class="block font-bold mb-1">Primary Service Region *</label><input type="text" name="county" required value="{{ old('county', $profile->county) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Town / Estate</label><input type="text" name="town" value="{{ old('town', $profile->town) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Street / Office Address</label><input type="text" name="address" value="{{ old('address', $profile->address) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
                <div><label class="block font-bold mb-1">Service Coverage Locations (comma-separated)</label><input type="text" name="coverage_lines" value="{{ implode(', ', $profile->coverage_counties_json ?? []) }}" placeholder="Add towns, cities, regions or counties" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
            @elseif($activeStep === 4)
                <div><label class="block font-bold mb-1">Professional Bio &amp; Summary *</label><textarea name="summary" rows="5" required placeholder="Describe your technical expertise, projects delivered, tools used, and outcomes for clients..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 tinymce-editor">{{ old('summary', $profile->summary) }}</textarea></div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div><label class="block font-bold mb-1">Languages Spoken (comma-separated)</label><input type="text" name="languages_lines" value="{{ implode(', ', $profile->languages_json ?? ['English', 'Kiswahili']) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Indicative Hourly Rate (USD base; displayed regionally)</label><input type="number" name="hourly_rate_usd" min="0" step="0.01" value="{{ old('hourly_rate_usd', $profile->hourly_rate_usd) }}" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
            @elseif($activeStep === 5)
                <label class="block font-bold mb-1">Work Experience (one per line: <code>Role | Company | Period | Key Achievement</code>)</label>
                <textarea name="experience_lines" rows="6" placeholder="Software Engineer | Example Technology | 2020-2025 | Delivered secure business applications" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-mono">{{ $toPipe($profile->experience_json, ['role', 'company', 'period', 'details']) }}</textarea>
            @elseif($activeStep === 6)
                <label class="block font-bold mb-1">Education &amp; Technical Training (one per line: <code>Qualification | Institution | Year</code>)</label>
                <textarea name="education_lines" rows="5" placeholder="Diploma in Information Technology | Accredited Institution | 2018" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-mono">{{ $toPipe($profile->education_json, ['qualification', 'institution', 'year']) }}</textarea>
            @elseif($activeStep === 7)
                <label class="block font-bold mb-1">Certifications &amp; Licenses (one per line: <code>Title | Issuer | License No | Year</code>)</label>
                <textarea name="certifications_lines" rows="5" placeholder="Cloud Practitioner Certification | Certification Provider | CERT-00001 | 2024" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-mono">{{ $toPipe($profile->certifications_json, ['title', 'issuer', 'license_no', 'year']) }}</textarea>
            @elseif($activeStep === 8)
                <label class="block font-bold mb-1">Technical Skills &amp; Platforms (comma or line separated)</label>
                <textarea name="skills_lines" rows="4" placeholder="Laravel, API Integration, AWS, Cybersecurity, SQL, UI/UX, Quality Assurance" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300">{{ implode(', ', $profile->skills_json ?? []) }}</textarea>
            @elseif($activeStep === 9)
                <div>
                    <label class="block font-bold mb-1">Services &amp; Indicative Rates (one per line: <code>Service Name | USD Base Price | Duration</code>)</label>
                    <textarea name="services_lines" rows="5" placeholder="Website performance audit | 250 | 2 hours" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-mono">{{ $toPipe($profile->services_json, ['service', 'price_usd', 'duration']) }}</textarea>
                </div>
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">📸 Upload Portfolio / Project Photos (up to 10 images — automatically optimized)</label>
                    <input type="file" name="portfolio_files[]" multiple accept=".jpg,.jpeg,.png,.webp" class="w-full bg-white p-2 rounded-xl border">
                </div>
            @elseif($activeStep === 10)
                <p class="text-slate-600">Upload required KYC credentials using the direct file buttons below to earn the <strong>✓ KYC Verified</strong> badge and bonus Trust Points.</p>
                <div class="space-y-3">
                    @foreach($kycRequirements as $kr)
                        @php $sub = $submissions->get($kr->code); @endphp
                        <div class="p-4 rounded-2xl border {{ $sub ? 'border-emerald-300 bg-emerald-50/40' : 'border-slate-200 bg-slate-50' }} flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <div class="font-extrabold">{{ $kr->title }} @if($kr->is_required)<span class="text-red-600">*</span>@endif</div>
                                <div class="text-[11px] text-slate-600">{{ $kr->description }}</div>
                                @if($sub)<div class="text-emerald-700 font-bold mt-1">✅ Uploaded: {{ $sub->original_name }} ({{ strtoupper($sub->status) }})</div>@endif
                            </div>
                            <input type="file" name="kyc_files[{{ $kr->code }}]" accept=".{{ str_replace(',', ',.', $kr->accepted_mimes) }}" class="sm:w-60 bg-white p-1.5 rounded-lg border">
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="flex items-center justify-between pt-4 border-t border-slate-100">
                @if($activeStep > 1)
                    <a href="{{ route('professional.wizard', $activeStep - 1) }}" class="px-5 py-2.5 rounded-xl border border-slate-300 font-bold">← Previous</a>
                @else
                    <a href="{{ route('professionals.index') }}" class="font-bold text-slate-500">← Directory</a>
                @endif
                <button type="submit" class="px-7 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold">
                    {{ $activeStep === 10 ? '🚀 Publish Profile & Generate QR / PDF CV' : 'Save & Continue →' }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
