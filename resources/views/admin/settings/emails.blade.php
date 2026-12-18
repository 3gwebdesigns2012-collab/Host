{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Email Branding & Smart OTP Settings — Admin')
@section('heading', '✉️ Master Email Template & Smart OTP Settings')

@section('content')
<div class="space-y-6">
    <form method="POST" action="{{ route('admin.settings.emails.save') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        {{-- 1. Registration Smart OTP Channel Controls --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="px-5 py-3.5 bg-[#0b1325] text-white flex flex-wrap items-center justify-between gap-2">
                <span class="font-extrabold text-xs uppercase tracking-wider">🔐 Registration OTP Channel &amp; SMS Balance Priority</span>
                <span class="text-[11px] text-emerald-300 font-semibold">Active SMS Gateway: {{ strtoupper($otpSettings['active_sms_provider']) }}</span>
            </div>
            <div class="p-5 space-y-4">
                <p class="text-xs text-slate-600">
                    When a user registers: if <strong>Phone SMS OTP</strong> is ON and the SMS provider has credit balance, the system sends <strong>Phone OTP first</strong> (and users can switch to Email OTP if they don't receive the SMS). If the SMS gateway has <strong>zero balance</strong>, the system automatically sends <strong>Email OTP only</strong>.
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="phone_otp_enabled" value="1" @checked($otpSettings['phone_otp_enabled']) class="mt-0.5 w-4 h-4 accent-red-600">
                        <span><strong class="block text-slate-900">Phone SMS OTP Active</strong>Prioritize mobile SMS first when balance is available.</span>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="email_otp_enabled" value="1" @checked($otpSettings['email_otp_enabled']) class="mt-0.5 w-4 h-4 accent-red-600">
                        <span><strong class="block text-slate-900">Email OTP Active</strong>Auto-fallback when SMS has no credit + user switch button.</span>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="otp_check_sms_balance" value="1" @checked($otpSettings['otp_check_sms_balance']) class="mt-0.5 w-4 h-4 accent-red-600">
                        <span><strong class="block text-slate-900">Check SMS Balance First</strong>Auto-skip SMS and use email only if credit is empty.</span>
                    </label>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="otp_also_email_when_sms_sent" value="1" @checked($otpSettings['otp_also_email_when_sms_sent']) class="mt-0.5 w-4 h-4 accent-red-600">
                        <span><strong class="block text-slate-900">Also Copy Email Immediately</strong>Optional: send backup email even when SMS succeeds.</span>
                    </label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Min SMS Units / Credit Required</label>
                        <input type="number" step="0.5" min="0" name="otp_min_sms_balance" value="{{ $otpSettings['otp_min_sms_balance'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">OTP Expiry (Minutes)</label>
                        <input type="number" min="5" max="120" name="otp_expiry_minutes" value="{{ $otpSettings['otp_expiry_minutes'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Balance Check Mode</label>
                        <select name="balance_override_mode" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                            <option value="live" @selected($otpSettings['balance_override_mode'] === 'live')>Live API Balance Check (Recommended)</option>
                            <option value="force_available" @selected($otpSettings['balance_override_mode'] === 'force_available')>Force Balance Available (Phone First QA)</option>
                            <option value="force_empty" @selected($otpSettings['balance_override_mode'] === 'force_empty')>Force Zero Balance (Email Fallback QA)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Master Email 3-Column Header Settings --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="px-5 py-3.5 bg-slate-900 text-white font-extrabold text-xs uppercase tracking-wider">
                🖼️ Email Header — 3-Column Layout &amp; Column Order (Used Across ALL Emails)
            </div>
            <div class="p-5 space-y-5 text-xs">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 rounded-xl bg-amber-50 border border-amber-200">
                    <div>
                        <label class="block font-extrabold text-amber-950 mb-1">Left Header Column (Position 1)</label>
                        <select name="header_order_1" class="w-full px-3 py-2 rounded-lg border border-amber-300 bg-white font-bold">
                            @foreach(['contacts' => 'Contacts (Phone/Email/Web)', 'logo' => 'Company Logo & Name', 'location' => 'Office Location & Hours'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(($brand['header_order'][0] ?? 'contacts') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-extrabold text-amber-950 mb-1">Center Header Column (Position 2)</label>
                        <select name="header_order_2" class="w-full px-3 py-2 rounded-lg border border-amber-300 bg-white font-bold">
                            @foreach(['contacts' => 'Contacts (Phone/Email/Web)', 'logo' => 'Company Logo & Name', 'location' => 'Office Location & Hours'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(($brand['header_order'][1] ?? 'logo') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-extrabold text-amber-950 mb-1">Right Header Column (Position 3)</label>
                        <select name="header_order_3" class="w-full px-3 py-2 rounded-lg border border-amber-300 bg-white font-bold">
                            @foreach(['contacts' => 'Contacts (Phone/Email/Web)', 'logo' => 'Company Logo & Name', 'location' => 'Office Location & Hours'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(($brand['header_order'][2] ?? 'location') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Company Name *</label>
                        <input type="text" name="company_name" required value="{{ $brand['company_name'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Header Tagline</label>
                        <input type="text" name="tagline" value="{{ $brand['tagline'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Upload Company Logo (File Upload Only)</label>
                        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp,.svg" class="w-full px-3 py-1.5 rounded-xl border border-slate-300 bg-slate-50">
                        @if($brand['logo_path'])
                            <div class="mt-1.5 flex items-center gap-2">
                                <img src="{{ $brand['logo_path'] }}" alt="Logo" class="h-8 bg-slate-900 px-2 py-1 rounded">
                                <span class="text-[10px] text-emerald-700 font-semibold">Saved logo active</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div><label class="block font-bold mb-1">Contacts Heading</label><input type="text" name="contacts_title" value="{{ $brand['contacts_title'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Phone Number</label><input type="text" name="phone" value="{{ $brand['phone'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">WhatsApp Number</label><input type="text" name="whatsapp" value="{{ $brand['whatsapp'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Email Address</label><input type="email" name="email" value="{{ $brand['email'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Website</label><input type="text" name="website" value="{{ $brand['website'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Office Location Heading</label><input type="text" name="location_title" value="{{ $brand['location_title'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Street / Building Address</label><input type="text" name="office_address" value="{{ $brand['office_address'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">City / P.O. Box / Country</label><input type="text" name="office_city" value="{{ $brand['office_city'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Office Hours</label><input type="text" name="office_hours" value="{{ $brand['office_hours'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Header Background Color</label><input type="color" name="primary_color" value="{{ $brand['primary_color'] }}" class="w-full h-10 p-1 rounded-xl border border-slate-300"></div>
                    <div><label class="block font-bold mb-1">Accent Color</label><input type="color" name="accent_color" value="{{ $brand['accent_color'] }}" class="w-full h-10 p-1 rounded-xl border border-slate-300"></div>
                    <label class="flex items-center gap-2 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="show_kenya_bar" value="1" @checked($brand['show_kenya_bar']) class="w-4 h-4 accent-red-600">
                        <span class="font-bold">Show Kenyan Flag Bar</span>
                    </label>
                </div>
            </div>
        </div>

        {{-- 3. Master Email Footer & Section Order --}}
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="px-5 py-3.5 bg-slate-900 text-white font-extrabold text-xs uppercase tracking-wider">
                🔻 Email Footer — Content, Links, Unsubscribe &amp; Section Order
            </div>
            <div class="p-5 space-y-4 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 rounded-xl bg-sky-50 border border-sky-200">
                    @foreach([1, 2, 3, 4] as $pos)
                        <div>
                            <label class="block font-extrabold text-sky-950 mb-1">Footer Row {{ $pos }}</label>
                            <select name="footer_order_{{ $pos }}" class="w-full px-3 py-2 rounded-lg border border-sky-300 bg-white font-bold">
                                @foreach(['about' => 'About / Sentences', 'links' => 'Website Links Bar', 'unsubscribe' => 'Unsubscribe Link', 'copyright' => 'Copyright Notice'] as $k => $lbl)
                                    <option value="{{ $k }}" @selected(($brand['footer_order'][$pos - 1] ?? '') === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Footer Sentences / About Company / Disclaimer</label>
                        <textarea name="footer_sentences" rows="4" class="w-full px-3 py-2 rounded-xl border border-slate-300">{{ $brand['footer_sentences'] }}</textarea>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Website Footer Links (one per line: <code>Label | URL</code>)</label>
                        <textarea name="footer_links_lines" rows="4" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono text-[11px]">{{ $footerLinksText }}</textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
                    <label class="flex items-center gap-2 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="show_unsubscribe" value="1" @checked($brand['show_unsubscribe']) class="w-4 h-4 accent-red-600">
                        <span class="font-bold">Include Working Unsubscribe Link</span>
                    </label>
                    <div>
                        <label class="block font-bold mb-1">Unsubscribe Prompt Text</label>
                        <input type="text" name="unsubscribe_text" value="{{ $brand['unsubscribe_text'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Copyright Line</label>
                        <input type="text" name="copyright_text" value="{{ $brand['copyright_text'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.settings.emails.preview') }}" target="_blank" class="min-h-[44px] inline-flex items-center px-5 rounded-xl border border-slate-300 bg-white font-bold text-xs text-slate-800 hover:bg-slate-50">
                Open Live Preview in New Tab ↗
            </a>
            <button type="submit" class="min-h-[46px] px-8 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow">
                Save Master Email Template &amp; OTP Settings
            </button>
        </div>
    </form>

    {{-- Live Inline Email Preview --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3 bg-slate-100 border-b border-slate-200 flex items-center justify-between text-xs font-bold text-slate-700">
            <span>👁️ Live Saved Email Template Preview</span>
            <a href="{{ route('admin.settings.documents') }}" class="text-[#dc2626] hover:underline">Configure Matching PDF Branding &amp; Digital Signature →</a>
        </div>
        <iframe src="{{ route('admin.settings.emails.preview') }}" title="Email Preview" class="w-full h-[640px] border-0 bg-slate-100"></iframe>
    </div>
</div>
@endsection
