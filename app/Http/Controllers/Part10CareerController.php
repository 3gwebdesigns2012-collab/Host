<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Jobs\ProcessApplicationWithAI;
use App\Models\AgentPayoutSetting;
use App\Models\JobApplication;
use App\Models\JobApplicationDraft;
use App\Models\JobApplicationSetting;
use App\Models\JobPosting;
use App\Models\SalesAgentProfile;
use App\Services\AiResumeParserService;
use App\Services\CareerFeeAndOnboardingService;
use App\Services\CaptchaService;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * IT-company careers, free job applications, AI resume parsing, partner onboarding, receipts and offer e-signature workflows.
 */
class Part10CareerController extends Controller
{
    public function __construct(
        protected CareerFeeAndOnboardingService $feeService,
        protected AiResumeParserService $resumeParser
    ) {}

    /**
     * GET /careers/{slug}/apply — 9-Step Application Wizard.
     */
    public function showWizard(Request $request, string $slug): View
    {
        $job = JobPosting::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $settings = JobApplicationSetting::forCurrentTenant(false);

        $draft = null;
        if ($token = (string) $request->query('draft', '')) {
            $draft = JobApplicationDraft::query()
                ->where('draft_token', $token)
                ->where('job_posting_id', $job->id)
                ->whereNull('completed_at')
                ->first();
        }

        $questions = is_array($job->screening_questions_json) && ! empty($job->screening_questions_json)
            ? $job->screening_questions_json
            : [
                'How many years of relevant experience do you have?',
                'What motivates you to join our team in this role?',
                'When are you available to start if selected?',
            ];

        return view('careers.apply-wizard', [
            'job' => $job,
            'settings' => $settings,
            'draft' => $draft,
            'questions' => $questions,
            'brand' => BrandingConfig::site(),
        ]);
    }

    /**
     * POST /careers/{slug}/apply/parse-resume — AJAX upload-only resume extraction & AI preview.
     */
    public function parseResumePreview(Request $request, string $slug): JsonResponse
    {
        $job = JobPosting::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $request->validate([
            'resume' => 'required|file|mimes:pdf,doc,docx,txt|max:10240',
        ]);

        $file = $request->file('resume');
        $rawText = $this->resumeParser->extractRawText($file->getRealPath());
        $parsed = $this->resumeParser->parseText($rawText, JobApplicationSetting::forCurrentTenant(false), [
            'name' => $request->input('applicant_name', ''),
            'email' => $request->input('applicant_email', ''),
            'phone' => $request->input('applicant_phone', ''),
        ]);

        return response()->json([
            'ok' => true,
            'job_id' => $job->id,
            'filename' => $file->getClientOriginalName(),
            'size_kb' => (int) round($file->getSize() / 1024),
            'parsed' => $parsed,
        ]);
    }

    /**
     * POST /careers/{slug}/apply/draft — Save career application wizard progress.
     */
    public function saveDraft(Request $request, string $slug): JsonResponse
    {
        $job = JobPosting::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $token = trim((string) $request->input('draft_token', '')) ?: Str::random(40);
        $step = max(1, min(9, (int) $request->input('current_step', 1)));

        $draft = JobApplicationDraft::query()->updateOrCreate(
            ['draft_token' => $token],
            [
                'tenant_id' => $job->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
                'job_posting_id' => $job->id,
                'user_id' => auth()->id(),
                'applicant_email' => strtolower(trim((string) $request->input('applicant_email', ''))) ?: null,
                'applicant_name' => trim((string) $request->input('applicant_name', '')) ?: null,
                'current_step' => $step,
                'payload_json' => $request->except(['_token', 'resume']),
                'abandoned_at_fee_step' => false,
                'expires_at' => now()->addDays(14),
            ]
        );

        return response()->json([
            'ok' => true,
            'draft_token' => $draft->draft_token,
            'resume_url' => route('careers.apply.wizard', ['slug' => $job->slug, 'draft' => $draft->draft_token]),
        ]);
    }

