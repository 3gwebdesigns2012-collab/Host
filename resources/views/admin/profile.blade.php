{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'My Admin Profile & Photo')
@section('heading', 'Admin Detailed Profile & Security')

@section('content')
<div class="max-w-5xl space-y-6 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div class="flex items-center gap-4">
            @if($user->avatarUrl())
                <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="w-16 h-16 rounded-full object-cover border-2 border-emerald-400">
            @else
                <span class="w-16 h-16 rounded-full bg-red-600 text-white font-black text-xl flex items-center justify-center border-2 border-emerald-400">{{ $user->initials() }}</span>
            @endif
            <div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">● Online · {{ strtoupper($user->role) }}</span>
                <h2 class="text-xl font-black mt-1">{{ $user->name }}</h2>
                <p class="text-slate-300 text-xs">
                    {{ $user->email }}
                    @if($user->last_login_at) · Last login: {{ $user->last_login_at->format('d M Y, H:i') }} ({{ $user->last_login_ip ?: 'N/A' }})@endif
                </p>
            </div>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold text-xs shadow">🚪 Logout Admin Session</button>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.profile.update') }}" enctype="multipart/form-data"
          class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6"
          x-data="{ preview: '{{ $user->avatarUrl() ?: '' }}' }">
        @csrf
        @method('PUT')

        <!-- Profile Image Upload -->
        <div class="flex flex-wrap items-center gap-5 pb-5 border-b border-slate-100">
            <div class="shrink-0">
                <template x-if="preview">
                    <img :src="preview" alt="Admin avatar preview" class="w-24 h-24 rounded-full object-cover border-4 border-slate-100 shadow">
                </template>
                <template x-if="!preview">
                    <div class="w-24 h-24 rounded-full bg-red-600 text-white font-black text-2xl flex items-center justify-center border-4 border-slate-100 shadow">{{ $user->initials() }}</div>
                </template>
            </div>
            <div class="space-y-2">
                <h3 class="text-sm font-black text-slate-900">Admin Profile Image</h3>
                <p class="text-slate-500">Shown in the Admin sidebar, top bar, audit entries &amp; support replies. JPG, PNG, WEBP or GIF (max 5 MB).</p>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-bold cursor-pointer">
                        <span>📷 Upload Profile Photo</span>
                        <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp,.gif" class="hidden"
                               @change="if($event.target.files && $event.target.files[0]) preview = URL.createObjectURL($event.target.files[0])">
                    </label>
                    @if($user->avatarUrl())
                        <label class="inline-flex items-center gap-1.5 text-red-600 font-bold cursor-pointer">
                            <input type="checkbox" name="remove_avatar" value="1" @change="if($event.target.checked) preview = ''"> Remove current photo
                        </label>
                    @endif
                </div>
            </div>
        </div>

        <!-- Personal & Contact Details -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Full Name *</label>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Admin Email *</label>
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
                <label class="block font-bold text-slate-700 mb-1">ID Document Type</label>
                <select name="id_type" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                    <option value="national_id" @selected(old('id_type', $user->id_type) === 'national_id')>National ID</option>
                    <option value="passport" @selected(old('id_type', $user->id_type) === 'passport')>Passport</option>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">ID / Passport Number</label>
                <input type="text" name="id_number" value="{{ old('id_number', $user->id_number) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">County</label>
                <select name="county" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                    @foreach($counties as $c)
                        <option value="{{ $c }}" @selected(old('county', $user->county) === $c)>{{ $c }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Town / Office Location</label>
                <input type="text" name="town" value="{{ old('town', $user->town) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Office Address</label>
                <input type="text" name="address" value="{{ old('address', $user->address) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Preferred Currency</label>
                <select name="preferred_currency" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                    @foreach(['KES', 'USD', 'EUR', 'GBP', 'AED'] as $cur)
                        <option value="{{ $cur }}" @selected(old('preferred_currency', $user->preferred_currency ?? 'KES') === $cur)>{{ $cur }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Default Document Language</label>
                <select name="preferred_locale" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                    <option value="en" @selected(old('preferred_locale', $user->preferred_locale ?? 'en') === 'en')>English</option>
                    <option value="sw" @selected(old('preferred_locale', $user->preferred_locale ?? 'en') === 'sw')>Kiswahili</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Administrator Bio / Title</label>
                <textarea name="bio" rows="3" placeholder="Role notes, operational signature, title..." class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm tinymce-editor">{{ old('bio', $user->bio) }}</textarea>
            </div>
        </div>

        <!-- Optional Password Change -->
        <div class="pt-5 border-t border-slate-200 space-y-3">
            <h3 class="text-sm font-black text-slate-900">🔐 Change Password (Optional)</h3>
            <p class="text-slate-500">Leave blank to keep your current password.</p>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Current Password</label>
                    <input type="password" name="current_password" autocomplete="current-password" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">New Password (min 8 chars)</label>
                    <input type="password" name="new_password" autocomplete="new-password" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Confirm New Password</label>
                    <input type="password" name="new_password_confirmation" autocomplete="new-password" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                </div>
            </div>
        </div>

        <div class="pt-4 border-t border-slate-100 flex flex-wrap justify-between items-center gap-3">
            <div class="text-slate-500">
                2FA: <strong class="{{ $user->two_factor_enabled ? 'text-emerald-700' : 'text-amber-700' }}">{{ $user->two_factor_enabled ? 'Enabled' : 'Not Enabled' }}</strong>
                · Last Seen: {{ $user->last_seen_at?->diffForHumans() ?? 'Just now' }}
            </div>
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold text-xs shadow">Save Admin Profile →</button>
        </div>
    </form>
</div>
@endsection
