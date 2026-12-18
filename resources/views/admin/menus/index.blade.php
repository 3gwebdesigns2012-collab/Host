{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Header & Left Drawer Menu Manager')
@section('heading', 'Navigation Menu Editor & Sort Order')

@section('content')
<div class="space-y-6 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-black">🧭 Edit, Reorder &amp; Save Website Menus</h2>
            <p class="text-slate-300 mt-0.5">Keep <strong>PC Header Tabs</strong> concise (5–8 tabs fit best on one line). Full links live in the <strong>Left Sidebar / Drawer</strong> (always open on PC, collapsible via ☰).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('admin.menus.sync') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">＋ Sync Missing Defaults</button>
            </form>
            <form method="POST" action="{{ route('admin.menus.reset') }}" onsubmit="return confirm('Reset header & left drawer menus back to defaults?')">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold border border-white/20">↺ Reset Defaults</button>
            </form>
        </div>
    </div>

    <!-- Add New Menu Item -->
    <form method="POST" action="{{ route('admin.menus.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
        @csrf
        <h3 class="text-sm font-black text-slate-900">➕ Add New Menu Link</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <select name="location" class="border border-slate-300 rounded-xl px-3 py-2 font-semibold">
                    <option value="header">Top Header Bar (PC)</option>
                    <option value="drawer">Left Sidebar / Drawer</option>
                    <option value="footer">Footer (directory)</option>
                </select>
            <input type="text" name="group_label" placeholder="Group (for drawer)" class="border border-slate-300 rounded-xl px-3 py-2">
            <input type="text" name="icon" placeholder="Icon e.g. 🧩" class="border border-slate-300 rounded-xl px-3 py-2">
            <input type="text" name="label" required placeholder="Label *" class="border border-slate-300 rounded-xl px-3 py-2">
            <input type="text" name="url" required placeholder="URL e.g. /services *" class="border border-slate-300 rounded-xl px-3 py-2">
            <div class="flex gap-2">
                <input type="text" name="badge" placeholder="Badge" class="border border-slate-300 rounded-xl px-2.5 py-2 w-20">
                <select name="visibility" class="border border-slate-300 rounded-xl px-2 py-2 flex-1">
                    <option value="all">Everyone</option>
                    <option value="guest">Guests</option>
                    <option value="auth">Logged In</option>
                    <option value="organization">Organizations</option>
                    <option value="admin">Admins</option>
                </select>
            </div>
        </div>
        <div class="flex items-center justify-between pt-1">
            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-600"><input type="checkbox" name="open_in_new_tab" value="1"> Open link in new tab</label>
            <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold">Add Link</button>
        </div>
    </form>

    @php
        $allMenuItems = $headerItems->concat($drawerItems)->concat($footerItems ?? collect())->values();
    @endphp

    <!-- Bulk Reorder & Save Form -->
    <form method="POST" action="{{ route('admin.menus.save-order') }}" class="space-y-6" id="kadMenuOrderForm">
        @csrf

        @foreach(['header' => ['Top Header Bar Tabs (PC — keep concise)', $headerItems], 'drawer' => ['Left Sidebar / Drawer Menu (Open on PC, slide-in on mobile)', $drawerItems], 'footer' => ['Footer Directory (low-traffic full service & company links)', $footerItems ?? collect()]] as $locKey => [$sectionTitle, $list])
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                    <h3 class="font-black text-sm text-slate-900">{{ $sectionTitle }} <span class="text-slate-400 font-semibold">({{ $list->count() }})</span></h3>
                    <button type="submit" class="px-4 py-1.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold">💾 Save Order &amp; Changes</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left" data-menu-table="{{ $locKey }}">
                        <thead class="bg-slate-50 border-b text-[10px] uppercase text-slate-500">
                            <tr>
                                <th class="px-3 py-2.5 w-20">Move</th>
                                <th class="px-3 py-2.5 w-16">Order</th>
                                <th class="px-3 py-2.5 w-14">Icon</th>
                                <th class="px-3 py-2.5">Label</th>
                                <th class="px-3 py-2.5">URL</th>
                                <th class="px-3 py-2.5">Group</th>
                                <th class="px-3 py-2.5">Location</th>
                                <th class="px-3 py-2.5">Visibility</th>
                                <th class="px-3 py-2.5 w-20">Badge</th>
                                <th class="px-3 py-2.5 text-center">Active</th>
                                <th class="px-3 py-2.5 text-right">Remove</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($list as $item)
                                <tr class="hover:bg-slate-50" data-menu-row>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <input type="hidden" name="items[{{ $item->id }}][id]" value="{{ $item->id }}">
                                        <button type="button" onclick="kadMoveRow(this, -1)" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 font-bold" title="Move Up">↑</button>
                                        <button type="button" onclick="kadMoveRow(this, 1)" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 font-bold" title="Move Down">↓</button>
                                    </td>
                                    <td class="px-3 py-2"><input type="number" name="items[{{ $item->id }}][sort_order]" value="{{ $item->sort_order }}" class="w-14 border rounded-lg px-2 py-1 font-mono" data-order-input></td>
                                    <td class="px-3 py-2"><input type="text" name="items[{{ $item->id }}][icon]" value="{{ $item->icon }}" class="w-12 border rounded-lg px-1.5 py-1 text-center"></td>
                                    <td class="px-3 py-2"><input type="text" name="items[{{ $item->id }}][label]" value="{{ $item->label }}" required class="w-36 border rounded-lg px-2 py-1 font-bold"></td>
                                    <td class="px-3 py-2"><input type="text" name="items[{{ $item->id }}][url]" value="{{ $item->url }}" required class="w-40 border rounded-lg px-2 py-1 font-mono text-[11px]"></td>
                                    <td class="px-3 py-2"><input type="text" name="items[{{ $item->id }}][group_label]" value="{{ $item->group_label }}" class="w-32 border rounded-lg px-2 py-1"></td>
                                    <td class="px-3 py-2">
                                        <select name="items[{{ $item->id }}][location]" class="border rounded-lg px-2 py-1">
                                            <option value="header" @selected($item->location === 'header')>Header</option>
                                            <option value="drawer" @selected($item->location === 'drawer')>Drawer</option>
                                            <option value="footer" @selected($item->location === 'footer')>Footer</option>
                                        </select>
                                    </td>
                                    <td class="px-3 py-2">
                                        <select name="items[{{ $item->id }}][visibility]" class="border rounded-lg px-2 py-1">
                                            @foreach(['all' => 'All', 'guest' => 'Guest', 'auth' => 'Auth', 'organization' => 'Organization', 'admin' => 'Admin'] as $vk => $vl)
                                                <option value="{{ $vk }}" @selected(($item->visibility === 'dealer' ? 'organization' : $item->visibility) === $vk)>{{ $vl }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-3 py-2"><input type="text" name="items[{{ $item->id }}][badge]" value="{{ $item->badge }}" class="w-16 border rounded-lg px-1.5 py-1 uppercase text-[10px]"></td>
                                    <td class="px-3 py-2 text-center">
                                        <input type="checkbox" name="items[{{ $item->id }}][is_active]" value="1" @checked($item->is_active)>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <button type="button" onclick="kadDeleteMenu('{{ route('admin.menus.destroy', $item) }}')" class="text-red-600 hover:underline font-bold">Delete</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="flex justify-end">
            <button type="submit" class="px-7 py-3 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold text-sm shadow">💾 Save All Menu Changes →</button>
        </div>
    </form>

    <form id="kadDeleteMenuForm" method="POST" class="hidden">@csrf @method('DELETE')</form>
</div>

@push('scripts')
<script>
function kadMoveRow(btn, dir) {
    var tr = btn.closest('tr');
    var tbody = tr.parentNode;
    var rows = Array.from(tbody.querySelectorAll('tr[data-menu-row]'));
    var idx = rows.indexOf(tr);
    var target = idx + dir;
    if (target < 0 || target >= rows.length) return;
    if (dir < 0) tbody.insertBefore(tr, rows[target]);
    else tbody.insertBefore(rows[target], tr);
    Array.from(tbody.querySelectorAll('input[data-order-input]')).forEach(function (inp, i) {
        inp.value = i + 1;
    });
}
function kadDeleteMenu(url) {
    if (!confirm('Delete this menu item?')) return;
    var f = document.getElementById('kadDeleteMenuForm');
    f.action = url;
    f.submit();
}
</script>
@endpush
@endsection