    /**
     * POST /careers/{slug}/apply/submit — Full 9-step submission handler (with backward-compat for direct POST /careers/{slug}/apply).
     */
    public function submit(Request $request, string $slug): RedirectResponse
    {
        $job = JobPosting::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        // Enforce CAPTCHA when enabled in admin settings
        $cap = app(CaptchaService::class)->verify($request, 'careers_apply');
        if (! $cap['passed']) {
            return back()->withInput()->withErrors(['captcha' => $cap['message']]);
        }

        // Strict upload-only resume enforcement (reject external links)
        if ($request->filled('resume_url') && ! $request->hasFile('resume')) {
            return back()->withInput()->withErrors([
                'resume' => 'External resume URLs are not permitted. Please upload your PDF, DOC, or DOCX resume directly.',
            ]);
        }

        $data = $request->validate([
            'applicant_name' => 'required|string|max:120',
            'applicant_email' => 'required|email|max:160',
            'applicant_phone' => 'required|string|max:40',
            'applicant_county' => 'nullable|string|max:80',
            'applicant_country' => 'nullable|string|max:80',
            'resume' => 'required|file|mimes:pdf,doc,docx,txt|max:10240',
            'cover_letter' => 'nullable|string|max:12000',
            'referral_code' => 'nullable|string|max:40',
            'screening_answers' => 'nullable|array',
            'terms_accepted' => 'nullable',
            'draft_token' => 'nullable|string|max:64',
        ]);

        $settings = JobApplicationSetting::forCurrentTenant(false);
        $applicationCurrency = strtoupper((string) (function_exists('tenant_currency') ? tenant_currency() : 'USD'));

        // Save resume inside private storage/app/private/resumes/YYYY-MM/
        $relDir = 'private/resumes/'.date('Y-m');
        $absDir = storage_path('app/'.$relDir);
        File::ensureDirectoryExists($absDir);
        $uploaded = $request->file('resume');
        $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'pdf');
        $safeName = 'cv-'.date('YmdHis').'-'.Str::lower(Str::random(8)).'.'.$ext;
        $uploaded->move($absDir, $safeName);
        $resumePath = $relDir.'/'.$safeName;

        // Resolve optional referring sales agent
        $refAgent = null;
        $refCode = strtoupper(trim((string) ($data['referral_code'] ?? '')));
        if ($refCode !== '') {
            $refAgent = SalesAgentProfile::query()->where('referral_code', $refCode)->first();
        }

        // All employment applications are free. Partner verification, when required, is a separate workflow.
        $invoiceNo = null;

        $appCode = 'APP-'.strtoupper(Str::random(8));
        $application = JobApplication::query()->create([
            'tenant_id' => $job->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
            'application_code' => $appCode,
            'job_posting_id' => $job->id,
            'user_id' => auth()->id(),
            'applicant_name' => strip_tags($data['applicant_name']),
            'applicant_email' => strtolower(trim($data['applicant_email'])),
            'applicant_phone' => trim($data['applicant_phone']),
            'applicant_county' => trim((string) ($data['applicant_county'] ?? '')) ?: null,
            'applicant_country' => trim((string) ($data['applicant_country'] ?? '')) ?: (BrandingConfig::site()['country_name'] ?? 'Kenya'),
            'resume_path' => $resumePath,
            'cover_letter' => $data['cover_letter'] ?? null,
            'screening_answers_json' => $data['screening_answers'] ?? null,
            'referred_by_agent_id' => $refAgent?->id,
            'referral_code_used' => $refCode ?: null,
            'status' => $settings?->application_status_default ?: 'pending',
            'applied_at' => now(),
            'application_fee_paid' => false,
            'application_fee_amount' => 0.00,
            'application_fee_currency' => $applicationCurrency,
            'application_fee_transaction_id' => null,
            'application_fee_paid_at' => null,
            'application_fee_gateway' => null,
            'application_fee_gateway_reference' => null,
            'application_fee_invoice_no' => $invoiceNo,
            'fee_waiver_code' => null,
            'fee_discount_amount' => 0.00,
            'fee_acknowledged_at' => null,
            'timeline_json' => [[
                'at' => now()->toIso8601String(),
                'event' => 'submitted',
                'detail' => 'Application submitted. No application or processing payment is required.',
                'actor' => $data['applicant_name'],
            ]],
        ]);

        $job->increment('applications_count');

