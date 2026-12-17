{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Set New Password — ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<section class="max-w-md mx-auto px-4 py-14">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 p-8">
        <h1 class="text-2xl font-extrabold text-slate-900">Choose a New Password</h1>
        @if(session('status') || session('success'))
            <div class="mt-4 bg-emerald-50 border border-emerald-200 text-emerald-900 rounded-xl p-3 text-xs font-semibold">✓ {{ session('status') ?? session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="mt-4 bg-red-50 border border-red-200 text-red-800 rounded-xl p-3 text-xs font-semibold">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('password.update', [], false) }}" class="mt-5 space-y-4 text-sm">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label class="block font-semibold text-slate-700 mb-1">Email Address</label>
                <input type="email" name="email" value="{{ old('email', $email) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-semibold text-slate-700 mb-1">New Password (min 8)</label>
                <input type="password" name="password" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-semibold text-slate-700 mb-1">Confirm New Password</label>
                <input type="password" name="password_confirmation" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            @include('partials.captcha-widget', ['formKey' => 'reset_password'])
            <button type="submit" class="w-full bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold py-3 rounded-xl">Update Password</button>
        </form>
    </div>
</section>
@endsection
