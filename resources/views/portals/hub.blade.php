@extends('layouts.app')

@section('title', 'Portals')

@section('content')
<div class="kad-full py-10">
    <div class="mx-auto max-w-6xl px-4">
        <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">Role-based portal architecture</div>
        <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">Choose your portal</h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Your account can open the portals granted by your roles. Each portal has its own menu, privileges and session — switching portals re-evaluates what you can see and do.</p>

        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="portal-selector">
            @foreach($portalDefs as $slug => $def)
                @php($canOpen = in_array($slug, $portals, true))
                <a href="{{ $canOpen ? '/portals/'.$slug : '#' }}"
                   @unless($canOpen) aria-disabled="true" @endunless
                   data-portal="{{ $slug }}"
                   class="group rounded-2xl border bg-white p-5 shadow-sm transition {{ $canOpen ? 'border-slate-200 hover:border-emerald-400 hover:shadow' : 'border-slate-100 opacity-50 cursor-not-allowed' }}">
                    <div class="flex items-center justify-between">
                        <span class="text-xl">{{ match($slug) { 'admin' => '⚡', 'client' => '👤', 'sales' => '💼', 'technician' => '🔧', 'reseller' => '🏪', 'isp' => '📡', 'affiliate' => '🤝', 'vendor' => '📦', default => '🚪' } }}</span>
                        <span class="rounded-full px-2 py-0.5 text-[9px] font-black uppercase {{ $canOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">{{ $canOpen ? 'Open' : 'No access' }}</span>
                    </div>
                    <h2 class="mt-3 font-extrabold text-slate-950">{{ $def['label'] }}</h2>
                    <p class="mt-1 text-xs text-slate-500">Idle session: {{ $def['session_minutes'] }} minutes</p>
                </a>
            @endforeach
        </div>

        <p class="mt-8 text-xs text-slate-500">Missing a portal you expect? A platform administrator can grant it under <span class="font-bold">Roles &amp; permissions</span>. Denied portal attempts are recorded in the audit log.</p>
    </div>
</div>
@endsection
