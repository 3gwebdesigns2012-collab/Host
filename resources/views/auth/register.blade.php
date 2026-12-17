{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', ($defaultRole ?? 'user') === 'dealer' || ($defaultRole ?? 'user') === 'organization' ? 'Register an Organization Account — ' . \App\Support\BrandingConfig::site()['trade_name'] : 'Create a Client Account — ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<section class="max-w-xl mx-auto px-4 py-12" x-data="{ accountType: '{{ old('account_type', $defaultAccountType ?? $defaultRole ?? 'user') }}', get role() { return this.accountType === 'organization' ? 'organization' : 'user'; } }">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="h-1.5 kenya-gradient-border"></div>
        <div class="p-7 sm:p-9">
            <h1 class="text-2xl font-extrabold text-slate-900" x-text="role === 'organization' ? 'Register Your Organization Account' : 'Create Your Client Account'"></h1>
            <p class="text-xs text-slate-500 mt-1">We will send one unified 6-digit verification code to both your email and phone via SMS.</p>

            @if($errors->any())
                <div class="mt-4 bg-red-50 border border-red-200 text-red-800 rounded-xl p-3.5 text-xs">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @if(($googleEnabled ?? false) || ($facebookEnabled ?? false) || ($appleEnabled ?? false))
                <div class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                    @if($googleEnabled ?? false)
                        <a href="{{ route('social.redirect', 'google') }}" class="text-center border border-slate-300 rounded-xl py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">Google</a>
                    @endif
                    @if($facebookEnabled ?? false)
                        <a href="{{ route('social.redirect', 'facebook') }}" class="text-center bg-[#1877f2] text-white rounded-xl py-2 text-xs font-bold">Facebook</a>
                    @endif
                    @if($appleEnabled ?? false)
                        <a href="{{ route('social.redirect', 'apple') }}" class="text-center bg-black text-white rounded-xl py-2 text-xs font-bold">Apple</a>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('register.post', [], false) }}" class="mt-6 space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 mb-1">Register Account As *</label>
                    <select name="account_type" x-model="accountType" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm font-semibold bg-white">
                        <optgroup label="Remitova accounts">
                            <option value="user">👤 Individual client</option>
                            <option value="organization">🏢 Organization account</option>
                        </optgroup>
                    </select>
                    <input type="hidden" name="role" :value="role">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Full Name *</label>
                        <input type="text" name="name" id="reg_name" value="{{ old('name') }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Phone number (for SMS verification) *</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="0712345678" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold text-slate-700 mb-1">Email Address (for Email OTP) *</label>
                        <input type="email" name="email" value="{{ old('email') }}" required placeholder="you@example.com" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div x-show="role === 'organization'" x-cloak class="sm:col-span-2">
                        <label class="block font-semibold text-slate-700 mb-1">Organization or team name *</label>
                        <input type="text" name="organization_name" value="{{ old('organization_name') }}" :required="role === 'organization'" placeholder="Your organization or team" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Region / County *</label>
                        <select name="county" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                            @foreach(config('kenya.counties', ['Nairobi', 'Mombasa', 'Nakuru', 'Kisumu', 'Kiambu']) as $c)
                                <option value="{{ $c }}" {{ old('county', 'Nairobi') === $c ? 'selected' : '' }}>{{ $c }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Referral Code (optional)</label>
                        <input type="text" name="referral_code" value="{{ old('referral_code', request('ref')) }}" placeholder="REMIXXXXXX" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Password (min 8) *</label>
                        <input type="password" name="password" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Confirm Password *</label>
                        <input type="password" name="password_confirmation" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                    </div>
                </div>

                <p class="text-[11px] text-slate-500">By registering, you agree to our <a href="{{ route('terms') }}" class="underline">Terms of Service</a>, <a href="{{ route('privacy') }}" class="underline">Privacy Policy</a>, and <a href="{{ route('legal.data-security') }}" class="text-emerald-700 font-bold underline">🛡️ Data Security &amp; Compliance Guarantee</a>. Your progress auto-saves so you never lose entered data.</p>

                @include('partials.captcha-widget', ['formKey' => 'register'])

                <button type="submit" class="w-full bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold py-3.5 rounded-xl shadow transition">
                    Create Account &amp; Send 6-Digit Code →
                </button>
            </form>

            <p class="mt-5 text-center text-xs text-slate-600">Already have an account? <a href="{{ route('login') }}" class="font-bold text-[#dc2626] hover:underline">Sign In</a></p>
        </div>
    </div>
</section>
@endsection
