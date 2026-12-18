{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('heading', 'Security & Password')
@section('title', 'Security & Password — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<div class="max-w-7xl mx-auto px-4 md:px-8 py-8 space-y-4">
    <div class="w-full bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
        <h1 class="text-xl font-extrabold text-slate-900">Security &amp; Password</h1>
        <form method="POST" action="{{ route('account.security.password') }}" class="max-w-md space-y-4 text-sm">
            @csrf @method('PUT')
            <div><label class="block text-xs font-bold mb-1">Current Password *</label><input type="password" name="current_password" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
            <div><label class="block text-xs font-bold mb-1">New Password (min 8) *</label><input type="password" name="password" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
            <div><label class="block text-xs font-bold mb-1">Confirm New Password *</label><input type="password" name="password_confirmation" required minlength="8" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
            <button class="bg-[#dc2626] text-white font-bold px-6 py-2.5 rounded-xl text-xs">Update Password</button>
        </form>
    </div>
</div>
@endsection
