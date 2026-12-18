@extends('layouts.app')
@section('title', 'Opening ISP workspace — Remitova')
@section('content')
@php($isReseller = ($purpose ?? 'admin_console') === 'reseller_console')
<div class="mx-auto max-w-xl px-4 py-20">
    <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
        <div class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-emerald-50 text-2xl" aria-hidden="true">⌁</div>
        <h1 class="mt-4 text-xl font-extrabold text-slate-950">Opening the ISP {{ $isReseller ? 'reseller workspace' : 'control centre' }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $isReseller ? 'Your verified Remitova account is linked to your reseller membership. Connecting securely…' : 'You are signed in with your Remitova administrator account. Connecting securely…' }}</p>
        <form id="isp-handoff" method="post" action="{{ $consumeUrl ?? '/isp/sso/consume' }}" class="mt-5">
            <input type="hidden" name="ticket" value="{{ $ticket }}">
            <button class="min-h-11 rounded-lg bg-[#0b1325] px-5 text-sm font-bold text-white">Continue to ISP {{ $isReseller ? 'workspace' : 'controls' }}</button>
        </form>
    </section>
</div>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">document.getElementById('isp-handoff')?.submit();</script>
@endsection
