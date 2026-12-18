@extends('layouts.admin')
@section('title', 'IT specialist profiles')
@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-black text-slate-900">IT specialist profiles</h1>
        <p class="mt-1 text-sm text-slate-600">Review technology service-provider profiles, verification requirements and trust-badge settings.</p>
    </header>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
    @endif

    <section class="grid gap-4 lg:grid-cols-2">
        @foreach($types as $type)
            <form method="POST" action="{{ route('admin.settings.professionals.type', $type) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
                @csrf
                <div class="flex items-center justify-between gap-3">
                    <div><h2 class="font-extrabold text-slate-900">{{ $type->icon }} {{ $type->name }}</h2><p class="text-xs text-slate-500">{{ $type->profiles_count }} specialist profiles · {{ $type->slug }}</p></div>
                    <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $type->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">{{ $type->is_active ? 'Active' : 'Paused' }}</span>
                </div>
                <label class="block text-xs font-bold text-slate-700">Directory category name
                    <input name="name" required maxlength="120" value="{{ old('name', $type->name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </label>
                <label class="block text-xs font-bold text-slate-700">Referral commission rate (%)
                    <input type="number" name="commission_percent" min="0" max="50" step="0.01" required value="{{ old('commission_percent', $type->commission_percent) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </label>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="requires_kyc" value="1" @checked($type->requires_kyc)> Require profile verification</label>
                    <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="is_active" value="1" @checked($type->is_active)> Publish category</label>
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Save category</button>
                </div>
            </form>
        @endforeach
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-5"><h2 class="font-extrabold">Profile verification requirements</h2><p class="mt-1 text-xs text-slate-500">Review the current evidence checklist used when specialists submit their profiles.</p></div>
        <div class="divide-y divide-slate-100">
            @forelse($kycRules as $rule)
                <div class="flex flex-wrap items-start justify-between gap-3 p-4">
                    <div><p class="font-bold text-sm text-slate-900">{{ $rule->title }} @if($rule->is_required)<span class="text-rose-600">· Required</span>@endif</p><p class="mt-1 text-xs text-slate-600">{{ $rule->description }}</p></div>
                    <span class="text-[10px] font-semibold text-slate-500">{{ $rule->portal_type_slug ?: 'All categories' }} · {{ $rule->is_active ? 'Enabled' : 'Disabled' }}</span>
                </div>
            @empty
                <p class="p-5 text-sm text-slate-500">No verification requirements are configured.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-5"><h2 class="font-extrabold">Trust badge tiers</h2><p class="mt-1 text-xs text-slate-500">Maintain transparent profile milestones and referral commission adjustments.</p></div>
        <div class="grid gap-3 p-5 md:grid-cols-2">
            @foreach($tiers as $tier)
                <form method="POST" action="{{ route('admin.settings.professionals.tier', $tier) }}" class="grid gap-2 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">
                    @csrf
                    <label class="text-xs font-semibold">Tier name<input name="name" required maxlength="60" value="{{ old('name', $tier->name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold">Minimum points<input type="number" name="min_points" min="0" required value="{{ old('min_points', $tier->min_points) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold">Commission discount (%)<input type="number" name="commission_discount_percent" min="0" max="25" step="0.01" required value="{{ old('commission_discount_percent', $tier->commission_discount_percent) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold">Perks<input name="perks" maxlength="300" value="{{ old('perks', $tier->perks) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white sm:col-span-2">Save tier</button>
                </form>
            @endforeach
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-5"><h2 class="font-extrabold">Recent specialist profiles</h2></div>
        <div class="divide-y divide-slate-100">
            @forelse($profiles as $profile)
                <div class="grid gap-4 p-4 lg:grid-cols-[1fr_auto] lg:items-center">
                    <div><p class="font-bold text-slate-900">{{ $profile->full_name }} <span class="text-xs font-normal text-slate-500">· {{ $profile->portalType?->name ?? 'IT specialist' }}</span></p><p class="mt-1 text-xs text-slate-500">{{ $profile->email }} · /pro/{{ $profile->slug }} · {{ ucfirst($profile->kyc_status) }} · {{ (int) $profile->points }} trust points</p></div>
                    <div class="flex flex-wrap gap-2">
                        @foreach(['verify' => 'Verify & publish', 'reject' => 'Request changes'] as $action => $label)
                            <form method="POST" action="{{ route('admin.settings.professionals.review', $profile) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold {{ $action === 'verify' ? 'bg-emerald-600 text-white' : 'text-slate-700' }}">{{ $label }}</button></form>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="p-6 text-center text-sm text-slate-500">No specialist profiles submitted yet.</p>
            @endforelse
        </div>
        <div class="p-4">{{ $profiles->links() }}</div>
    </section>
</div>
@endsection
