@extends('layouts.admin')
@section('title', 'Order flow — Remitova Admin')
@section('heading', 'Order flow & fulfillment')
@section('content')
<div class="kad-full py-8 md:py-10">
    <div class="mx-auto max-w-7xl px-4">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div><div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">Remitova admin / orders</div><h1 class="kad-h2 mt-2 font-extrabold text-slate-950">Order flow, status history &amp; fulfillment</h1><p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Every order transition is recorded with actor, reason and timestamp. Paid orders queue idempotent fulfillment jobs with 1m/5m/30m/2h/12h backoff; five failed attempts dead-letter here for manual retry.</p></div>
        </div>

        @if(session('success'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-900">{{ session('error') }}</div>@endif

        <div class="mb-5 flex flex-wrap gap-2">
            @foreach($statusCounts as $countRow)
                <a href="{{ route('admin.remitova.orders', array_filter(['status' => $countRow->status])) }}" class="rounded-full border px-3 py-1.5 text-[11px] font-bold {{ $statusFilter === $countRow->status ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-600' }}">{{ \Illuminate\Support\Str::headline($countRow->status) }} · {{ $countRow->total }}</a>
            @endforeach
        </div>

        @if($deadLetters->isNotEmpty())
        <section class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-5">
            <h2 class="text-sm font-extrabold text-rose-900">Failed &amp; dead-lettered fulfillments ({{ $deadLetters->count() }})</h2>
            <div class="mt-3 space-y-2">
                @foreach($deadLetters as $dead)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-rose-100 bg-white px-3 py-2 text-xs">
                    <div><strong>#{{ $dead->order_id }} · {{ $dead->type }}</strong>
                        <span class="ml-2 rounded px-1.5 py-0.5 text-[10px] font-bold {{ $dead->status === 'dead_letter' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700' }}">{{ $dead->status }}</span>
                        <span class="text-slate-500">attempts {{ $dead->attempts }}/{{ $dead->max_attempts }}</span>
                        @if($dead->next_retry_at)<span class="text-slate-500">· retry {{ \Illuminate\Support\Carbon::parse($dead->next_retry_at)->format('d M H:i') }}</span>@endif
                        @if($dead->last_error)<div class="mt-1 max-w-3xl text-[10px] text-rose-600">{{ \Illuminate\Support\Str::limit($dead->last_error, 240) }}</div>@endif
                    </div>
                    <form method="post" action="{{ route('admin.remitova.orders.fulfillments.retry', $dead->id) }}">@csrf
                        <button class="rounded bg-[#0b1325] px-3 py-1.5 text-[10px] font-bold text-white">Retry now</button>
                    </form>
                </div>
                @endforeach
            </div>
        </section>
        @endif

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <form method="get" action="{{ route('admin.remitova.orders') }}" class="mb-4 flex flex-wrap gap-2">
                    <input name="q" value="{{ $search }}" placeholder="Search order number, client email…" class="min-h-10 flex-1 rounded-lg border border-slate-200 px-3 text-xs">
                    <select name="status" class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs">
                        <option value="">All statuses</option>
                        @foreach(\App\Services\Orders\OrderLifecycle::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" @selected($statusFilter === $statusOption)>{{ \Illuminate\Support\Str::headline($statusOption) }}</option>
                        @endforeach
                    </select>
                    <button class="min-h-10 rounded-lg bg-slate-100 px-4 text-xs font-bold text-slate-700">Filter</button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left">
                        <thead><tr class="border-b border-slate-200 text-[10px] font-black uppercase tracking-wide text-slate-400">
                            <th class="px-3 py-3">Order</th><th class="px-3 py-3">Client</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Total</th><th class="px-3 py-3">Source</th><th class="px-3 py-3">Created</th><th></th>
                        </tr></thead>
                        <tbody>
                        @forelse($orders as $order)
                            <tr class="border-b border-slate-100 text-xs {{ $selected && (int) $selected->id === (int) $order->id ? 'bg-emerald-50' : '' }}">
                                <td class="px-3 py-3 font-bold">{{ $order->number }}</td>
                                <td class="px-3 py-3 text-slate-600">{{ $order->client_email ?: '—' }}</td>
                                <td class="px-3 py-3"><span class="rounded-md bg-amber-50 px-2 py-1 text-[10px] font-bold text-amber-800">{{ \Illuminate\Support\Str::headline($order->status) }}</span></td>
                                <td class="px-3 py-3 font-bold">{{ $order->currency }} {{ number_format((float) $order->total, 2) }}</td>
                                <td class="px-3 py-3 text-slate-500">{{ $order->source ?? '—' }}</td>
                                <td class="px-3 py-3 text-slate-500">{{ \Illuminate\Support\Carbon::parse($order->created_at)->format('d M Y H:i') }}</td>
                                <td class="px-3 py-3 text-right"><a class="font-bold text-emerald-800" href="{{ route('admin.remitova.orders', array_filter(['order' => $order->id, 'status' => $statusFilter, 'q' => $search])) }}">Open →</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-3 py-10 text-center text-sm text-slate-500">No orders match this filter.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $orders->links() }}</div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                @if(! $selected)
                    <p class="py-16 text-center text-sm text-slate-500">Select <strong>Open →</strong> on an order to inspect its line items, status history, invoices and fulfillment ledger.</p>
                @else
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><h2 class="text-base font-extrabold">{{ $selected->number }}</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ $selected->client_name ?: '—' }} · {{ $selected->client_email ?: '—' }}</p></div>
                        <span class="rounded-md bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800">{{ \Illuminate\Support\Str::headline($selected->status) }}</span>
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-xs">
                        <div><dt class="text-[10px] font-bold uppercase text-slate-400">Total</dt><dd class="font-extrabold">{{ $selected->currency }} {{ number_format((float) $selected->total, 2) }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase text-slate-400">Source</dt><dd class="font-bold">{{ $selected->source ?? 'storefront' }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase text-slate-400">Paid at</dt><dd>{{ $selected->paid_at ? \Illuminate\Support\Carbon::parse($selected->paid_at)->format('d M Y H:i') : '—' }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase text-slate-400">Activated at</dt><dd>{{ $selected->activated_at ? \Illuminate\Support\Carbon::parse($selected->activated_at)->format('d M Y H:i') : '—' }}</dd></div>
                    </dl>

                    @if($items->isNotEmpty())
                    <div class="mt-5"><h3 class="text-[10px] font-black uppercase tracking-wide text-slate-400">Line items</h3>
                        <ul class="mt-2 divide-y divide-slate-100">
                        @foreach($items as $item)
                            <li class="flex items-center justify-between py-2 text-xs"><span><strong>{{ $item->description }}</strong><span class="ml-2 text-[10px] text-slate-400">{{ $item->product_type }} × {{ $item->quantity }}</span></span><span class="font-bold">{{ $item->currency }} {{ number_format((float) $item->amount, 2) }}</span></li>
                        @endforeach
                        </ul></div>
                    @endif

                    @if($invoices->isNotEmpty())
                    <div class="mt-5"><h3 class="text-[10px] font-black uppercase tracking-wide text-slate-400">Invoices</h3>
                        <ul class="mt-2 divide-y divide-slate-100">
                        @foreach($invoices as $invoice)
                            <li class="flex items-center justify-between py-2 text-xs"><span><strong>{{ $invoice->number }}</strong> <span class="text-slate-400">due {{ $invoice->due_at }}</span></span><span><span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold">{{ $invoice->status }}</span> <strong>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</strong></span></li>
                        @endforeach
                        </ul></div>
                    @endif

                    @if($fulfillments->isNotEmpty())
                    <div class="mt-5"><h3 class="text-[10px] font-black uppercase tracking-wide text-slate-400">Fulfillment ledger</h3>
                        <ul class="mt-2 space-y-2">
                        @foreach($fulfillments as $ful)
                            <li class="rounded-lg border border-slate-100 p-2.5 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span><strong>{{ $ful->type }}</strong> <span class="rounded px-1.5 py-0.5 text-[10px] font-bold {{ $ful->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : ($ful->status === 'dead_letter' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">{{ $ful->status }}</span></span>
                                    <span class="text-[10px] text-slate-500">attempts {{ $ful->attempts }}/{{ $ful->max_attempts }}@if($ful->next_retry_at) · next {{ \Illuminate\Support\Carbon::parse($ful->next_retry_at)->format('d M H:i') }}@endif</span>
                                </div>
                                @if($ful->last_error)<div class="mt-1 text-[10px] text-rose-600">{{ \Illuminate\Support\Str::limit($ful->last_error, 220) }}</div>@endif
                                @if(! in_array($ful->status, ['completed', 'queued'], true))
                                <form method="post" action="{{ route('admin.remitova.orders.fulfillments.retry', $ful->id) }}" class="mt-2">@csrf
                                    <button class="rounded border border-slate-300 bg-white px-3 py-1 text-[10px] font-bold text-slate-700">Retry now</button>
                                </form>
                                @endif
                            </li>
                        @endforeach
                        </ul></div>
                    @endif

                    @if($history->isNotEmpty())
                    <div class="mt-5"><h3 class="text-[10px] font-black uppercase tracking-wide text-slate-400">Status history ({{ $history->count() }})</h3>
                        <ol class="mt-2 space-y-2 border-l border-slate-200 pl-4">
                        @foreach($history as $hop)
                            <li class="text-xs">
                                <strong>{{ \Illuminate\Support\Str::headline($hop->to_status) }}</strong>@if($hop->from_status) <span class="text-slate-400">from {{ \Illuminate\Support\Str::headline($hop->from_status) }}</span>@endif
                                <div class="text-[10px] text-slate-400">{{ \Illuminate\Support\Carbon::parse($hop->created_at)->format('d M Y H:i:s') }} · {{ $hop->actor_type }}{{ $hop->actor_label ? ' · '.$hop->actor_label : '' }}</div>
                                @if($hop->reason)<div class="text-[10px] text-slate-500">{{ $hop->reason }}</div>@endif
                            </li>
                        @endforeach
                        </ol></div>
                    @endif
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
