{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('title', 'Edit Profile & Photo — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', 'My Profile & Profile Photo')

@section('content')
<div class="max-w-4xl space-y-6">
    <form method="POST" action="{{ route('account.profile.update') }}" enctype="multipart/form-data"
          class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6"
          x-data="{ preview: '{{ $user->avatarUrl() ?: '' }}' }">
        @csrf
        @method('PUT')

        <!-- Profile Image Upload Card -->
        <div class="flex flex-wrap items-center gap-5 pb-5 border-b border-slate-100">
            <div class="relative shrink-0">
                <template x-if="preview">
                    <img :src="preview" alt="Profile avatar preview" class="w-24 h-24 rounded-full object-cover border-4 border-slate-100 shadow">
                </template>
                <template x-if="!preview">
                    <div class="w-24 h-24 rounded-full bg-[#0b1325] text-white font-black text-2xl flex items-center justify-center border-4 border-slate-100 shadow">{{ $user->initials() }}</div>
                </template>
                <span class="absolute bottom-1 right-1 w-4 h-4 rounded-full bg-emerald-500 border-2 border-white"></span>
            </div>
            <div class="space-y-2 text-xs">
                <h2 class="text-base font-black text-slate-900">{{ $user->name }}</h2>
                <p class="text-slate-500">Upload a JPG, PNG, WEBP or GIF profile photo (max 5 MB). Saved directly on our server.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-bold cursor-pointer">
                        <span>📷 Choose Profile Image</span>
                        <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp,.gif" class="hidden"
                               @change="if ($event.target.files && $event.target.files[0]) { preview = URL.createObjectURL($event.target.files[0]); }">
                    </label>
                    @if($user->avatarUrl())
                        <label class="inline-flex items-center gap-1.5 text-red-600 font-bold cursor-pointer">
                            <input type="checkbox" name="remove_avatar" value="1" @change="if($event.target.checked) preview = ''"> Remove current photo
                        </label>
                    @endif
                </div>
            </div>
        </div>

        <!-- Detailed Profile Fields -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Full Name *</label>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Email Address *</label>
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Phone Number</label>
                <input type="text" name="phone" value="{{ old('phone', $user->phone) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">WhatsApp Number</label>
                <input type="text" name="whatsapp_number" value="{{ old('whatsapp_number', $user->whatsapp_number) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Region / County</label>
                <input type="text" name="county" value="{{ old('county', $user->county) }}" placeholder="Optional" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Town / Estate</label>
                <input type="text" name="town" value="{{ old('town', $user->town) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Street / Physical Address</label>
                <input type="text" name="address" value="{{ old('address', $user->address) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                @if(str_ends_with(strtolower(request()->getHost()), '.co.ke'))
                    <label class="block font-bold text-slate-700 mb-1">Storefront Currency</label>
                    <div class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-semibold">KES · Fixed on the .co.ke storefront</div>
                    <p class="mt-1 text-[10px] text-slate-500">Other regional storefronts use your saved preference or detected location.</p>
                @else
                    <label class="block font-bold text-slate-700 mb-1">Preferred Display Currency</label>
                    <select name="preferred_currency" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                        @foreach($currencies as $cur)
                            <option value="{{ $cur }}" @selected(old('preferred_currency', $user->preferred_currency ?? 'USD') === $cur)>{{ $cur }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10px] text-slate-500">Used when your storefront does not enforce a local currency.</p>
                @endif
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Preferred Language</label>
                <select name="preferred_locale" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                    <option value="en" @selected(old('preferred_locale', $user->preferred_locale ?? 'en') === 'en')>English (Default)</option>
                    <option value="sw" @selected(old('preferred_locale', $user->preferred_locale ?? 'en') === 'sw')>Kiswahili</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Short Bio / Notes</label>
                <textarea name="bio" rows="3" placeholder="Tell clients about your role, experience and interests..." class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm tinymce-editor">{{ old('bio', $user->bio) }}</textarea>
            </div>
        </div>

        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <span class="text-[11px] text-slate-500">
                Joined {{ $user->created_at?->format('d M Y') }}
                @if($user->last_login_at) · Last login {{ $user->last_login_at->format('d M Y, H:i') }}@endif
            </span>
            <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold px-6 py-2.5 rounded-xl text-xs shadow">Save Profile Changes →</button>
        </div>
    </form>
</div>
@endsection
