@extends('layouts.admin')
@section('title', 'ISP control centre — Remitova Admin')
@section('heading', 'ISP control centre')
@section('content')
<div class="kad-full py-8 md:py-10">
    <div class="mx-auto max-w-7xl px-4">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div><div class="text-[10px] font-black uppercase tracking-[.18em] text-sky-700">Remitova admin / ISP</div><h1 class="kad-h2 mt-2 font-extrabold text-slate-950">Central ISP control centre</h1><p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">The Remitova administrator owns the ISP catalogue, access, payment methods and network operations. ISP records remain in their own prefixed tables in the shared database.</p></div>
            <a href="{{ route('admin.remitova.isp.console') }}" class="inline-flex min-h-11 items-center rounded-lg bg-[#0b1325] px-5 text-xs font-bold text-white">Open full ISP operations console →</a>
        </div>
        @if(session('success'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-900">{{ session('error') }}</div>@endif
        @if(!$centralWorkspaceReady)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                <strong>The ISP platform is not reachable yet.</strong>
                <p class="mt-1 text-xs leading-5">The control centre talks to the independently deployed ISP app over a signed service boundary (default mount: <code>{{ $ispBaseUrl }}</code>). Paste the ISP app URL and its shared secret below to connect — no .env editing required.</p>
                @if($ispErrorMessage)<p class="mt-2 rounded-lg bg-white/70 px-3 py-2 text-[11px] font-semibold">Reason: {{ $ispErrorMessage }}</p>@endif
            </div>
            <section class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-7">
                <h2 class="text-base font-extrabold text-slate-950">Connect the ISP platform</h2>
                <p class="mt-1 text-xs leading-5 text-slate-500">The shared secret must exactly match <code>REMITOVA_ISP_SHARED_SECRET</code> in the ISP app's <code>.env</code> (stored encrypted in this admin database). HTTPS is required in production.</p>
                <form method="post" action="{{ route('admin.remitova.isp.settings') }}" class="mt-4 grid gap-3 sm:grid-cols-2">@csrf
                    <label class="text-[11px] font-bold">ISP base URL
                        <input name="base_url" type="url" required maxlength="300" value="{{ old('base_url', $ispBaseUrl) }}" placeholder="https://your-domain.com/isp" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs">
                    </label>
                    <label class="text-[11px] font-bold">Shared secret (min 32 characters)
                        <input name="shared_secret" type="password" required minlength="32" maxlength="500" autocomplete="off" placeholder="{{ $ispConfigured ? 'Stored secret is set — paste to replace' : 'Paste the ISP app shared secret' }}" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs">
                    </label>
                    <div class="sm:col-span-2"><button class="min-h-10 rounded-lg bg-[#0b1325] px-5 text-xs font-bold text-white">Save &amp; reconnect</button></div>
                </form>
            </section>
        @else
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(280px,.65fr)]">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-7">
                    <div class="flex items-start justify-between gap-3"><div><h2 class="text-lg font-extrabold text-slate-950">Public internet packages</h2><p class="mt-1 text-xs leading-5 text-slate-500">These packages are shown in the authenticated Remitova ISP tab. Prices use KES; package and payment records are stored in the ISP-prefixed tables.</p></div><span class="rounded-full bg-sky-50 px-3 py-1.5 text-[10px] font-bold text-sky-800">{{ $packages->count() }} packages</span></div>
                    <form method="post" action="{{ route('admin.remitova.isp.packages.store') }}" class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3">@csrf
                        <label class="text-[11px] font-bold">Package name<input name="name" required maxlength="120" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="text-[11px] font-bold">Speed (Mbps)<input name="speed_mbps" type="number" min="1" max="100000" required class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="text-[11px] font-bold">Price (whole KES)<input name="price" type="number" min="1" step="1" required class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <input type="hidden" name="currency" value="KES">
                        <label class="text-[11px] font-bold">Validity (minutes)<input name="validity_minutes" type="number" min="1" max="525600" value="1440" required class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="text-[11px] font-bold">Data cap (MB, optional)<input name="data_cap_mb" type="number" min="1" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="flex items-center gap-2 self-end text-[11px] font-bold"><input type="checkbox" name="enabled" value="1" checked> Available for customers</label>
                        <button class="min-h-10 rounded-lg bg-emerald-700 px-4 text-xs font-bold text-white sm:col-span-2 lg:col-span-3">Add ISP package</button>
                    </form>
                    <div class="mt-5 space-y-3">
                        @forelse($packages as $package)
                            <form method="post" action="{{ route('admin.remitova.isp.packages.update', $package->id) }}" class="grid gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-4">@csrf
                                <label class="text-[10px] font-bold">Name<input name="name" required maxlength="120" value="{{ $package->name }}" class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold">Mbps<input name="speed_mbps" type="number" min="1" value="{{ $package->speed_mbps }}" required class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold">Price KES<input name="price" type="number" min="1" step="0.01" value="{{ number_format((int)$package->price_minor / 100, 0, '.', '') }}" required class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold">Validity minutes<input name="validity_minutes" type="number" min="1" value="{{ $package->validity_minutes }}" required class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold">Data cap MB<input name="data_cap_mb" type="number" min="1" value="{{ $package->data_cap_mb }}" class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <input type="hidden" name="currency" value="KES">
                                <label class="flex items-center gap-2 self-end text-[10px] font-bold"><input type="checkbox" name="enabled" value="1" @checked((bool)$package->enabled)> Published</label>
                                <button class="min-h-9 rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold text-slate-800">Save package</button>
                            </form>
                        @empty
                            <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No packages configured yet.</div>
                        @endforelse
                    </div>
                </section>
                <section class="rounded-2xl border border-sky-200 bg-white p-5 shadow-sm md:p-7">
                    <div class="flex items-start justify-between gap-3"><div><h2 class="text-lg font-extrabold text-slate-950">ISP operator subscriptions</h2><p class="mt-1 text-xs leading-5 text-slate-500">These are the software plans paid by operators through their Remitova portal. They are separate from internet bundles that operators sell to their own customers.</p></div><span class="rounded-full bg-sky-50 px-3 py-1.5 text-[10px] font-bold text-sky-800">{{ $plans->count() }} plans</span></div>
                    <form method="post" action="{{ route('admin.remitova.isp.reseller-plans.store') }}" class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">@csrf
                        <label class="text-[11px] font-bold">Plan name<input name="name" required maxlength="120" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="text-[11px] font-bold">Price (KES)<input name="price" type="number" min="1" step="1" required class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <input type="hidden" name="currency" value="KES">
                        <label class="text-[11px] font-bold">Billing period<select name="billing_period" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs"><option value="monthly">Monthly</option><option value="annual">Annual</option></select></label>
                        <label class="text-[11px] font-bold">Short description<input name="summary" maxlength="2000" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                        <label class="text-[11px] font-bold sm:col-span-2">Features (one per line)<textarea name="features" rows="3" class="mt-1 w-full rounded-lg border border-slate-200 p-3 text-xs"></textarea></label>
                        <label class="text-[11px] font-bold sm:col-span-2">Limits JSON<textarea name="limits" rows="2" placeholder='{"clients":500}' class="mt-1 w-full rounded-lg border border-slate-200 p-3 font-mono text-xs"></textarea></label>
                        <label class="flex items-center gap-2 text-[11px] font-bold"><input type="checkbox" name="enabled" value="1" checked> Enabled</label>
                        <label class="flex items-center gap-2 text-[11px] font-bold"><input type="checkbox" name="show_on_website" value="1" checked> Offer in ISP portal</label>
                        <button class="min-h-10 rounded-lg bg-sky-700 px-4 text-xs font-bold text-white sm:col-span-2">Add operator subscription plan</button>
                    </form>
                    <div class="mt-5 space-y-3">
                        @forelse($plans as $plan)
                            <form method="post" action="{{ route('admin.remitova.isp.reseller-plans.update', $plan->id) }}" class="grid gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">@csrf
                                <label class="text-[10px] font-bold">Name<input name="name" required maxlength="120" value="{{ $plan->name }}" class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold">Price KES<input name="price" type="number" min="1" step="1" value="{{ number_format((int)$plan->price_minor / 100, 0, '.', '') }}" required class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <input type="hidden" name="currency" value="KES">
                                <label class="text-[10px] font-bold">Billing period<select name="billing_period" class="mt-1 min-h-9 w-full rounded border border-slate-200 bg-white px-2 text-xs"><option value="monthly" @selected($plan->billing_period === 'monthly')>Monthly</option><option value="annual" @selected($plan->billing_period === 'annual')>Annual</option></select></label>
                                <label class="text-[10px] font-bold">Description<input name="summary" maxlength="2000" value="{{ $plan->summary ?? '' }}" class="mt-1 min-h-9 w-full rounded border border-slate-200 px-2 text-xs"></label>
                                <label class="text-[10px] font-bold sm:col-span-2">Features, one per line<textarea name="features" rows="2" class="mt-1 w-full rounded border border-slate-200 p-2 text-xs">{{ implode("\n", json_decode((string)($plan->features ?? '[]'), true) ?: []) }}</textarea></label>
                                <label class="text-[10px] font-bold sm:col-span-2">Limits JSON<textarea name="limits" rows="2" class="mt-1 w-full rounded border border-slate-200 p-2 font-mono text-xs">{{ json_encode(json_decode((string)($plan->limits ?? '{}'), true) ?: [], JSON_PRETTY_PRINT) }}</textarea></label>
                                <label class="flex items-center gap-2 text-[10px] font-bold"><input type="checkbox" name="enabled" value="1" @checked((bool)$plan->enabled)> Enabled</label>
                                <label class="flex items-center gap-2 text-[10px] font-bold"><input type="checkbox" name="show_on_website" value="1" @checked((bool)$plan->show_on_website)> Visible in portal</label>
                                <button class="min-h-9 rounded-lg border border-sky-300 bg-white px-3 text-xs font-bold text-sky-900 sm:col-span-2">Save operator plan</button>
                            </form>
                        @empty
                            <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No operator subscription plans configured.</div>
                        @endforelse
                    </div>
                </section>
                <aside class="space-y-4">
                    <section class="rounded-2xl border border-slate-200 bg-white p-5"><h2 class="font-extrabold">Main payment settings</h2><p class="mt-2 text-xs leading-5 text-slate-600">ISP purchases use Remitova’s existing checkout and only the active payment methods below. Turn methods on or off in the main Remitova payment settings.</p><ul class="mt-3 space-y-2 text-xs">@forelse($paymentMethods as $method)<li class="flex justify-between gap-2 border-b border-slate-100 pb-2"><span>{{ $method->name }}</span><span class="font-semibold text-emerald-700">Enabled · KES</span></li>@empty<li class="text-amber-800">No payment method is enabled for KES.</li>@endforelse</ul></section>
                    <section class="rounded-2xl border border-sky-200 bg-sky-50 p-5"><h2 class="font-extrabold text-sky-950">All network controls</h2><p class="mt-2 text-xs leading-5 text-sky-900">Routers, RADIUS, clients, service areas, operational settings, reporting and ISP features open inside this Remitova site. This handoff uses your current Remitova admin session—there is no separate ISP admin password.</p><a href="{{ route('admin.remitova.isp.console') }}" class="mt-4 inline-flex min-h-10 items-center rounded-lg bg-[#0b1325] px-4 text-xs font-bold text-white">Enter ISP operations →</a></section>
                    <a href="/portal/isp" class="inline-flex min-h-10 items-center text-xs font-bold text-sky-800">Preview the customer ISP tab →</a>
                </aside>
            </div>
        @endif
    </div>
</div>
@endsection