        // Auto-create user account immediately so credentials + 6-digit OTP are sent to applicant's email
        $accountInfo = null;
        $credentialsEmailFailed = false;
        if ($job->auto_create_account || ($settings && $settings->auto_create_account_on_application) || $job->target_user_type === 'sales_agent') {
            try {
                $accountInfo = $this->feeService->ensureApplicantAccount($application, $job, $settings);
                $credentialsEmailFailed = ($accountInfo['created'] ?? false) && ! ($accountInfo['email_sent'] ?? false);

                // A free employment application does not waive a separately configured partner gate.
                // Only verify automatically when the partner verification setting itself is disabled/free.
                $agentGateFee = $accountInfo['user']
                    ? $this->feeService->resolveVerificationFee(null, $accountInfo['user'])
                    : ['required' => false, 'amount' => 0.0];
                $eligibleForAutoVerify = ! (bool) ($agentGateFee['required'] ?? false)
                    || (float) ($agentGateFee['amount'] ?? 0) <= 0;

                if ($eligibleForAutoVerify && ($accountInfo['user']?->role ?? null) === 'sales_agent') {
                    $prof = SalesAgentProfile::withoutGlobalScopes()->where('user_id', $accountInfo['user']->id)->first();
                    if ($prof && ! $prof->isGateVerified()) {
                        $prof->update([
                            'verification_gate_status' => 'verified',
                            'verification_fee_paid' => true,
                            'verification_fee_amount' => 0.00,
                            'verification_approved_at' => now(),
                            'status' => 'active',
                        ]);
                    }
                }
                $application->appendTimeline(
                    'account_provisioned',
                    ($accountInfo['created'] ?? false)
                        ? "Account created ({$accountInfo['user']->email}, role: {$accountInfo['user']->role}). "
                            .($credentialsEmailFailed ? 'Credentials email pending (SMTP delivery failed).' : 'Login credentials & OTP sent.')
                        : "Linked to existing account ({$accountInfo['user']->email})."
                );
            } catch (\Throwable $e) {
                Log::error('Applicant account provisioning error during career submission (non-fatal)', [
                    'application_id' => $application->id,
                    'email' => $application->applicant_email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Mark draft complete if applicable
        if (! empty($data['draft_token'])) {
            try {
                JobApplicationDraft::query()
                    ->where('draft_token', $data['draft_token'])
                    ->update(['completed_at' => now(), 'abandoned_at_fee_step' => false]);
            } catch (\Throwable $e) {
                Log::warning('Draft completion update failed (non-fatal)', ['error' => $e->getMessage()]);
            }
        }

        // Dispatch AI resume parsing & bias-mitigated sorting job (never crash applicant submission)
        if ($job->parse_resume_enabled !== false) {
            try {
                ProcessApplicationWithAI::dispatch($application->id);
            } catch (\Throwable $e) {
                Log::warning('Career AI processing failed (non-fatal)', [
                    'application_id' => $application->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Send polite application confirmation email (non-fatal if SMTP is down/misconfigured)
        $confirmEmailSent = $this->feeService->sendPoliteEmail($application->applicant_email, 'application_received', [
            'name' => $application->applicant_name,
            'job_title' => $job->title,
            'application_code' => $application->application_code,
            'fee_amount' => number_format((float) $application->application_fee_amount, 2),
            'currency' => $application->application_fee_currency,
            'invoice_no' => '',
            'track_url' => route('careers.track', ['code' => $application->application_code, 'email' => $application->applicant_email]),
        ]);

        $emailFailed = $credentialsEmailFailed || ! $confirmEmailSent;

        if ($accountInfo['created'] ?? false) {
            $successBanner = $credentialsEmailFailed
                ? "Thank you, {$application->applicant_name}! Your application ({$application->application_code}) is complete and your account has been created."
                : "Thank you, {$application->applicant_name}! Your application ({$application->application_code}) is complete and your account has been created. Check your email ({$application->applicant_email}) for your login details and 6-digit OTP code, then sign in to verify your account and start working!";
        } else {
            $successBanner = "Thank you, {$application->applicant_name}! Your application ({$application->application_code}) has been submitted. No application payment is required.";
        }

        $redirect = redirect()
            ->route('careers.track', ['code' => $application->application_code, 'email' => $application->applicant_email])
            ->with('success', $successBanner)
            ->with('application_confirmed', [
                'code' => $application->application_code,
                'invoice_no' => $invoiceNo,
                'fee_paid' => (bool) $application->application_fee_paid,
                'fee_deferred' => false,
                'fee_amount' => (float) $application->application_fee_amount,
                'currency' => $application->application_fee_currency,
                'account_created' => (bool) ($accountInfo['created'] ?? false),
                'role' => $accountInfo['user']->role ?? null,
                'requires_otp' => (bool) ($accountInfo['user']->must_confirm_otp_on_first_login ?? false),
                'email_sent' => ! $emailFailed,
            ]);

        if ($emailFailed) {
            $redirect->with(
                'warning',
                "Your application and account are saved, but we couldn't deliver the email to {$application->applicant_email} right now (mail server unavailable). Please save your tracking code ({$application->application_code}) and contact support or use Forgot Password / Resend OTP once email delivery is restored."
            );
        }

        return $redirect;
    }

    /**
     * GET /careers/applications/{code}/receipt — Branded printable/PDF application fee receipt.
     */
    public function feeReceipt(Request $request, string $code): View
    {
        $app = JobApplication::query()->with(['jobPosting', 'feeTransaction'])->where('application_code', $code)->firstOrFail();

        $email = strtolower(trim((string) $request->query('email', '')));
        $user = auth()->user();
        $authorized = ($user && ($user->isAdmin() || $user->id === $app->user_id || $user->id === $app->auto_created_user_id))
            || ($email !== '' && hash_equals(strtolower($app->applicant_email), $email));
        abort_unless($authorized, 403, 'Please provide your applicant email or sign in to view this receipt.');

        return view('careers.fee-receipt', [
            'application' => $app,
            'brand' => BrandingConfig::site(),
            'settings' => JobApplicationSetting::forCurrentTenant(false),
        ]);
    }

    /**
     * POST /careers/applications/{code}/withdraw — Applicant self-service withdrawal.
     */
    public function withdraw(Request $request, string $code): RedirectResponse
    {
        $app = JobApplication::query()->where('application_code', $code)->firstOrFail();
        $email = strtolower(trim((string) $request->input('email', auth()->user()?->email ?? '')));
        abort_unless($email !== '' && hash_equals(strtolower($app->applicant_email), $email), 403);

        $app->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $app->appendTimeline('withdrawn', 'Application withdrawn by candidate.', $app->applicant_name);

        return back()->with('success', 'Your application has been withdrawn. No application fee is payable; historical payment records remain available in the receipt view.');
    }

    /**
     * GET/POST /careers/applications/{code}/offer — Branded Offer Letter & E-Signature.
     */
    public function viewOffer(Request $request, string $code): View
    {
        $app = JobApplication::query()->with('jobPosting')->where('application_code', $code)->firstOrFail();
        $email = strtolower(trim((string) $request->query('email', auth()->user()?->email ?? '')));
        $user = auth()->user();
        abort_unless(
            ($user && ($user->isAdmin() || $user->id === $app->user_id)) || ($email !== '' && hash_equals(strtolower($app->applicant_email), $email)),
            403
        );

        return view('careers.offer-letter', [
            'application' => $app,
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function signOffer(Request $request, string $code): RedirectResponse
    {
        $app = JobApplication::query()->where('application_code', $code)->firstOrFail();
        $data = $request->validate([
            'typed_signature' => 'required|string|min:2|max:120',
            'email' => 'required|email',
            'accept_offer' => 'accepted',
        ]);
        abort_unless(hash_equals(strtolower($app->applicant_email), strtolower($data['email'])), 403);

        $app->update([
            'offer_signed_at' => now(),
            'offer_signature_data' => strip_tags($data['typed_signature']).' (IP: '.$request->ip().')',
            'status' => 'hired',
            'employee_id_code' => $app->employee_id_code ?: ('EMP-'.date('Y').'-'.str_pad((string) $app->id, 4, '0', STR_PAD_LEFT)),
        ]);
        $app->appendTimeline('offer_signed', 'Offer letter electronically signed by '.$data['typed_signature'].'.', $app->applicant_name);

        return back()->with('success', 'Congratulations! Your offer letter has been signed and recorded.');
    }

    /**
     * Public Fee Transparency & FAQ pages + Wallet Terms & FAQ pages.
     */
    public function feePolicy(): View
    {
        return view('careers.fee-policy', [
            'settings' => JobApplicationSetting::forCurrentTenant(false),
            'agentSettings' => AgentPayoutSetting::forCurrentTenant(false),
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function feeFaq(): View
    {
        return view('careers.fee-faq', [
            'settings' => JobApplicationSetting::forCurrentTenant(false),
            'agentSettings' => AgentPayoutSetting::forCurrentTenant(false),
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function walletTerms(): View
    {
        return view('sales-agent.wallet-terms', [
            'agentSettings' => AgentPayoutSetting::forCurrentTenant(false),
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function walletFaq(): View
    {
        return view('sales-agent.wallet-faq', [
            'agentSettings' => AgentPayoutSetting::forCurrentTenant(false),
            'brand' => BrandingConfig::site(),
        ]);
    }
}
