{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Website File Manager & Editor')
@section('heading', 'Website File Manager & Code Editor')
@section('content')
<div class="space-y-4">
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
        <span><strong>Admin-Only Tool:</strong> Every file save automatically stores a timestamped backup in <code>storage/app/private/admin-file-backups/</code>. PHP files are checked for parse errors before writing.</span>
        <a href="{{ route('admin.system.database') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800">Open Database Explorer →</a>
    </div>

    <!-- Breadcrumbs -->
    <div class="bg-white border border-slate-200 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex flex-wrap items-center gap-1.5 font-mono">
            <a href="{{ route('admin.system.files') }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 font-bold text-slate-900">/ (root)</a>
            @foreach($breadcrumbs as $bc)
                <span class="text-slate-400">/</span>
                <a href="{{ route('admin.system.files', ['dir' => $bc['path']]) }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-800">{{ $bc['label'] }}</a>
            @endforeach
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.system.files', ['file' => '.htaccess']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-slate-700">.htaccess</a>
            <a href="{{ route('admin.system.files', ['dir' => 'public', 'file' => 'public/.htaccess']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-slate-700">public/.htaccess</a>
            <a href="{{ route('admin.settings.seo-files') }}" class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 font-bold hover:bg-red-100">SEO Files Hub</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <!-- Left Directory Tree -->
        <div class="lg:col-span-4 space-y-4">
            <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-900 text-white text-xs font-bold flex items-center justify-between">
                    <span>Folders ({{ count($dirs) }}) &amp; Files ({{ count($files) }})</span>
                    @if($relDir !== '')
                        @php $parentDir = dirname($relDir) === '.' ? '' : dirname($relDir); @endphp
                        <a href="{{ route('admin.system.files', ['dir' => $parentDir]) }}" class="text-amber-300 hover:underline">↑ Up</a>
                    @endif
                </div>
                <div class="divide-y divide-slate-100 max-h-[560px] overflow-y-auto text-xs">
                    @foreach($dirs as $d)
                        <a href="{{ route('admin.system.files', ['dir' => $d['path']]) }}" class="flex items-center justify-between px-3 py-2 hover:bg-slate-50 font-semibold text-slate-800">
                            <span class="truncate">📁 {{ $d['name'] }}</span>
                            <span class="text-[10px] text-slate-400">dir</span>
                        </a>
                    @endforeach
                    @foreach($files as $f)
                        <div class="flex items-center justify-between px-3 py-2 {{ $editRel === $f['path'] ? 'bg-red-50 text-red-800 font-bold' : 'hover:bg-slate-50 text-slate-700' }}">
                            @if($f['editable'])
                                <a href="{{ route('admin.system.files', ['dir' => $relDir, 'file' => $f['path']]) }}" class="truncate flex-grow">📄 {{ $f['name'] }}</a>
                            @else
                                <span class="truncate flex-grow text-slate-400">🔒 {{ $f['name'] }}</span>
                            @endif
                            <span class="text-[10px] text-slate-400 ml-2 shrink-0">{{ number_format($f['size'] / 1024, 1) }} KB</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Create New File / Folder -->
            <form method="POST" action="{{ route('admin.system.files.create') }}" class="bg-white border border-slate-200 rounded-xl p-4 space-y-2.5 text-xs">
                @csrf
                <input type="hidden" name="dir" value="{{ $relDir }}">
                <p class="font-extrabold text-slate-900">+ Create File or Folder in <code>/{{ $relDir }}</code></p>
                <div class="flex gap-2">
                    <select name="kind" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs">
                        <option value="file">File</option>
                        <option value="folder">Folder</option>
                    </select>
                    <input type="text" name="name" required placeholder="example.txt" class="flex-grow px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs">
                </div>
                <button type="submit" class="w-full py-2 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800">Create</button>
            </form>
        </div>

        <!-- Right Code Editor -->
        <div class="lg:col-span-8">
            @if($editMeta !== null)
                <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                    <div class="px-4 py-3 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                            <p class="font-mono font-bold text-sm">{{ $editMeta['path'] }}</p>
                            <p class="text-[11px] text-slate-300">{{ $editMeta['lines'] }} lines · {{ number_format($editMeta['size'] / 1024, 2) }} KB · {{ $editMeta['writable'] ? 'Writable' : 'Read-only' }}</p>
                        </div>
                        <span class="px-2.5 py-1 rounded bg-emerald-600/20 text-emerald-300 font-bold">Auto-backup active</span>
                    </div>
                    <form method="POST" action="{{ route('admin.system.files.save') }}" class="p-4 space-y-3">
                        @csrf
                        <input type="hidden" name="path" value="{{ $editMeta['path'] }}">
                        <textarea name="content" rows="24" spellcheck="false" class="w-full font-mono text-xs bg-slate-950 text-emerald-200 p-3.5 rounded-xl border border-slate-700 leading-relaxed">{{ old('content', $editContent) }}</textarea>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] text-slate-500">All changes are logged to the immutable SHA-256 security audit log.</span>
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold text-xs shadow">💾 Save File Changes</button>
                        </div>
                    </form>

                    @if(count($backups) > 0)
                        <div class="border-t border-slate-200 p-4 bg-slate-50 text-xs">
                            <p class="font-extrabold text-slate-800 mb-2">Recent Automatic Backups (Click to Restore)</p>
                            <div class="space-y-1.5">
                                @foreach($backups as $bak)
                                    <form method="POST" action="{{ route('admin.system.files.restore') }}" class="flex items-center justify-between bg-white px-3 py-1.5 rounded-lg border border-slate-200" onsubmit="return confirm('Restore this backup? Current file will be overwritten.')">
                                        @csrf
                                        <input type="hidden" name="path" value="{{ $editMeta['path'] }}">
                                        <input type="hidden" name="backup" value="{{ $bak }}">
                                        <span class="font-mono text-[11px] truncate">{{ $bak }}</span>
                                        <button type="submit" class="px-2.5 py-1 rounded bg-amber-100 text-amber-900 font-bold hover:bg-amber-200 shrink-0 ml-2">Restore</button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <div class="bg-white border border-slate-200 rounded-xl p-12 text-center text-slate-500 text-sm">
                    <p class="text-3xl mb-2">🗂️</p>
                    <p class="font-bold text-slate-800">Select any text or code file from the left tree to view &amp; edit.</p>
                    <p class="text-xs mt-1">Supports <code>.php</code>, <code>.blade.php</code>, <code>.css</code>, <code>.js</code>, <code>.json</code>, <code>.xml</code>, <code>.txt</code>, <code>.md</code>, <code>.htaccess</code>, <code>.env</code>, and <code>.sql</code> up to 2 MB.</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
