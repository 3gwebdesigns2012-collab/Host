{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', $page->title.' — '.$brand['trade_name'])
@section('meta_description', $page->title.' for '.$brand['trade_name'].' in '.$tenant->country_name.'.')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-10">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-10">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4 mb-6">
            <div>
                <span class="text-[11px] font-black uppercase tracking-wider text-red-600">{{ $tenant->country_name }} Legal Notice</span>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 mt-1">{{ $page->title }}</h1>
            </div>
            <div class="text-right text-xs text-slate-500">
                <div>Version <strong>{{ $page->version }}</strong></div>
                @if($page->published_at)
                    <div>Effective {{ $page->published_at->format('M j, Y') }}</div>
                @endif
            </div>
        </div>
        @if($page->law_reference)
            <div class="mb-6 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-700">
                <strong>Governing Framework:</strong> {{ $page->law_reference }}
            </div>
        @endif
        <div class="prose prose-slate max-w-none text-sm leading-relaxed space-y-3">
            {!! \App\Support\HtmlSanitizer::clean($page->content_html) !!}
        </div>
    </div>
</div>
@endsection
