{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Careers & Job Postings — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">Careers &amp; Recruitment Management</h1>
            <p class="text-xs text-slate-600">Publish job openings with Google Jobs JSON-LD, control auto-creation of Sales Agent accounts &amp; edit public <strong>/careers</strong> page copy.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('careers') }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 text-xs font-bold">🌐 View Public /careers</a>
            <a href="{{ route('admin.careers.applications') }}" class="px-3.5 py-2 rounded-xl bg-[#dc2626] text-white text-xs font-black">📥 Applications Queue ({{ $kpis['pending_applications'] }} pending)</a>
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Active Jobs</div><div class="text-xl font-black">{{ $kpis['active_jobs'] }}</div></div>
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Applications</div><div class="text-xl font-black">{{ $kpis['total_applications'] }}</div></div>
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Pending</div><div class="text-xl font-black text-amber-600">{{ $kpis['pending_applications'] }}</div></div>
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Shortlisted</div><div class="text-xl font-black text-blue-600">{{ $kpis['shortlisted'] }}</div></div>
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Hired</div><div class="text-xl font-black text-emerald-600">{{ $kpis['hired'] }}</div></div>
        <div class="bg-white rounded-2xl border p-3.5"><div class="text-[10px] font-bold text-slate-500 uppercase">Alert Subs</div><div class="text-xl font-black">{{ $kpis['alerts'] }}</div></div>
    </div>

    {{-- Publish / Edit Job Form (prefilled when ?edit={id} is present) --}}
    @php
        $isEditing = ! empty($editing);
        $salaryMin = old('salary_range_min', $isEditing ? $editing->salary_range_min : null);
        $salaryMax = old('salary_range_max', $isEditing ? $editing->salary_range_max : null);
        if ($salaryMin !== null && $salaryMin !== '' && is_numeric($salaryMin)) {
            $salaryMin = (float) $salaryMin == floor((float) $salaryMin) ? (int) $salaryMin : (float) $salaryMin;
        } else {
            $salaryMin = '';
        }
        if ($salaryMax !== null && $salaryMax !== '' && is_numeric($salaryMax)) {
            $salaryMax = (float) $salaryMax == floor((float) $salaryMax) ? (int) $salaryMax : (float) $salaryMax;
        } else {
            $salaryMax = '';
        }
    @endphp
    <form method="POST" action="{{ route('admin.careers.jobs.save') }}" id="job-editor"
          class="bg-white rounded-2xl border-2 {{ $isEditing ? 'border-amber-400 ring-2 ring-amber-100' : 'border-slate-200' }} p-5 space-y-3 scroll-mt-24">
        @csrf
        @if($isEditing)
            <input type="hidden" name="id" value="{{ $editing->id }}">
        @endif
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <h2 class="text-base font-black text-slate-900">
                {{ $isEditing ? '✏️ Edit Job Opening' : '➕ Post a New Job Opening' }}
            </h2>
            @if($isEditing)
                <div class="flex items-center gap-2 text-[11px]">
                    <span class="px-2 py-1 rounded-full bg-amber-100 text-amber-900 font-black">Editing #{{ $editing->id }}</span>
                    <a href="{{ route('careers.show', $editing->slug) }}" target="_blank" class="px-2 py-1 rounded bg-slate-100 font-bold">View live</a>
                    <a href="{{ route('admin.careers.index') }}" class="px-2 py-1 rounded bg-slate-900 text-white font-bold">Cancel edit</a>
                </div>
            @endif
        </div>

        @if($errors->any())
            <div class="rounded-xl bg-red-50 border border-red-300 text-red-800 text-xs px-3 py-2 space-y-1">
                @foreach($errors->all() as $err)
                    <div>• {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
            <input type="text" name="title" required maxlength="160" value="{{ old('title', $isEditing ? $editing->title : '') }}" placeholder="Job Title (e.g. Regional Sales Agent — Kisumu)" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="department" required maxlength="80" value="{{ old('department', $isEditing ? $editing->department : 'Sales & Growth') }}" placeholder="Department" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="location" required maxlength="120" value="{{ old('location', $isEditing ? $editing->location : 'Nairobi, Kenya') }}" placeholder="Location" class="px-3 py-2 rounded-xl border border-slate-300">
            <select name="work_mode" class="px-3 py-2 rounded-xl border border-slate-300">
                @foreach(['hybrid' => 'Hybrid', 'remote' => 'Remote', 'onsite' => 'On-site'] as $wmVal => $wmLabel)
                    <option value="{{ $wmVal }}" @selected(old('work_mode', $isEditing ? $editing->work_mode : 'hybrid') === $wmVal)>{{ $wmLabel }}</option>
                @endforeach
            </select>
            <select name="employment_type" class="px-3 py-2 rounded-xl border border-slate-300">
                @foreach(['full_time' => 'Full-Time', 'commission' => 'Commission-Based', 'contract' => 'Contract', 'part_time' => 'Part-Time', 'internship' => 'Internship'] as $etVal => $etLabel)
                    <option value="{{ $etVal }}" @selected(old('employment_type', $isEditing ? $editing->employment_type : 'full_time') === $etVal)>{{ $etLabel }}</option>
                @endforeach
            </select>
            <select name="target_user_type" class="px-3 py-2 rounded-xl border border-slate-300">
                <option value="">-- Target Account Role (optional) --</option>
                @foreach($userTypes as $ut)
                    <option value="{{ $ut->slug }}" @selected(old('target_user_type', $isEditing ? $editing->target_user_type : '') === $ut->slug)>{{ $ut->name }}</option>
                @endforeach
            </select>
            <select name="experience_level" class="px-3 py-2 rounded-xl border border-slate-300">
                <option value="">-- Experience Level (optional) --</option>
                @foreach(['intern' => 'Intern / Entry', 'junior' => 'Junior', 'mid' => 'Mid-level', 'senior' => 'Senior', 'lead' => 'Lead / Manager', 'executive' => 'Executive'] as $xpVal => $xpLabel)
                    <option value="{{ $xpVal }}" @selected(old('experience_level', $isEditing ? $editing->experience_level : '') === $xpVal)>{{ $xpLabel }}</option>
                @endforeach
            </select>
            <input type="number" name="salary_range_min" step="0.01" min="0" value="{{ $salaryMin }}" placeholder="Min Salary / Est. Comm (KES)" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="number" name="salary_range_max" step="0.01" min="0" value="{{ $salaryMax }}" placeholder="Max Salary / Est. Comm (KES)" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="date" name="deadline" value="{{ old('deadline', $isEditing && $editing->deadline ? $editing->deadline->toDateString() : '') }}" class="px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <textarea name="description" rows="4" required placeholder="Job description (HTML or plain text)..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs tinymce-editor">{{ old('description', $isEditing ? $editing->description : '') }}</textarea>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <textarea name="requirements" rows="3" placeholder="Requirements (optional)..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs tinymce-editor">{{ old('requirements', $isEditing ? $editing->requirements : '') }}</textarea>
            <textarea name="responsibilities" rows="3" placeholder="Responsibilities (optional)..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs tinymce-editor">{{ old('responsibilities', $isEditing ? $editing->responsibilities : '') }}</textarea>
        </div>
        <div class="flex flex-wrap gap-4 text-xs font-semibold">
            <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $isEditing ? $editing->is_active : true))> Active (visible on /careers)</label>
            <label><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $isEditing ? $editing->is_featured : false))> Featured</label>
            <label><input type="checkbox" name="is_salary_visible" value="1" @checked(old('is_salary_visible', $isEditing ? $editing->is_salary_visible : true))> Display Salary</label>
            <label class="text-emerald-800"><input type="checkbox" name="auto_create_account" value="1" @checked(old('auto_create_account', $isEditing ? $editing->auto_create_account : false))> Auto-Create Pre-Verified Account on Apply (e.g. Sales Agent)</label>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white text-xs font-black">
                {{ $isEditing ? '💾 Save Changes' : 'Publish Job Opening' }}
            </button>
            @if($isEditing)
                <a href="{{ route('admin.careers.index') }}" class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 text-xs font-bold">Cancel</a>
            @endif
        </div>
    </form>

    {{-- Jobs List --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto" id="jobs-list">
        <div class="px-4 py-3 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <h2 class="text-sm font-black text-slate-900">📋 Posted Job Openings ({{ $jobs->total() }})</h2>
            <div class="text-[11px] text-slate-500">Edit any opening in place, or unpublish it to hide it from <code>/careers</code> without losing applicants.</div>
        </div>
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                <tr>
                    <th class="px-4 py-3">Position</th>
                    <th class="px-4 py-3">Dept / Type</th>
                    <th class="px-4 py-3">Salary / Commission</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Auto-Account</th>
                    <th class="px-4 py-3">Applicants</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($jobs as $j)
                    <tr class="hover:bg-slate-50 {{ ! empty($editing) && $editing->id === $j->id ? 'bg-amber-50' : '' }}">
                        <td class="px-4 py-3">
                            <div class="font-black text-slate-900">{{ $j->is_featured ? '⭐ ' : '' }}{{ $j->title }}</div>
                            <div class="text-[10px] text-slate-500">{{ $j->location }} · {{ ucfirst($j->work_mode) }} · Deadline: {{ $j->deadline?->format('d M Y') ?? 'Open' }}</div>
                        </td>
                        <td class="px-4 py-3"><div>{{ $j->department }}</div><div class="text-[10px] text-slate-500">{{ $j->employment_type_label }}</div></td>
                        <td class="px-4 py-3 text-[11px] font-semibold">{{ $j->salary_display }}</td>
                        <td class="px-4 py-3">
                            @if($j->is_active)
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">● Live</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-black">○ Draft / Hidden</span>
                            @endif
                            @if($j->isExpired())
                                <div class="text-[10px] text-red-600 font-bold mt-1">Deadline passed</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($j->auto_create_account)
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">✓ Auto ({{ $j->target_user_type ?: 'sales_agent' }})</span>
                            @else
                                <span class="text-slate-400">Manual hire</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-black">
                            <a href="{{ route('admin.careers.applications', ['job_id' => $j->id]) }}" class="text-blue-700 hover:underline">{{ $j->applications_count }} applicant(s)</a>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                            <a href="{{ route('admin.careers.index', ['edit' => $j->id]) }}#job-editor"
                               class="px-2 py-1 rounded bg-amber-400 text-slate-900 text-[10px] font-black">✏️ Edit</a>
                            <form method="POST" action="{{ route('admin.careers.jobs.toggle', $j) }}" class="inline">@csrf
                                <button class="px-2 py-1 rounded bg-slate-100 text-slate-800 text-[10px] font-bold">{{ $j->is_active ? 'Unpublish' : 'Publish' }}</button>
                            </form>
                            <a href="{{ route('careers.show', $j->slug) }}" target="_blank" class="px-2 py-1 rounded bg-slate-100 text-[10px] font-bold">View</a>
                            <form method="POST" action="{{ route('admin.careers.jobs.delete', $j) }}" class="inline" onsubmit="return confirm('Delete this job and its applications?');">@csrf @method('DELETE')
                                <button class="px-2 py-1 rounded bg-red-100 text-red-700 text-[10px] font-bold">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-slate-500">
                            No job openings yet — use the form above to publish your first role.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t">{{ $jobs->links() }}</div>
    </div>

    {{-- Editable Careers Page Copy --}}
    <form method="POST" action="{{ route('admin.careers.copy.save') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
        @csrf
        <h2 class="text-sm font-black">✏️ Edit Public Careers Page Copy &amp; Upload Limits</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            <input type="text" name="hero_badge" value="{{ $copy['hero_badge'] }}" required class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="number" name="resume_max_mb" min="1" max="15" value="{{ $copy['resume_max_mb'] }}" required class="px-3 py-2 rounded-xl border border-slate-300" placeholder="Max Resume MB">
            <input type="text" name="hero_title" value="{{ $copy['hero_title'] }}" required class="px-3 py-2 rounded-xl border border-slate-300 md:col-span-2">
            <textarea name="hero_subtitle" rows="2" required class="px-3 py-2 rounded-xl border border-slate-300 md:col-span-2 tinymce-editor">{{ $copy['hero_subtitle'] }}</textarea>
            <input type="text" name="sales_agent_callout_title" value="{{ $copy['sales_agent_callout_title'] }}" required class="px-3 py-2 rounded-xl border border-slate-300 md:col-span-2">
            <textarea name="sales_agent_callout_body" rows="2" required class="px-3 py-2 rounded-xl border border-slate-300 md:col-span-2 tinymce-editor">{{ $copy['sales_agent_callout_body'] }}</textarea>
        </div>
        <label class="inline-flex items-center gap-2 text-xs font-semibold">
            <input type="checkbox" name="auto_create_agent_accounts" value="1" @checked($copy['auto_create_agent_accounts'])>
            Enable instant auto-account creation for Sales Agent roles marked "Auto-Create"
        </label>
        <div><button class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-black">Save Page Copy</button></div>
    </form>
</div>
@endsection
