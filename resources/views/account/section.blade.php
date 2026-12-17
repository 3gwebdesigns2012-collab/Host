@extends('layouts.portal', ['portalType' => 'account'])
@section('title', $title ?? 'Client workspace')
@section('heading', $title ?? 'Client workspace')

@section('content')
<section class="mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <p class="text-sm leading-6 text-slate-600">{{ $subtitle ?? 'Manage digital services, projects, billing and support from the Remitova client portal.' }}</p>
    <a href="{{ route('remitova.dashboard') }}" class="mt-5 inline-flex rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Open client workspace →</a>
</section>
@endsection
