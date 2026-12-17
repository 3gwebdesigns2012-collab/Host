<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\JobAlert;
use App\Models\JobApplication;
use App\Models\JobApplicationNote;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserType;
use App\Services\AdminUserCreationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCareerController extends Controller
{
    public function index(Request $request): View
    {
        $editId = (int) $request->query('edit', 0);
        $editing = $editId > 0 ? JobPosting::find($editId) : null;

        // With an active edit target, order that row first (on page 1) so the editor and table row
        // are never out of sync no matter how many openings exist.
        $jobsQuery = JobPosting::withCount('applications');
        if ($editing) {
            $jobsQuery->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$editing->id]);
        }
        $jobs = $jobsQuery->orderByDesc('is_featured')->latest('id')->paginate(20)->withQueryString();

        $userTypes = Schema::hasTable('user_types')
            ? UserType::where('is_active', true)->orderBy('sort_order')->get()
            : collect();

        $kpis = [
            'active_jobs' => JobPosting::where('is_active', true)->count(),
            'total_applications' => JobApplication::count(),
            'pending_applications' => JobApplication::where('status', 'pending')->count(),
            'shortlisted' => JobApplication::where('status', 'shortlisted')->count(),
            'hired' => JobApplication::where('status', 'hired')->count(),
            'alerts' => Schema::hasTable('job_alerts') ? JobAlert::where('is_active', true)->count() : 0,
        ];

        $copy = [
            'hero_badge' => Setting::getValue('careers.hero_badge', 'JOIN OUR DIGITAL SERVICES TEAM'),
            'hero_title' => Setting::getValue('careers.hero_title', 'Build the Future of Digital Services'),
            'hero_subtitle' => Setting::getValue('careers.hero_subtitle', 'Join our software, cloud, cybersecurity, quality engineering, customer success or digital growth teams.'),
            'sales_agent_callout_title' => Setting::getValue('careers.sales_agent_callout_title', 'Become a Remitova Services Referral Partner'),
            'sales_agent_callout_body' => Setting::getValue('careers.sales_agent_callout_body', 'Apply to become a Remitova technology-services referral partner through our Careers portal.'),
            'resume_max_mb' => (int) Setting::getValue('careers.resume_max_mb', 5),
            'auto_create_agent_accounts' => (bool) Setting::getValue('careers.auto_create_agent_accounts', true),
        ];

        return view('admin.careers.index', compact('jobs', 'userTypes', 'kpis', 'copy', 'editing'));
    }

    /**
     * Create a new opening, or update an existing one when `id` is posted.
     *
     * Boolean flags are read through `boolean()` WITHOUT an inline default, so an edit form that
     * leaves a checkbox unticked really turns that flag off. The previous `boolean(..., true)`
     * silently forced `is_active` / `is_salary_visible` back to true on every edit.
     */
    public function saveJob(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:80'],
            'location' => ['required', 'string', 'max:120'],
            'work_mode' => ['required', 'in:onsite,remote,hybrid'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,commission,internship'],
            'target_user_type' => ['nullable', 'string', 'max:48'],
            'experience_level' => ['nullable', 'string', 'max:32'],
            'description' => ['required', 'string'],
            'requirements' => ['nullable', 'string'],
            'responsibilities' => ['nullable', 'string'],
            'salary_range_min' => ['nullable', 'numeric', 'min:0'],
            'salary_range_max' => ['nullable', 'numeric', 'min:0'],
            'deadline' => ['nullable', 'date'],
        ]);

        if (($data['salary_range_min'] ?? null) !== null && ($data['salary_range_max'] ?? null) !== null
            && (float) $data['salary_range_min'] > (float) $data['salary_range_max']) {
            return back()->withInput()->withErrors([
                'salary_range_max' => 'The maximum salary / commission must be greater than or equal to the minimum.',
            ]);
        }

        $payload = [
            'title' => $data['title'],
            'department' => $data['department'],
            'location' => $data['location'],
            'work_mode' => $data['work_mode'],
            'employment_type' => $data['employment_type'],
            'target_user_type' => ($data['target_user_type'] ?? null) ?: null,
            'description' => $data['description'],
            'requirements' => $data['requirements'] ?? null,
            'responsibilities' => $data['responsibilities'] ?? null,
            'salary_range_min' => $data['salary_range_min'] ?? null,
            'salary_range_max' => $data['salary_range_max'] ?? null,
            'is_salary_visible' => $request->boolean('is_salary_visible'),
            'auto_create_account' => $request->boolean('auto_create_account'),
            'deadline' => ($data['deadline'] ?? null) ?: null,
            'is_active' => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
        ];

        if (Schema::hasColumn('job_postings', 'experience_level')) {
            $payload['experience_level'] = ($data['experience_level'] ?? null) ?: null;
        }

        if (! empty($data['id'])) {
            $job = JobPosting::findOrFail($data['id']);

            // Re-slug on rename so public URLs & Google Jobs JSON-LD stay canonical.
            $baseSlug = Str::slug($data['title']) ?: $job->slug;
            if ($baseSlug !== $job->slug) {
                $slug = $baseSlug;
                $n = 1;
                while (JobPosting::where('slug', $slug)->whereKeyNot($job->id)->exists()) {
                    $slug = $baseSlug.'-'.$n++;
                }
                $payload['slug'] = $slug;
            }

            $job->update($payload);
            $changes = collect($job->getChanges())->except(['updated_at'])->keys()->all();
            $msg = "Updated job posting \"{$job->title}\"".($changes !== [] ? ' ('.implode(', ', $changes).')' : '').'.';
            AuditLog::record('careers.job_updated', $msg, $job);
        } else {
            $baseSlug = Str::slug($data['title']);
            $slug = $baseSlug !== '' ? $baseSlug : 'job-opening';
            $n = 1;
            while (JobPosting::where('slug', $slug)->exists()) {
                $slug = ($baseSlug !== '' ? $baseSlug : 'job-opening').'-'.$n++;
            }
            $payload['posted_by'] = $request->user()?->id;
            $job = JobPosting::create($payload + ['slug' => $slug]);
            $msg = "Published job posting \"{$job->title}\".";
            AuditLog::record('careers.job_saved', $msg, $job);
        }

        return redirect()->route('admin.careers.index')
            ->with('success', $msg)
            ->withFragment('jobs-list');
    }

    /**
     * Quick publish/unpublish straight from the jobs table.
     */
    public function toggleJob(JobPosting $job): RedirectResponse
    {
        $job->update(['is_active' => ! $job->is_active]);

        $state = $job->is_active ? 'published' : 'unpublished (hidden from /careers)';
        $msg = "Job posting \"{$job->title}\" is now {$state}.";
        AuditLog::record('careers.job_toggled', $msg, $job);

        return back()->with('success', $msg);
    }

    public function deleteJob(JobPosting $job): RedirectResponse
    {
        $title = $job->title;
        $job->delete();
        AuditLog::record('careers.job_deleted', "Deleted job posting \"{$title}\"");

        return back()->with('success', "Deleted job posting \"{$title}\".");
    }

    public function updatePageCopy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hero_badge' => ['required', 'string', 'max:120'],
            'hero_title' => ['required', 'string', 'max:200'],
            'hero_subtitle' => ['required', 'string', 'max:500'],
            'sales_agent_callout_title' => ['required', 'string', 'max:200'],
            'sales_agent_callout_body' => ['required', 'string', 'max:800'],
            'resume_max_mb' => ['required', 'integer', 'min:1', 'max:15'],
        ]);

        foreach (['hero_badge', 'hero_title', 'hero_subtitle', 'sales_agent_callout_title', 'sales_agent_callout_body'] as $k) {
            Setting::setValue("careers.{$k}", $data[$k], 'careers', 'string');
        }
        Setting::setValue('careers.resume_max_mb', (string) $data['resume_max_mb'], 'careers', 'integer');
        Setting::setValue('careers.auto_create_agent_accounts', $request->boolean('auto_create_agent_accounts') ? '1' : '0', 'careers', 'boolean');

        return back()->with('success', 'Careers page content & recruitment settings saved.');
    }

    public function applications(Request $request): View
    {
        $jobId = $request->query('job_id');
        $status = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));

        $applications = JobApplication::with([
            'jobPosting:id,title,slug,department,target_user_type',
            'referringAgent:id,agent_code,referral_code',
            'user:id,name,email,role',
            'timelineNotes.admin:id,name',
        ])
            ->when($jobId, fn ($qr) => $qr->where('job_posting_id', (int) $jobId))
            ->when($status !== '', fn ($qr) => $qr->where('status', $status))
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('applicant_name', 'like', "%{$q}%")
                    ->orWhere('applicant_email', 'like', "%{$q}%")
                    ->orWhere('applicant_phone', 'like', "%{$q}%")
                    ->orWhere('application_code', 'like', "%{$q}%");
            }))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $jobs = JobPosting::orderBy('title')->get(['id', 'title']);
        $counts = [
            'all' => JobApplication::count(),
            'pending' => JobApplication::where('status', 'pending')->count(),
            'shortlisted' => JobApplication::where('status', 'shortlisted')->count(),
            'interviewed' => JobApplication::where('status', 'interviewed')->count(),
            'offered' => JobApplication::where('status', 'offered')->count(),
            'hired' => JobApplication::where('status', 'hired')->count(),
            'rejected' => JobApplication::where('status', 'rejected')->count(),
        ];

        return view('admin.careers.applications', compact('applications', 'jobs', 'counts', 'jobId', 'status', 'q'));
    }

    public function updateApplication(
        Request $request,
        JobApplication $application,
        AdminUserCreationService $userCreationService,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', 'in:pending,reviewed,shortlisted,interviewed,offered,hired,rejected'],
            'interview_at' => ['nullable', 'date'],
            'interview_link' => ['nullable', 'string', 'max:255'],
            'offer_salary_kes' => ['nullable', 'numeric', 'min:0'],
            'rejection_reason' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:2000'],
            'convert_to_account' => ['nullable', 'boolean'],
            'account_user_type' => ['nullable', 'string', 'max:48'],
        ]);

        $application->update([
            'status' => $data['status'],
            'interview_at' => $data['interview_at'] ?: $application->interview_at,
            'interview_link' => $data['interview_link'] ?: $application->interview_link,
            'offer_salary_kes' => $data['offer_salary_kes'] ?? $application->offer_salary_kes,
            'rejection_reason' => $data['status'] === 'rejected' ? ($data['rejection_reason'] ?? $application->rejection_reason) : null,
        ]);

        if (! empty($data['note'])) {
            JobApplicationNote::create([
                'application_id' => $application->id,
                'admin_id' => $request->user()?->id,
                'note' => trim($data['note']),
            ]);
        }

        $extraMsg = '';
        if ($request->boolean('convert_to_account') && ! $application->user_id) {
            $existing = User::where('email', $application->applicant_email)->first();
            if ($existing) {
                $application->update(['user_id' => $existing->id]);
                $extraMsg = ' Linked to existing user account.';
            } else {
                $targetType = $data['account_user_type'] ?: ($application->jobPosting?->target_user_type ?: 'sales_agent');
                $created = $userCreationService->createUser([
                    'email' => $application->applicant_email,
                    'full_name' => $application->applicant_name,
                    'phone' => $application->applicant_phone,
                    'county' => $application->applicant_county ?: (string) config('kenya.default_county', 'Nairobi'),
                    'user_type' => $targetType,
                    'otp_bypass' => true,
                    'force_password_change' => true,
                    'send_welcome_email' => true,
                    'referred_by_agent_id' => $application->referred_by_agent_id,
                    'notes' => "Hired via application {$application->application_code}",
                ], $request->user());
                $application->update(['user_id' => $created['user']->id, 'status' => 'hired']);
                $extraMsg = " Provisioned pre-verified {$targetType} account & emailed credentials to {$application->applicant_email}.";
            }
        }

        AuditLog::record('careers.application_updated', "Application {$application->application_code} → {$application->status}");

        return back()->with('success', "Updated application {$application->application_code} to ".strtoupper($application->status).".{$extraMsg}");
    }

    public function downloadResume(JobApplication $application): BinaryFileResponse|RedirectResponse
    {
        if (! $application->resume_path) {
            return back()->with('error', 'No resume file attached to this application.');
        }

        $rel = ltrim(str_replace('\\', '/', $application->resume_path), '/');
        if (str_contains($rel, '..')) {
            abort(403);
        }

        $abs = storage_path('app/'.$rel);
        if (! is_file($abs)) {
            return back()->with('error', 'Resume file not found on disk.');
        }

        return response()->download($abs, Str::slug($application->applicant_name).'-CV.'.pathinfo($abs, PATHINFO_EXTENSION));
    }

    public function exportApplicationsCsv(): StreamedResponse
    {
        $rows = JobApplication::with(['jobPosting:id,title', 'referringAgent:id,agent_code'])->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Job Title', 'Name', 'Email', 'Phone', 'County', 'Status', 'Ref Agent', 'Applied At']);
            foreach ($rows as $a) {
                fputcsv($out, [
                    $a->application_code, $a->jobPosting?->title, $a->applicant_name,
                    $a->applicant_email, $a->applicant_phone, $a->applicant_county,
                    $a->status, $a->referringAgent?->agent_code, $a->applied_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'career-applications-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }
}
