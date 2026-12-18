{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $brandSite = \App\Support\BrandingConfig::site();
@endphp
@extends('layouts.app')
@section('title', \App\Support\SeoMetaResolver::pageTitle($seo ?? null) ?? ('Contact Us | ' . $brandSite['trade_name']))
@section('meta_description', \App\Support\SeoMetaResolver::pageDescription($seo ?? null) ?? '')
@section('content')
<div class="max-w-5xl mx-auto px-4 md:px-8 py-12 grid grid-cols-1 md:grid-cols-12 gap-8">
    <div class="md:col-span-5 bg-[#0b1325] text-white rounded-2xl p-8 space-y-5">
        <h1 class="text-2xl font-black">Get in Touch</h1>
        <p class="text-xs text-slate-300 leading-relaxed">Our {{ $brandSite['country_name'] ?? 'Kenya' }} team can help with software and website projects, hosting, cloud services, cybersecurity, SEO, billing and technical support.</p>
        <div class="space-y-3 text-sm">
            <p><strong>Address:</strong> {{ $brandSite['physical_address'] ?: 'Set in Admin → Settings → Brand & Contacts' }}</p>
            @if(! empty($brandSite['postal_address']))
                <p><strong>Postal:</strong> {{ $brandSite['postal_address'] }}</p>
            @endif
            <p><strong>Phone:</strong> {{ $brandSite['phone_primary'] ?: 'Set in Admin Brand Settings' }}</p>
            <p><strong>Email:</strong> {{ $brandSite['email_primary'] ?: 'Set in Admin Brand Settings' }}</p>
            @if(! empty($brandSite['working_hours']))
                <p><strong>Hours:</strong> {{ $brandSite['working_hours'] }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2 pt-2 text-xs font-bold">
            @if(! empty($brandSite['maps_url']))
                <a href="{{ $brandSite['maps_url'] }}" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white">🗺️ Google Maps →</a>
            @endif
            <a href="{{ route('contact.offices') }}" class="px-3 py-1.5 rounded-lg bg-[#dc2626] hover:bg-red-700 text-white">📍 Regional Offices →</a>
        </div>
    </div>
    <form method="POST" action="{{ route('contact.submit') }}" class="md:col-span-7 bg-white rounded-2xl border border-slate-200 p-8 shadow-sm space-y-4 text-sm">
        @csrf
        <h2 class="text-xl font-black text-[#0b1325]">Send Us a Message</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <input type="text" name="name" required placeholder="Full Name" class="border border-slate-300 rounded-lg px-3 py-2.5">
            <input type="email" name="email" required placeholder="Email Address" class="border border-slate-300 rounded-lg px-3 py-2.5">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <input type="tel" name="phone" placeholder="Phone number" class="border border-slate-300 rounded-lg px-3 py-2.5">
            <input type="text" name="subject" required placeholder="Subject" class="border border-slate-300 rounded-lg px-3 py-2.5">
        </div>
        <textarea name="message" rows="4" required placeholder="How can we help you?" class="w-full border border-slate-300 rounded-lg px-3 py-2.5 tinymce-editor"></textarea>
        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-bold px-6 py-3 rounded-lg transition">Send Message →</button>
    </form>
</div>
@endsection
