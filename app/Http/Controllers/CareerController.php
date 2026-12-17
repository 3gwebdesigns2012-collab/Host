<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\JobAlert;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Services\SalesAgentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CareerController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $department = trim((string) $request->query('department', ''));
        $type = trim((string) $request->query('type', ''));
        $workMode = trim((string) $request->query('work_mode', ''));

        $jobs = collect();
        $featuredJobs = collect();
        $departments = collect();
        $salesAgentJob = null;

        if (Schema::hasTable('job_postings')) {
            $base = JobPosting::query()
                ->where('is_active', true)
                ->where(fn ($qr) => $qr->whereNull('deadline')->orWhere('deadline', '>=', now()->toDateString()));

            $departments = (clone $base)->distinct()->orderBy('department')->pluck('department');
            $featuredJobs = (clone $base)->where('is_featured', true)->orderByDesc('id')->limit(3)->get();
            $salesAgentJob = (clone $base)->where('target_user_type', 'sales_agent')->orderByDesc('is_featured')->first();

            $jobs = (clone $base)
                ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                    $sub->where('title', 'like', "%{$q}%")
                        ->orWhere('description', 'like', "%{$q}%")
                        ->orWhere('location', 'like', "%{$q}%")
                        ->orWhere('department', 'like', "%{$q}%");
                }))
                ->when($department !== '', fn ($qr) => $qr->where('department', $department))
                ->when($type !== '', fn ($qr) => $qr->where('employment_type', $type))
                ->when($workMode !== '', fn ($qr) => $qr->where('work_mode', $workMode))
                ->orderByDesc('is_featured')
                ->latest('id')
                ->paginate(12)
                ->withQueryString();
        }

        $copy = [
            'badge' => Setting::getValue('careers.hero_badge', 'WE ARE HIRING DIGITAL TALENT'),
            'title' => Setting::getValue('careers.hero_title', 'Build the Future of Digital Services'),
            'subtitle' => Setting::getValue('careers.hero_subtitle', 'Join our software, cloud, security, operations and customer success teams.'),
            'callout_title' => Setting::getValue('careers.sales_agent_callout_title', 'Become a Remitova Services Referral Partner'),
            'callout_body' => Setting::getValue('careers.sales_agent_callout_body', 'Help organizations discover software, hosting, cloud and managed IT services.'),
            'culture' => Setting::getValue('careers.culture_note', 'Build useful technology with integrity, clear ownership and thoughtful customer support.'),
        ];

        $careerSettings = \App\Models\JobApplicationSetting::forCurrentTenant(false);
        $agentSettings = \App\Models\AgentPayoutSetting::forCurrentTenant(false);

        return view('careers.index', compact(
            'jobs', 'featuredJobs', 'departments', 'salesAgentJob',
            'q', 'department', 'type', 'workMode', 'copy',
            'careerSettings', 'agentSettings'
        ));
    }

    public function show(string $slug, Request $request): View
    {
        $job = JobPosting::where('slug', $slug)->where('is_active', true)->firstOrFail();
        $job->increment('views_count');

        $counties = config('kenya.counties', ['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Kiambu', 'Uasin Gishu']);
        $resumeMaxMb = max(1, min(15, (int) Setting::getValue('careers.resume_max_mb', 5)));

        // Pre-fill referral code from ?ref= cookie if visitor arrived via a Sales Agent
        $prefillRef = '';
        $rawCookie = $request->cookie(SalesAgentService::REF_COOKIE) ?? session('kad_sales_ref_meta');
        if (is_string($rawCookie)) {
            $decoded = json_decode($rawCookie, true);
            $prefillRef = is_array($decoded) ? (string) ($decoded['code'] ?? '') : $rawCookie;
        }

        // Google Jobs Schema.org JobPosting JSON-LD
        $companyName = Setting::getValue('brand.trade_name', config('app.name', 'Remitova'));
        $jsonLd = [
            '@context' => 'https://schema.org/',
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => strip_tags((string) $job->description),
            'datePosted' => $job->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'validThrough' => $job->deadline ? $job->deadline->endOfDay()->toIso8601String() : now()->addMonths(3)->toIso8601String(),
            'employmentType' => $job->schema_employment_type,
            'hiringOrganization' => [
                '@type' => 'Organization',
                'name' => $companyName,
                'sameAs' => url('/'),
            ],
            'jobLocation' => [
                '@type' => 'Place',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressLocality' => $job->location,
                    'addressCountry' => strtoupper((string) ((function_exists('tenant') ? tenant()?->country_code : null) ?: 'KE')),
                ],
            ],
        ];
        if ($job->work_mode === 'remote') {
            $jsonLd['jobLocationType'] = 'TELECOMMUTE';
        }
        if ($job->is_salary_visible && $job->salary_range_min) {
            $jsonLd['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => strtoupper((string) ((function_exists('tenant') ? tenant()?->default_currency : null) ?: 'KES')),
                'value' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => (float) $job->salary_range_min,
                    'maxValue' => (float) ($job->salary_range_max ?: $job->salary_range_min),
                    'unitText' => 'MONTH',
                ],
            ];
        }

        $relatedJobs = JobPosting::where('is_active', true)
            ->where('id', '!=', $job->id)
            ->where('department', $job->department)
            ->limit(3)
            ->get();

        return view('careers.show', compact('job', 'counties', 'resumeMaxMb', 'prefillRef', 'jsonLd', 'relatedJobs'));
    }

    public function track(Request $request): View
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        $email = strtolower(trim((string) $request->query('email', '')));
        $application = null;
        $searched = ($code !== '' || $email !== '');

        if ($code !== '' && $email !== '' && Schema::hasTable('job_applications')) {
            $application = JobApplication::with('jobPosting:id,title,slug,department,location,employment_type')
                ->where('application_code', $code)
                ->where('applicant_email', $email)
                ->first();
        }

        return view('careers.track', compact('code', 'email', 'application', 'searched'));
    }

    public function subscribeAlert(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'department' => ['nullable', 'string', 'max:80'],
            'employment_type' => ['nullable', 'string', 'max:24'],
        ]);

        JobAlert::updateOrCreate(
            ['email' => strtolower(trim($data['email']))],
            [
                // Optional filters: the compact footer/callout form posts only `email`, so both
                // keys may legitimately be absent from the validated payload.
                'department' => ($data['department'] ?? null) ?: null,
                'employment_type' => ($data['employment_type'] ?? null) ?: null,
                'is_active' => true,
                'token' => Str::random(40),
            ]
        );

        return back()->with('success', 'Subscribed to Remitova career updates!');
    }

    public function rssFeed(): Response
    {
        $jobs = Schema::hasTable('job_postings')
            ? JobPosting::where('is_active', true)->latest('id')->limit(30)->get()
            : collect();

        $site = Setting::getValue('brand.trade_name', config('app.name', 'Remitova'));
        $esc = fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $items = '';
        foreach ($jobs as $job) {
            $link = route('careers.show', $job->slug);
            $pubDate = ($job->created_at ?? now())->toRssString();
            $desc = Str::limit(strip_tags((string) $job->description), 400);
            $items .= "<item><title>{$esc($job->title)} ({$esc($job->location)})</title><link>{$esc($link)}</link><guid>{$esc($link)}</guid><pubDate>{$esc($pubDate)}</pubDate><category>{$esc($job->department)}</category><description>{$esc($desc)}</description></item>\n";
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rss version="2.0"><channel>'
            ."<title>{$esc($site)} — Careers &amp; Digital Services Roles</title>"
            .'<link>'.$esc(route('careers')).'</link>'
            ."<description>Latest software, cloud, digital operations and services referral opportunities at {$esc($site)}.</description>"
            .$items
            .'</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}
