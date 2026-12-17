{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'AI Image Enhancement Settings')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">✨ AI Image Enhancement Pipeline</h1>
            <p class="text-sm text-slate-500">Image optimization for service, project and marketing assets with EXIF privacy protection, watermarking, WebP export and before/after revert.</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-bold {{ extension_loaded('gd') ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
            GD Extension: {{ extension_loaded('gd') ? 'Active' : 'Unavailable' }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <form method="POST" action="{{ route('admin.settings.images.save') }}" class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6 space-y-5 shadow-sm">
            @csrf
            <h2 class="text-lg font-extrabold text-slate-900">1. Provider &amp; Processing Options</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Primary Engine</label>
                    <select name="provider" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="gd" @selected($cfg->provider === 'gd')>Pure-PHP GD Local (Zero Cost, Always Available)</option>
                        <option value="replicate" @selected($cfg->provider === 'replicate')>Replicate (w/ GD Fallback)</option>
                        <option value="openai" @selected($cfg->provider === 'openai')>OpenAI Images (w/ GD Fallback)</option>
                        <option value="cloudinary" @selected($cfg->provider === 'cloudinary')>Cloudinary Auto-Enhance (w/ GD Fallback)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Encrypted Provider API Key (Optional)</label>
                    <input type="password" name="api_key" placeholder="{{ $cfg->api_key_encrypted ? 'Saved (leave blank to keep)' : 'Enter API key for cloud provider' }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Custom Endpoint URL (Optional)</label>
                    <input type="text" name="endpoint_url" value="{{ $cfg->endpoint_url }}" placeholder="https://api.replicate.com/v1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Cloudinary Cloud Name (Optional)</label>
                    <input type="text" name="cloud_name" value="{{ $cfg->cloud_name }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                @php
                    $toggles = [
                        'is_enabled' => 'Enable image enhancement pipeline',
                        'auto_enhance_on_upload' => 'Auto-enhance approved service and project uploads',
                        'auto_orient_strip_exif' => 'Auto-orient & strip EXIF GPS metadata',
                        'auto_tone_balance' => 'Auto brightness & contrast tone balance',
                        'denoise_enabled' => 'Gentle denoise smoothing filter',
                        'sharpen_enabled' => 'Crisp detail sharpen convolution',
                        'apply_bottom_left_watermark' => 'Stamp bottom-left company logo watermark',
                        'convert_to_webp' => 'Convert & optimize output to WebP',
                    ];
                @endphp
                @foreach($toggles as $field => $label)
                    <label class="flex items-center gap-2.5 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer text-sm">
                        <input type="checkbox" name="{{ $field }}" value="1" @checked($cfg->{$field}) class="rounded text-emerald-600">
                        <span class="font-medium text-slate-800">{{ $label }}</span>
                    </label>
                @endforeach
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">WebP Quality (50–98)</label>
                    <input type="number" name="webp_quality" min="50" max="98" value="{{ $cfg->webp_quality }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Watermark Opacity % (20–100)</label>
                    <input type="number" name="watermark_opacity" min="20" max="100" value="{{ $cfg->watermark_opacity }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Max Width px (640–3840)</label>
                    <input type="number" name="max_width_px" min="640" max="3840" value="{{ $cfg->max_width_px }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm">
                Save Enhancement Pipeline
            </button>
        </form>

        <form method="POST" action="{{ route('admin.settings.images.test') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm h-fit">
            @csrf
            <h2 class="text-lg font-extrabold text-slate-900">2. Upload &amp; Preview Test</h2>
            <p class="text-xs text-slate-500">Direct file upload only (no external URLs). Original is backed up automatically so you can compare before/after or revert in one click.</p>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Choose a sample service image (JPG / PNG / WebP, max 10MB)</label>
                <input type="file" name="sample_image" accept=".jpg,.jpeg,.png,.webp" required class="w-full text-sm file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-emerald-600 file:text-white file:font-bold hover:file:bg-emerald-700">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm">
                ✨ Enhance Sample Photo
            </button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <h2 class="text-lg font-extrabold text-slate-900 mb-4">Before / After Enhancement History &amp; 1-Click Revert</h2>
        @if($logs->isEmpty())
            <p class="text-sm text-slate-500">No images enhanced yet. Upload a sample photo above to inspect side-by-side results.</p>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach($logs as $log)
                    <div class="rounded-xl border border-slate-200 p-4 space-y-3 bg-slate-50">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-extrabold text-slate-900">#{{ $log->id }} · Engine: {{ strtoupper($log->provider_used) }}</span>
                            <span class="px-2 py-0.5 rounded-full font-bold {{ $log->status === 'reverted' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                {{ ucfirst($log->status) }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <div class="text-[11px] font-bold text-slate-500 mb-1">BEFORE (Backup)</div>
                                <img src="{{ $log->original_backup_path }}" alt="Original backup" class="w-full h-32 object-cover rounded-lg border border-slate-200" draggable="false">
                            </div>
                            <div>
                                <div class="text-[11px] font-bold text-emerald-700 mb-1">AFTER ({{ $log->status === 'reverted' ? 'Reverted' : 'Enhanced' }})</div>
                                <img src="{{ $log->enhanced_path }}" alt="Enhanced output" class="w-full h-32 object-cover rounded-lg border border-emerald-200" draggable="false">
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @foreach(($log->operations_json ?? []) as $op)
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">{{ $op }}</span>
                            @endforeach
                        </div>
                        @if($log->status !== 'reverted')
                            <form method="POST" action="{{ route('admin.settings.images.revert', $log) }}" data-confirm="Revert image #{{ $log->id }} back to its unedited original backup?">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold">
                                    ↩ Revert to Original
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
