@php($navUser = auth()->user())
<aside class="lg:col-span-3 space-y-1 rounded-2xl border border-slate-800 bg-[#0b1325] p-4 text-xs font-semibold text-slate-200 shadow-sm">
    @if($navUser)
        <a href="{{ route('account.profile') }}" class="mb-2 flex items-center gap-2.5 border-b border-slate-800 pb-3 hover:opacity-90">
            @if($navUser->avatarUrl())
                <img src="{{ $navUser->avatarUrl() }}" alt="{{ $navUser->name }}" class="h-10 w-10 shrink-0 rounded-full border-2 border-emerald-400 object-cover">
            @else
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border-2 border-emerald-400 bg-[#dc2626] text-xs font-black text-white">{{ $navUser->initials() }}</span>
            @endif
            <span class="min-w-0"><span class="block truncate font-extrabold text-white">{{ $navUser->name }}</span><span class="block truncate text-[10px] text-emerald-400">Manage account</span></span>
        </a>
    @endif
    <p class="px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Remitova workspace</p>
    @foreach([
        ['/portal', 'Overview'],
        ['/portal/services', 'Digital services'],
        ['/portal/projects', 'Project briefs'],
        ['/portal/hosting', 'Hosting'],
        ['/portal/domains', 'Domains'],
        ['/portal/orders', 'Service orders'],
        ['/portal/billing', 'Billing & invoices'],
        ['/portal/support', 'Support'],
    ] as [$url, $label])
        <a href="{{ $url }}" class="block rounded-xl px-3 py-2 text-slate-300 transition hover:bg-slate-800 hover:text-white">{{ $label }}</a>
    @endforeach
    <p class="mt-3 border-t border-slate-800 px-3 pb-1 pt-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">Account</p>
    @foreach([
        ['account.notifications', 'Notifications'],
        ['account.profile', 'Profile'],
        ['account.security', 'Security & password'],
        ['account.export-data', 'Export my data'],
        ['account.delete', 'Delete account'],
    ] as [$routeName, $label])
        @if(\Illuminate\Support\Facades\Route::has($routeName))
            <a href="{{ route($routeName) }}" class="block rounded-xl px-3 py-2 transition {{ request()->routeIs($routeName) ? 'bg-[#dc2626] text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">{{ $label }}</a>
        @endif
    @endforeach
    <form method="POST" action="{{ route('logout') }}" class="mt-2 border-t border-slate-800 pt-3">
        @csrf
        <button type="submit" class="w-full rounded-xl bg-red-600/20 px-3 py-2 text-left font-bold text-red-300 transition hover:bg-red-600 hover:text-white">Log out</button>
    </form>
</aside>
