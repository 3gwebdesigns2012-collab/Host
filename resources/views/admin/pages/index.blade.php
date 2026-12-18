{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'CMS Pages & SEO Meta — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', 'CMS Pages & Per-Page SEO Meta')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <form method="GET" class="flex gap-2 text-xs">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search page title, slug, route..." class="border border-slate-300 rounded-xl px-3.5 py-2 w-64 bg-white">
        <button class="bg-slate-900 text-white font-bold px-4 py-2 rounded-xl">Search</button>
    </form>
    <a href="{{ route('admin.pages.create') }}" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white text-xs font-bold px-4 py-2.5 rounded-xl shadow">+ Add New CMS Page</a>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase text-[11px]">
                <tr>
                    <th class="px-4 py-3">Page Title</th>
                    <th class="px-4 py-3">Route Path</th>
                    <th class="px-4 py-3">SEO Meta Title</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($pages as $p)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $p->title }}</td>
                        <td class="px-4 py-3 font-mono text-slate-600"><a href="{{ url($p->route_path ?: '/page/'.$p->slug) }}" target="_blank" class="hover:text-[#dc2626] underline">{{ $p->route_path ?: '/page/'.$p->slug }}</a></td>
                        <td class="px-4 py-3 text-slate-600 max-w-xs truncate">{{ $p->meta_title ?: '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $p->is_system ? 'bg-slate-100 text-slate-700' : 'bg-sky-100 text-sky-700' }}">{{ $p->is_system ? 'System Page' : 'Custom Page' }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $p->is_published ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $p->is_published ? 'Published' : 'Draft' }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                            <a href="{{ route('admin.pages.edit', $p->id) }}" class="text-[#dc2626] font-bold hover:underline">Edit Content &amp; SEO</a>
                            @if(!$p->is_system)
                                <form method="POST" action="{{ route('admin.pages.destroy', $p->id) }}" class="inline" onsubmit="return confirm('Delete this page?')">
                                    @csrf @method('DELETE')
                                    <button class="text-slate-400 hover:text-red-600 font-semibold">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-4 border-t border-slate-100">{{ $pages->links() }}</div>
</div>
@endsection
