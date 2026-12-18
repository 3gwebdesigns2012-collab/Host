{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('heading', 'Delete Account')
@section('title', 'Delete Account — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<div class="max-w-7xl mx-auto px-4 md:px-8 py-8 space-y-4">
    <div class="w-full bg-white rounded-2xl border border-red-200 p-6 max-w-xl">
        <h1 class="text-xl font-extrabold text-red-700">Delete Account (KDPA Right to Erasure)</h1>
        <p class="text-xs text-slate-600 mt-2 leading-relaxed">Download a copy of your data first if needed via <a href="{{ route('account.export-data') }}" class="underline font-bold">Export My Data</a>. Enter your password below to deactivate and soft-delete your account.</p>
        <form method="POST" action="{{ route('account.destroy') }}" class="mt-5 space-y-3 text-sm" onsubmit="return confirm('Permanently delete your account?')">
            @csrf @method('DELETE')
            <input type="password" name="password" required placeholder="Confirm your current password" class="w-full border border-red-300 rounded-xl px-3.5 py-2.5">
            <button class="bg-red-600 hover:bg-red-700 text-white font-bold px-5 py-2.5 rounded-xl text-xs">Delete My Account</button>
        </form>
    </div>
</div>
@endsection
