{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'KYC & Document Requirements — Admin')
@section('heading', '📄 KYC & Document Requirements Matrix')

@section('content')
@php
    $pb = \App\Support\BrandingConfig::pdf();
    $pbLinks = \App\Support\BrandingConfig::linksToLines($pb['footer_links']);
    $wmEnabled = (bool) \App\Models\Setting::getValue('images.watermark_enabled', true);
    $wmLogo = (string) \App\Models\Setting::getValue('images.watermark_logo_path', '');
    $protectImages = (bool) \App\Models\Setting::getValue('security.protect_images', true);
@endphp
<div class="space-y-6">
    {{-- Master PDF Header/Footer Branding, Digital Signature Upload, QR/Barcode & Image Watermark --}}
    <form method="POST" action="{{ route('admin.settings.documents.branding') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm text-xs">
        @csrf
        <div class="px-5 py-3.5 bg-[#0b1325] text-white flex flex-wrap items-center justify-between gap-2">
            <span class="font-extrabold uppercase tracking-wider">🖋️ Master PDF Branding, Digital Signature, QR/Barcode &amp; Image Watermark</span>
            <div class="flex gap-3 text-[11px]">
                <a href="{{ route('admin.documents.registry') }}" class="text-emerald-300 font-bold hover:underline">Document Registry →</a>
                <a href="{{ route('documents.verify.index') }}" target="_blank" class="text-sky-300 font-bold hover:underline">Public Verify Portal ↗</a>
            </div>
        </div>
        <div class="p-5 space-y-5">
            <p class="text-slate-600">Applied automatically to Remitova service proposals, project statements, invoices, payment receipts, support records and professional service documents. Includes scannable QR codes and document verification backed by <code>/verify-document/{code}</code>.</p>

            {{-- Header Column Order --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 p-4 rounded-xl bg-amber-50 border border-amber-200">
                @foreach([1 => 'Left Header Column', 2 => 'Center Header Column', 3 => 'Right Header Column'] as $pos => $lbl)
                    <div>
                        <label class="block font-extrabold text-amber-950 mb-1">{{ $lbl }}</label>
                        <select name="header_order_{{ $pos }}" class="w-full px-3 py-2 rounded-lg border border-amber-300 bg-white font-bold">
                            @foreach(['contacts' => 'Contacts (Tel/Email/Web)', 'logo' => 'Company Logo & Name', 'location' => 'Office Location'] as $k => $opt)
                                <option value="{{ $k }}" @selected(($pb['header_order'][$pos - 1] ?? '') === $k)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div><label class="block font-bold mb-1">Company Name *</label><input type="text" name="company_name" required value="{{ $pb['company_name'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Company Reg No.</label><input type="text" name="reg_no" value="{{ $pb['reg_no'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">KRA PIN</label><input type="text" name="kra_pin" value="{{ $pb['kra_pin'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Tagline</label><input type="text" name="tagline" value="{{ $pb['tagline'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Phone</label><input type="text" name="phone" value="{{ $pb['phone'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">WhatsApp</label><input type="text" name="whatsapp" value="{{ $pb['whatsapp'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Email</label><input type="email" name="email" value="{{ $pb['email'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Website</label><input type="text" name="website" value="{{ $pb['website'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Office Address</label><input type="text" name="office_address" value="{{ $pb['office_address'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">City / P.O. Box</label><input type="text" name="office_city" value="{{ $pb['office_city'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Authorized Signatory Name</label><input type="text" name="signatory_name" value="{{ $pb['signatory_name'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div><label class="block font-bold mb-1">Signatory Title / Role</label><input type="text" name="signatory_title" value="{{ $pb['signatory_title'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            </div>

            {{-- File Uploads Only: Logo, Digital Signature, Stamp, Bottom-Left Watermark Logo --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                <div>
                    <label class="block font-extrabold text-slate-800 mb-1">PDF Header Logo (PNG/JPG)</label>
                    <input type="file" name="pdf_logo_file" accept=".png,.jpg,.jpeg,.webp" class="w-full text-[11px] bg-white p-1.5 rounded-lg border border-slate-300">
                    @if($pb['logo_path'])<img src="{{ $pb['logo_path'] }}" alt="PDF Logo" class="mt-2 h-9 bg-slate-900 px-2 py-1 rounded">@endif
                </div>
                <div>
                    <label class="block font-extrabold text-slate-800 mb-1">✍️ Digital Signature Image</label>
                    <input type="file" name="signature_file" accept=".png,.jpg,.jpeg,.webp" class="w-full text-[11px] bg-white p-1.5 rounded-lg border border-slate-300">
                    @if($pb['signature_image_path'])<img src="{{ $pb['signature_image_path'] }}" alt="Signature" class="mt-2 h-10 bg-white px-2 py-1 rounded border border-slate-300">@else<span class="block mt-1 text-[10px] text-slate-500">Transparent PNG recommended</span>@endif
                </div>
                <div>
                    <label class="block font-extrabold text-slate-800 mb-1">🏛️ Company Stamp / Seal</label>
                    <input type="file" name="stamp_file" accept=".png,.jpg,.jpeg,.webp" class="w-full text-[11px] bg-white p-1.5 rounded-lg border border-slate-300">
                    @if($pb['stamp_image_path'])<img src="{{ $pb['stamp_image_path'] }}" alt="Stamp" class="mt-2 h-10 bg-white px-2 py-1 rounded border border-slate-300">@endif
                </div>
                <div>
                    <label class="block font-extrabold text-slate-800 mb-1">🖼️ Bottom-Left Watermark Logo</label>
                    <input type="file" name="watermark_logo_file" accept=".png,.jpg,.jpeg,.webp" class="w-full text-[11px] bg-white p-1.5 rounded-lg border border-slate-300">
                    @if($wmLogo)<img src="{{ $wmLogo }}" alt="Watermark" class="mt-2 h-8 bg-slate-900 px-2 py-1 rounded">@else<span class="block mt-1 text-[10px] text-slate-500">Uses Kenyan badge fallback if unset</span>@endif
                </div>
            </div>

            {{-- Footer Order & Content --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 rounded-xl bg-sky-50 border border-sky-200">
                @foreach([1, 2, 3, 4] as $pos)
                    <div>
                        <label class="block font-extrabold text-sky-950 mb-1">PDF Footer Row {{ $pos }}</label>
                        <select name="footer_order_{{ $pos }}" class="w-full px-3 py-2 rounded-lg border border-sky-300 bg-white font-bold">
                            @foreach(['about' => 'About / Sentences', 'links' => 'Website Links Bar', 'verification' => 'Verification Registry Notice', 'copyright' => 'Copyright Line'] as $k => $opt)
                                <option value="{{ $k }}" @selected(($pb['footer_order'][$pos - 1] ?? '') === $k)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <div><label class="block font-bold mb-1">PDF Footer Sentences</label><textarea name="footer_sentences" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300">{{ $pb['footer_sentences'] }}</textarea></div>
                <div><label class="block font-bold mb-1">PDF Footer Website Links (<code>Label | URL</code>)</label><textarea name="footer_links_lines" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono text-[11px]">{{ $pbLinks }}</textarea></div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                <div><label class="block font-bold mb-1">Copyright Line</label><input type="text" name="copyright_text" value="{{ $pb['copyright_text'] }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
                <div class="flex gap-2">
                    <div class="flex-1"><label class="block font-bold mb-1">Header Color</label><input type="color" name="primary_color" value="{{ $pb['primary_color'] }}" class="w-full h-9 p-1 rounded-xl border border-slate-300"></div>
                    <div class="flex-1"><label class="block font-bold mb-1">Accent</label><input type="color" name="accent_color" value="{{ $pb['accent_color'] }}" class="w-full h-9 p-1 rounded-xl border border-slate-300"></div>
                </div>
                <div class="grid grid-cols-2 gap-2 pt-3">
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" name="show_qr_code" value="1" @checked($pb['show_qr_code'])> QR on PDFs</label>
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" name="show_barcode" value="1" @checked($pb['show_barcode'])> Barcode on PDFs</label>
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" name="watermark_enabled" value="1" @checked($wmEnabled)> Bottom-Left Logo</label>
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" name="protect_images" value="1" @checked($protectImages)> Block Img Download</label>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="min-h-[44px] px-7 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold text-sm">Save PDF Branding, Signature &amp; Watermark</button>
            </div>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.settings.documents.save') }}" class="space-y-5">
        @csrf
        @foreach($rulesByScope as $scope => $rules)
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-3 bg-slate-900 text-white font-extrabold text-xs uppercase tracking-wider">{{ str_replace('_', ' ', (string) $scope) }} Requirements</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-2.5">Document</th>
                                <th class="px-3 py-2.5 text-center">Required</th>
                                <th class="px-3 py-2.5 text-center">Active</th>
                                <th class="px-3 py-2.5">Max MB</th>
                                <th class="px-3 py-2.5">Allowed Formats</th>
                                <th class="px-3 py-2.5">Retention (Yrs)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($rules as $r)
                                <tr>
                                    <td class="px-4 py-2.5 font-bold text-slate-900">{{ $r->label }} <span class="block font-mono text-[10px] text-slate-400">{{ $r->document_key }}</span></td>
                                    <td class="px-3 py-2.5 text-center"><input type="checkbox" name="rules[{{ $r->id }}][is_required]" value="1" @checked($r->is_required)></td>
                                    <td class="px-3 py-2.5 text-center"><input type="checkbox" name="rules[{{ $r->id }}][is_active]" value="1" @checked($r->is_active)></td>
                                    <td class="px-3 py-2.5"><input type="number" name="rules[{{ $r->id }}][max_size_mb]" value="{{ $r->max_size_mb }}" min="1" max="100" class="w-16 px-2 py-1 rounded border border-slate-300"></td>
                                    <td class="px-3 py-2.5"><input type="text" name="rules[{{ $r->id }}][allowed_formats]" value="{{ $r->allowed_formats }}" class="w-40 px-2 py-1 rounded border border-slate-300 font-mono text-[11px]"></td>
                                    <td class="px-3 py-2.5"><input type="number" name="rules[{{ $r->id }}][retention_years]" value="{{ $r->retention_years }}" min="1" max="25" class="w-16 px-2 py-1 rounded border border-slate-300"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
        <div class="flex justify-end">
            <button type="submit" class="min-h-[44px] px-6 rounded-xl bg-[#dc2626] text-white font-bold text-sm">Save Document Rules</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.settings.documents.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        @csrf
        <div>
            <label class="text-[11px] font-bold block mb-1">Scope</label>
            <select name="scope" class="w-full min-h-[40px] px-2.5 rounded-lg border border-slate-300 text-xs">
                <option value="individual">Individual</option>
                <option value="company">Company</option>
                <option value="diplomatic">Diplomatic</option>
                <option value="diaspora">Diaspora</option>
                <option value="technology_partner">Technology Partner</option>

            </select>
        </div>
        <div class="lg:col-span-2">
            <label class="text-[11px] font-bold block mb-1">New Document Label *</label>
            <input type="text" name="label" required placeholder="e.g. Diplomatic Exemption Letter" class="w-full min-h-[40px] px-3 rounded-lg border border-slate-300 text-xs">
        </div>
        <div><label class="text-[11px] font-bold block mb-1">Max MB</label><input type="number" name="max_size_mb" value="10" class="w-full min-h-[40px] px-2.5 rounded-lg border border-slate-300 text-xs"></div>
        <div><label class="text-[11px] font-bold block mb-1">Formats</label><input type="text" name="allowed_formats" value="pdf,jpg,png" class="w-full min-h-[40px] px-2.5 rounded-lg border border-slate-300 text-xs"></div>
        <input type="hidden" name="retention_years" value="7">
        <button type="submit" class="min-h-[40px] px-4 rounded-lg bg-slate-900 text-white font-bold text-xs">+ Add Custom Rule</button>
    </form>
</div>
@endsection
