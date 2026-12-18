{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', '5-Step Onboarding & KYC — Referral Partner Portal')

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-4xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        {{-- Step Indicator --}}
        <div class="grid grid-cols-5 gap-2 text-center text-[11px] font-black">
            @foreach([1 => '1. Personal', 2 => '2. M-Pesa / Bank', 3 => '3. KRA PIN', 4 => '4. ID & Selfie', 5 => '5. Terms & Quiz'] as $n => $lbl)
                <a href="{{ route('sales-agent.onboarding', ['step' => $n]) }}"
                   class="py-2.5 px-2 rounded-xl border {{ $step === $n ? 'bg-[#0b1325] text-white border-[#0b1325]' : ($step > $n ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-white text-slate-500 border-slate-200') }}">
                    {{ $lbl }}
                </a>
            @endforeach
        </div>

        <form method="POST" action="{{ route('sales-agent.onboarding.save') }}" enctype="multipart/form-data"
              class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-4 shadow-sm">
            @csrf
            <input type="hidden" name="step" value="{{ $step }}">

            @if($step === 1)
                <h2 class="text-lg font-black">Step 1: Personal Details &amp; Monthly Target</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div><label class="block font-bold mb-1">Full Name *</label><input type="text" name="name" required value="{{ $agent->user?->name }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Phone / WhatsApp *</label><input type="text" name="phone" required value="{{ $agent->user?->phone }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">County</label>
                        <select name="county" class="w-full px-3 py-2.5 rounded-xl border border-slate-300">
                            @foreach($counties as $c)<option value="{{ $c }}" @selected($agent->user?->county === $c)>{{ $c }}</option>@endforeach
                        </select>
                    </div>
                    <div><label class="block font-bold mb-1">Monthly Goal (KES)</label><input type="number" name="monthly_goal_kes" value="{{ $agent->monthly_goal_kes }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div class="sm:col-span-2"><label class="block font-bold mb-1">Town / Physical Address</label><input type="text" name="address" value="{{ $agent->address }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
            @elseif($step === 2)
                <h2 class="text-lg font-black">Step 2: M-Pesa &amp; Optional Bank Payout Details</h2>
                @php $bank = (array) ($agent->bank_account_json ?? []); @endphp
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div><label class="block font-bold mb-1">M-Pesa Phone Number (2547...) *</label><input type="text" name="mpesa_number" required value="{{ $agent->mpesa_number }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 font-mono"></div>
                    <div><label class="block font-bold mb-1">Registered M-Pesa Name *</label><input type="text" name="mpesa_name" required value="{{ $agent->mpesa_name }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Bank Name (optional)</label><input type="text" name="bank_name" value="{{ $bank['bank_name'] ?? '' }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Account Number (optional)</label><input type="text" name="bank_account" value="{{ $bank['account_number'] ?? '' }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                    <div class="sm:col-span-2"><label class="block font-bold mb-1">Bank Branch (optional)</label><input type="text" name="bank_branch" value="{{ $bank['branch'] ?? '' }}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300"></div>
                </div>
            @elseif($step === 3)
                <h2 class="text-lg font-black">Step 3: Tax Compliance (KRA PIN) &amp; Experience</h2>
                <div class="space-y-4 text-xs">
                    <div><label class="block font-bold mb-1">KRA PIN (for {{ $settings->withholding_tax_percent }}% statutory WHT filing) *</label><input type="text" name="kra_pin" required value="{{ $agent->kra_pin }}" placeholder="A012345678Z" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 font-mono uppercase"></div>
                    <div><label class="block font-bold mb-1">Marketing Channels &amp; Digital Services Experience</label><textarea name="marketing_experience" rows="4" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 tinymce-editor">{{ $agent->marketing_experience }}</textarea></div>
                </div>
            @elseif($step === 4)
                <h2 class="text-lg font-black">Step 4: National ID &amp; Selfie Verification (Private Storage)</h2>
                <p class="text-xs text-slate-600">Documents are stored strictly outside the public web root and reviewed only by Admin.</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div class="p-3 rounded-xl border border-dashed border-slate-300">
                        <label class="block font-bold mb-1">National ID — Front</label>
                        <input type="file" name="national_id_front" accept=".jpg,.jpeg,.png,.pdf,.webp" class="w-full text-[11px]">
                        @if($agent->national_id_front)<div class="text-emerald-700 font-bold mt-1">✓ Uploaded</div>@endif
                    </div>
                    <div class="p-3 rounded-xl border border-dashed border-slate-300">
                        <label class="block font-bold mb-1">National ID — Back</label>
                        <input type="file" name="national_id_back" accept=".jpg,.jpeg,.png,.pdf,.webp" class="w-full text-[11px]">
                        @if($agent->national_id_back)<div class="text-emerald-700 font-bold mt-1">✓ Uploaded</div>@endif
                    </div>
                    <div class="p-3 rounded-xl border border-dashed border-slate-300">
                        <label class="block font-bold mb-1">Clear Selfie Photo</label>
                        <input type="file" name="selfie_file" accept=".jpg,.jpeg,.png,.webp" class="w-full text-[11px]">
                        @if($agent->selfie_path)<div class="text-emerald-700 font-bold mt-1">✓ Uploaded</div>@endif
                    </div>
                </div>
            @else
                <h2 class="text-lg font-black">Step 5: Agreement &amp; Fast Certification Quiz</h2>
                <div class="p-4 rounded-xl bg-slate-50 border text-xs text-slate-700 space-y-2">
                    <p>• I understand my Services Referral Partner profile is strictly <strong>private</strong> (never publicly listed).</p>
                    <p>• Self-referrals, fake accounts &amp; misleading discount claims are prohibited and forfeit commissions.</p>
                    <p>• Weekly {{ $settings->payout_day }} payouts require a minimum KES {{ number_format((float) $settings->payout_threshold_kes) }} approved balance and are subject to {{ $settings->withholding_tax_percent }}% Kenya Withholding Tax.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-bold mb-1">Quick Quiz 1: What is the Kenya statutory WHT deducted?</label>
                        <select name="quiz_wht" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                            <option value="5">5%</option>
                            <option value="20">20%</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Quick Quiz 2: How many days does the referral cookie track?</label>
                        <select name="quiz_cookie" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                            <option value="90">90 Days</option>
                            <option value="7">7 Days</option>
                        </select>
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-black text-slate-900">
                    <input type="checkbox" name="accept_terms" value="1" required @checked($agent->terms_accepted_at)>
                    I accept the Services Referral Partner Terms &amp; Conduct Policy *
                </label>
            @endif

            <div class="flex justify-between pt-4 border-t border-slate-100">
                @if($step > 1)
                    <a href="{{ route('sales-agent.onboarding', ['step' => $step - 1]) }}" class="px-4 py-2.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">← Previous</a>
                @else
                    <span></span>
                @endif
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white text-xs font-black">
                    {{ $step < 5 ? 'Save & Continue →' : 'Submit KYC & Complete ✓' }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
