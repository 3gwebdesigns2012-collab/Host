{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', $title)
@section('heading', $title)

@section('content')
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 text-xs space-y-5">
    @if($section === 'subscriptions')
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Client / Organization</th><th class="p-3">Service or package</th><th class="p-3">Order total</th><th class="p-3">Status</th><th class="p-3">Created</th></tr></thead>
        <tbody class="divide-y">@forelse($subscriptions as $s)<tr><td class="p-3 font-bold">{{ $s->organization_name ?: ($s->client_name ?: '—') }}</td><td class="p-3">{{ $s->service_name }}</td><td class="p-3 font-semibold">{{ strtoupper($s->currency ?: 'USD') }} {{ number_format((float) $s->total, 2) }}</td><td class="p-3 uppercase">{{ $s->status }}</td><td class="p-3">{{ \Illuminate\Support\Carbon::parse($s->created_at)->format('d M Y') }}</td></tr>@empty<tr><td colspan="5" class="p-6 text-center text-slate-500">No service orders recorded yet.</td></tr>@endforelse</tbody></table>
        {{ $subscriptions->links() }}
    @elseif($section === 'transactions')
        <div class="flex flex-wrap items-center gap-4 text-xs"><strong>Paid totals by currency:</strong>@forelse($paidByCurrency as $total)<span class="rounded-lg bg-emerald-50 px-3 py-1.5 font-bold text-emerald-800">{{ strtoupper($total->currency ?: 'USD') }} {{ number_format((float) $total->total, 2) }}</span>@empty<span class="text-slate-500">No completed transactions yet.</span>@endforelse</div>
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Transaction</th><th class="p-3">Client</th><th class="p-3">Gateway</th><th class="p-3">Amount</th><th class="p-3">Status</th><th class="p-3">Date</th></tr></thead>
        <tbody class="divide-y">@forelse($payments as $p)<tr><td class="p-3 font-mono">{{ $p->gateway_reference ?: '#'.$p->id }}</td><td class="p-3">{{ $p->client_name ?: '—' }}</td><td class="p-3 uppercase">{{ $p->gateway ?: '—' }}</td><td class="p-3 font-bold">{{ strtoupper($p->currency ?: 'USD') }} {{ number_format((float) $p->amount, 2) }}</td><td class="p-3">{{ $p->status }}</td><td class="p-3">{{ \Illuminate\Support\Carbon::parse($p->created_at)->format('d M Y H:i') }}</td></tr>@empty<tr><td colspan="6" class="p-6 text-center text-slate-500">No transactions yet.</td></tr>@endforelse</tbody></table>
        {{ $payments->links() }}
    @elseif($section === 'payouts')
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Ref</th><th class="p-3">Partner / client</th><th class="p-3">Method</th><th class="p-3">Destination</th><th class="p-3">Amount</th><th class="p-3">Status</th><th class="p-3">Action</th></tr></thead>
        <tbody class="divide-y">@forelse($payouts as $po)<tr><td class="p-3 font-mono">{{ $po->reference }}</td><td class="p-3 font-bold">{{ $po->user?->organization_name ?? $po->user?->name ?? '—' }}</td><td class="p-3">{{ $po->method }}</td><td class="p-3">{{ $po->destination }}</td><td class="p-3 font-bold">{{ strtoupper($po->currency ?: 'USD') }} {{ number_format((float) $po->amount, 2) }}</td><td class="p-3 uppercase">{{ $po->status }}</td><td class="p-3"><form method="POST" action="{{ route('admin.payouts.update', $po->id) }}" class="inline flex gap-1">@csrf @method('PATCH')<button name="status" value="paid" class="text-emerald-700 font-bold">Mark Paid</button><button name="status" value="rejected" class="text-red-600 font-bold ml-2">Reject</button></form></td></tr>@empty<tr><td colspan="7" class="p-6 text-center text-slate-500">No payout requests yet.</td></tr>@endforelse</tbody></table>
    @elseif($section === 'reports')
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            @foreach($summary as $label => $val)
                <div class="p-4 rounded-xl bg-slate-50 border"><p class="uppercase text-[10px] text-slate-500 font-bold">{{ str_replace('_', ' ', $label) }}</p><p class="text-xl font-black text-slate-900 mt-1">{{ number_format((int) $val) }}</p></div>
            @endforeach
        </div>
        <h3 class="font-extrabold text-sm pt-2">Recorded payments by currency</h3>
        <div class="bg-white rounded-xl border overflow-x-auto">
            <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Currency</th><th class="p-3">Paid amount</th></tr></thead>
            <tbody class="divide-y">@forelse($revenueByCurrency as $row)<tr><td class="p-3 font-bold">{{ strtoupper($row->currency ?: 'USD') }}</td><td class="p-3">{{ number_format((float) $row->total, 2) }}</td></tr>@empty<tr><td colspan="2" class="p-5 text-center text-slate-500">No completed service payments recorded yet.</td></tr>@endforelse</tbody></table>
        </div>
    @elseif($section === 'fraud')
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Reason</th><th class="p-3">Target</th><th class="p-3">Details</th><th class="p-3">Status</th><th class="p-3">Resolve</th></tr></thead>
        <tbody class="divide-y">@forelse($reports as $r)<tr><td class="p-3 font-bold">{{ $r->reason }}</td><td class="p-3">{{ $r->reportedUser?->email ?? ('Record #'.$r->id) }}</td><td class="p-3">{{ $r->details }}</td><td class="p-3 uppercase">{{ $r->status }}</td><td class="p-3"><form method="POST" action="{{ route('admin.fraud.resolve', $r->id) }}" class="flex gap-2">@csrf @method('PATCH')<button name="status" value="resolved" class="text-emerald-700 font-bold">Resolve</button><button name="status" value="dismissed" class="text-slate-500 font-bold">Dismiss</button></form></td></tr>@empty<tr><td colspan="5" class="p-6 text-center text-slate-500">Zero pending fraud reports.</td></tr>@endforelse</tbody></table>
    @elseif($section === 'flagged_users')
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Name</th><th class="p-3">Email</th><th class="p-3">Status</th><th class="p-3">Reason</th><th class="p-3">Profile</th></tr></thead>
        <tbody class="divide-y">@forelse($users as $u)<tr><td class="p-3 font-bold">{{ $u->name }}</td><td class="p-3">{{ $u->email }}</td><td class="p-3 uppercase text-red-700 font-bold">{{ $u->status }}</td><td class="p-3">{{ $u->suspension_reason }}</td><td class="p-3"><a href="{{ route('admin.users.show', $u->id) }}" class="text-[#dc2626] font-bold">Manage →</a></td></tr>@empty<tr><td colspan="5" class="p-6 text-center text-slate-500">No suspended or banned users.</td></tr>@endforelse</tbody></table>
    @elseif($section === 'seo')
        <div class="flex flex-wrap gap-2 text-[11px] font-mono">
            <a href="{{ route('sitemap') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/sitemap.xml</a>
            <a href="{{ route('sitemap.services') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/sitemap-services.xml</a>
            <a href="{{ route('sitemap.blog') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/sitemap-blog.xml</a>
            <a href="{{ route('sitemap.images') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/sitemap-images.xml</a>
            <a href="{{ route('sitemap.index') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/sitemap-index.xml</a>
            <a href="{{ route('rss.blog') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/feed.xml</a>
            <a href="{{ route('robots') }}" target="_blank" class="px-2.5 py-1 bg-slate-100 rounded">/robots.txt</a>
        </div>
        <form method="POST" action="{{ route('admin.seo.redirects.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-2 pt-3 border-t">
            @csrf
            <input type="text" name="source_path" required placeholder="/old-slug" class="border rounded-lg px-3 py-2">
            <input type="text" name="target_url" required placeholder="/services" class="border rounded-lg px-3 py-2">
            <select name="status_code" class="border rounded-lg px-3 py-2"><option value="301">301 Permanent</option><option value="302">302 Temporary</option></select>
            <button class="bg-[#dc2626] text-white font-bold rounded-lg px-4 py-2">+ Add Redirect</button>
        </form>
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Source</th><th class="p-3">Target</th><th class="p-3">Code</th><th class="p-3">Hits</th><th class="p-3"></th></tr></thead>
        <tbody class="divide-y">@forelse($redirects as $rd)<tr><td class="p-3 font-mono">{{ $rd->source_path }}</td><td class="p-3 font-mono">{{ $rd->target_url }}</td><td class="p-3 font-bold">{{ $rd->status_code }}</td><td class="p-3">{{ $rd->hits }}</td><td class="p-3"><form method="POST" action="{{ route('admin.seo.redirects.destroy', $rd->id) }}">@csrf @method('DELETE')<button class="text-red-600">Delete</button></form></td></tr>@empty<tr><td colspan="5" class="p-5 text-center text-slate-500">No custom redirects yet. Remitova URL changes and migrations can be managed here.</td></tr>@endforelse</tbody></table>
    @elseif($section === 'roles' || $section === 'permissions')
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($roles as $role)
                <div class="p-4 border rounded-xl bg-slate-50"><p class="font-extrabold text-sm">{{ $role->name }} <span class="font-mono text-[10px] text-slate-500">({{ $role->slug }})</span></p><p class="text-slate-600 mt-1">{{ $role->description }}</p></div>
            @endforeach
        </div>
    @elseif($section === 'audit_logs')
        <table class="w-full text-left"><thead class="bg-slate-50 border-b"><tr><th class="p-3">Time</th><th class="p-3">Actor</th><th class="p-3">Action</th><th class="p-3">Description</th><th class="p-3">IP</th></tr></thead>
        <tbody class="divide-y">@forelse($logs as $lg)<tr><td class="p-3 whitespace-nowrap">{{ optional($lg->created_at)->format('Y-m-d H:i:s') }}</td><td class="p-3">{{ $lg->user->email ?? 'system' }}</td><td class="p-3 font-mono font-bold">{{ $lg->action }}</td><td class="p-3">{{ $lg->description }}</td><td class="p-3 font-mono">{{ $lg->ip_address }}</td></tr>@empty<tr><td colspan="5" class="p-6 text-center text-slate-500">No audit entries logged yet.</td></tr>@endforelse</tbody></table>
        {{ $logs->links() }}
    @elseif($section === 'backups')
        <div class="flex justify-between items-center"><p class="font-bold">Table Row Counts (MySQL / Live DB)</p><a href="{{ route('admin.backups.download') }}" class="bg-emerald-600 text-white font-bold px-4 py-2 rounded-xl">⬇ Download CMS JSON Backup</a></div>
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">@foreach($counts as $tbl => $cnt)<div class="p-3 bg-slate-50 border rounded-xl"><p class="font-mono text-[11px] text-slate-500">{{ $tbl }}</p><p class="text-lg font-black">{{ number_format($cnt) }}</p></div>@endforeach</div>
    @elseif($section === 'health')
        <div class="flex flex-wrap justify-between items-center gap-3 pb-4 border-b border-slate-200">
            <div>
                <p class="font-extrabold text-base text-slate-900">Runtime, Live Database Table Audit &amp; One-Click Sync</p>
                <p class="text-xs text-slate-500 mt-0.5">Verify all core features &amp; tables exist. Clicking Sync safely runs pending migrations and fills ONLY missing records (existing admin keys, prices &amp; menus are never overwritten).</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('admin.system-health.sync-all') }}">
                    @csrf
                    <button class="bg-[#dc2626] hover:bg-red-700 text-white font-extrabold px-4 py-2.5 rounded-xl text-xs">⚡ Migrate &amp; Sync All Missing Reference Data</button>
                </form>
                <form method="POST" action="{{ route('admin.system-health.clear-cache') }}">
                    @csrf
                    <button class="bg-[#0b1325] hover:bg-slate-800 text-white font-bold px-4 py-2.5 rounded-xl text-xs">Clear All Caches</button>
                </form>
            </div>
        </div>
        <div class="divide-y divide-slate-100">@foreach($checks as $k => $v)<div class="py-2.5 flex justify-between gap-4 text-xs sm:text-sm"><span class="font-bold text-slate-700">{{ $k }}</span><span class="font-mono text-emerald-700 text-right">{{ $v }}</span></div>@endforeach</div>

        @if(! empty($tableAudit))
            <div class="mt-6 pt-6 border-t border-slate-200 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-900">📊 Core Feature &amp; Reference Table Audit ({{ $okCount ?? 0 }} / {{ count($tableAudit) }} Healthy)</h3>
                    <div class="flex items-center gap-2 text-[11px] font-bold">
                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800">{{ $okCount ?? 0 }} OK</span>
                        @if(($needsSyncCount ?? 0) > 0)
                            <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">{{ $needsSyncCount }} Needs Sync</span>
                        @endif
                    </div>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] border-b border-slate-200">
                            <tr>
                                <th class="px-3 py-2.5">Feature / Module</th>
                                <th class="px-3 py-2.5">Table</th>
                                <th class="px-3 py-2.5">Rows</th>
                                <th class="px-3 py-2.5">Expected ≥</th>
                                <th class="px-3 py-2.5">Seeder</th>
                                <th class="px-3 py-2.5">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($tableAudit as $row)
                                <tr class="{{ $row['status'] === 'ok' ? 'bg-white' : 'bg-amber-50/40' }}">
                                    <td class="px-3 py-2 font-bold text-slate-900">
                                        {{ $row['label'] }}
                                        @if(! empty($row['missing_slugs']))
                                            <span class="block text-[10px] font-mono text-red-600">Missing: {{ implode(', ', $row['missing_slugs']) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 font-mono text-slate-600">{{ $row['table'] }}</td>
                                    <td class="px-3 py-2 font-black {{ $row['status'] === 'ok' ? 'text-emerald-700' : 'text-amber-700' }}">{{ number_format($row['count']) }}</td>
                                    <td class="px-3 py-2 text-slate-500">{{ number_format($row['min']) }}</td>
                                    <td class="px-3 py-2 font-mono text-[11px] text-slate-500">{{ $row['seeder'] }}</td>
                                    <td class="px-3 py-2">
                                        @if($row['status'] === 'ok')
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-extrabold text-[10px]">OK</span>
                                        @elseif($row['status'] === 'partial')
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-extrabold text-[10px]">PARTIAL</span>
                                        @elseif($row['status'] === 'empty')
                                            <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 font-extrabold text-[10px]">EMPTY</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-red-600 text-white font-extrabold text-[10px]">MISSING</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @elseif($section === 'faqs')
        <form method="POST" action="{{ route('admin.faqs.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-2 pb-4 border-b">
            @csrf
            <input type="text" name="category" required placeholder="Category (e.g. Hosting)" class="border rounded-lg px-3 py-2">
            <input type="text" name="question" required placeholder="Question..." class="border rounded-lg px-3 py-2">
            <input type="text" name="answer" required placeholder="Answer..." class="border rounded-lg px-3 py-2">
            <button class="bg-[#dc2626] text-white font-bold rounded-lg px-4 py-2">+ Add FAQ</button>
        </form>
        <div class="divide-y">@foreach($faqs as $fq)<div class="py-3 flex justify-between gap-4"><div><span class="text-[10px] font-bold uppercase text-emerald-700">{{ $fq->category }}</span><p class="font-bold text-slate-900">{{ $fq->question }}</p><p class="text-slate-600 mt-0.5">{{ $fq->answer }}</p></div><form method="POST" action="{{ route('admin.faqs.destroy', $fq->id) }}">@csrf @method('DELETE')<button class="text-red-500">Delete</button></form></div>@endforeach</div>
        {{ $faqs->links() }}
    @elseif($section === 'testimonials')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">@foreach($testimonials as $tm)<div class="p-4 border rounded-xl bg-slate-50"><p class="font-bold">{{ $tm->name }} <span class="text-slate-500 font-normal">• {{ $tm->role_or_city ?: 'Kenya' }} • {{ $tm->rating }}★</span></p><p class="text-slate-700 mt-1 italic">"{{ $tm->quote }}"</p></div>@endforeach</div>
        {{ $testimonials->links() }}
    @endif
</div>
@endsection
