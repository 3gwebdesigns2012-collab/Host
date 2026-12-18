{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Self-Hosted TinyMCE Editor Settings')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">📝 Self-Hosted TinyMCE Community Editor</h1>
            <p class="text-sm text-slate-500">Part 30 · Zero cloud API key required (GPL self-hosted bundle). Direct file &amp; image upload only — external URL insertion is locked OFF.</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-bold {{ $localScriptExists ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
            {{ $localScriptExists ? 'Local TinyMCE Bundle Detected' : 'Built-In Upload Toolbar Active (Optional TinyMCE GPL Drop-In)' }}
        </span>
    </div>

    <form method="POST" action="{{ route('admin.settings.editor.save') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5 shadow-sm">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Editor Mode</label>
                <select name="mode" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="self_hosted" @selected($cfg->mode === 'self_hosted')>Self-Hosted TinyMCE (Auto-fallback if absent)</option>
                    <option value="fallback_simple" @selected($cfg->mode === 'fallback_simple')>Lightweight Built-In Upload Toolbar</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Local TinyMCE Script Path</label>
                <input type="text" name="script_path" value="{{ $cfg->script_path }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Skin</label>
                <input type="text" name="skin" value="{{ $cfg->skin }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Toolbar Preset</label>
                <select name="toolbar_preset" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="minimal" @selected($cfg->toolbar_preset === 'minimal')>Minimal</option>
                    <option value="standard" @selected($cfg->toolbar_preset === 'standard')>Standard</option>
                    <option value="full" @selected($cfg->toolbar_preset === 'full')>Full</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Default Height (px)</label>
                <input type="number" name="default_height_px" min="160" max="1200" value="{{ $cfg->default_height_px }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Max Upload Size (KB)</label>
                <input type="number" name="max_upload_kb" min="128" max="51200" value="{{ $cfg->max_upload_kb }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Allowed Image Extensions</label>
                <input type="text" name="allowed_image_mimes" value="{{ $cfg->allowed_image_mimes }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Allowed Document Extensions</label>
                <input type="text" name="allowed_file_mimes" value="{{ $cfg->allowed_file_mimes }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-600 mb-1">Enabled Plugins</label>
                <input type="text" name="plugins" value="{{ $cfg->plugins }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-600 mb-1">Custom Toolbar Override (leave blank to use preset)</label>
                <input type="text" name="custom_toolbar" value="{{ $cfg->custom_toolbar }}" placeholder="{{ $cfg->resolvedToolbar() }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="flex flex-wrap gap-5 pt-2 border-t border-slate-100 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="allow_image_upload" value="1" @checked($cfg->allow_image_upload)> Direct Image Upload (<code>POST /editor/upload-image</code>)</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="allow_file_upload" value="1" @checked($cfg->allow_file_upload)> Direct Document Upload (<code>POST /editor/upload-file</code>)</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="watermark_uploaded_images" value="1" @checked($cfg->watermark_uploaded_images)> Stamp bottom-left watermark on uploaded images</label>
        </div>

        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-xs text-emerald-900">
            🔒 <strong>Upload-Only Policy:</strong> External image/video URL inputs are disabled. To upgrade the local toolbar to full TinyMCE Community GPL on Hostinger, drop <code>tinymce.min.js</code> into <code>public/vendor/tinymce/</code> — zero API key or Node.js required.
        </div>

        <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm">Save Editor Settings</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-3">
        <h2 class="text-lg font-extrabold text-slate-900">Live Sandbox Preview (Direct Image Upload Enabled)</h2>
        <textarea data-kad-editor rows="6" class="w-full rounded-xl border border-slate-300 p-3 text-sm tinymce-editor" placeholder="Test writing a service article or project note, or click 📤 Upload Image..."></textarea>
    </div>
</div>

@if($localScriptExists && $cfg->mode === 'self_hosted')
    <script src="{{ $cfg->script_path }}"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.kadInitEditors) {
        window.kadInitEditors({
            mode: @json($cfg->mode),
            height: {{ (int) $cfg->default_height_px }},
            plugins: @json($cfg->plugins),
            toolbar: @json($cfg->resolvedToolbar())
        });
    }
});
</script>
@endsection
