<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\AgentPayoutSetting;
use App\Models\AgentWallet;
use App\Models\AgentWalletTransaction;
use App\Models\CareerCommTemplate;
use App\Models\JobApplication;
use App\Models\JobApplicationNote;
use App\Models\JobApplicationSetting;
use App\Models\JobPosting;
use App\Models\SalesAgentProfile;
use App\Services\AgentWalletService;
use App\Services\AiApplicationSortingService;
use App\Services\AiResumeParserService;
use App\Services\CareerFeeAndOnboardingService;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Parts 62, 63, 64, 65, 66 & 67 — Admin Settings Consoles for:
 * - Free employment applications, onboarding & AI parsing/sorting (/admin/settings/careers)
 * - Sales Agent Verification Gate & Payout Cycles (/admin/settings/agents)
 * - Sales Agent Wallets & Ledger Adjustments (/admin/settings/wallets)
 * - Enhanced Job Applications Detail, AI Sorting, Bulk Actions, Refunds, Interviews, Offers & GDPR
 * - 100 Polite Communication Templates — 50 Email + 25 SMS + 25 WhatsApp (/admin/careers/templates)
 */
class AdminPart10Controller extends Controller
{
    public function __construct(
        protected AiResumeParserService $resumeParser,
        protected AiApplicationSortingService $sorter,
        protected AgentWalletService $walletService,
        protected CareerFeeAndOnboardingService $feeService
    ) {}

    /* ==================== /admin/settings/careers ==================== */
    public function careerSettings(): View
    {
        $settings = JobApplicationSetting::forCurrentTenant(true);

        $totalApps = JobApplication::query()->count();
        $paidApps = JobApplication::query()->where('application_fee_paid', true)->count();
        $totalFeeRevenue = (float) JobApplication::query()->where('application_fee_paid', true)->whereNull('fee_refunded_at')->sum('application_fee_amount');
        $refundedSum = (float) JobApplication::query()->whereNotNull('fee_refunded_at')->sum('application_fee_amount');
        $avgAiScore = round((float) (JobApplication::query()->whereNotNull('ai_sort_score')->avg('ai_sort_score') ?? 0), 1);
        return view('admin.settings.careers', compact(
            'settings', 'totalApps', 'paidApps',
            'totalFeeRevenue', 'refundedSum', 'avgAiScore'
        ));
    }

    public function saveCareerSettings(Request $request): RedirectResponse
    {
        $settings = JobApplicationSetting::forCurrentTenant(true);
        $data = $request->validate([
            'application_status_default' => 'required|string|in:pending,under_review,reviewed,shortlisted',
            'invoice_prefix' => 'nullable|string|max:12',
            'ai_resume_model' => 'nullable|string|max:80',
            'ai_resume_token_limit' => 'nullable|integer|min:500|max:16000',
            'ai_sort_model' => 'nullable|string|max:80',
            'ai_sort_prompt' => 'nullable|string|max:8000',
            'shortlist_threshold_score' => 'required|integer|min:10|max:100',
            'maybe_threshold_score' => 'required|integer|min:0|max:95',
            'retention_years' => 'nullable|integer|min:1|max:20',
        ]);

        $oldFee = $settings->application_fee_amount;
        $settings->update([
            // Candidate applications remain free; preserve legacy columns without exposing fee controls.
            'application_fee_amount' => 0,
            'fee_required' => false,
            'fee_acknowledgment_required' => false,
            'fee_description_html' => '<p>Remitova never charges candidates to apply for employment.</p>',
            'fee_min_amount' => 0,
            'fee_max_amount' => 0,
            'gateway_fee_passed_to_applicant' => false,
            'gateway_fee_percent' => 0,
            'vat_percent' => 0,
            'fee_collected_at_step' => 0,
            'fee_cap_days' => 0,
            'prevent_duplicate_fee' => false,
            'waive_for_internal_referrals' => false,
            'fee_payment_gateways_json' => [],
            'auto_create_account_on_application' => $request->boolean('auto_create_account_on_application'),
            'auto_approve_sales_agent_after_verification' => $request->boolean('auto_approve_sales_agent_after_verification'),
            'require_otp_on_first_login' => $request->boolean('require_otp_on_first_login'),
            'application_status_default' => $data['application_status_default'],
            'invoice_prefix' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) (($data['invoice_prefix'] ?? null) ?: 'APP')) ?: 'APP'),
            'ai_resume_parsing_enabled' => $request->boolean('ai_resume_parsing_enabled'),
            'ai_resume_model' => ($data['ai_resume_model'] ?? null) ?: 'gpt-4o-mini',
            'ai_resume_token_limit' => $data['ai_resume_token_limit'] ?? 4000,
            'ai_redact_pii' => $request->boolean('ai_redact_pii'),
            'ai_sort_enabled' => $request->boolean('ai_sort_enabled'),
            'ai_sort_model' => ($data['ai_sort_model'] ?? null) ?: 'gpt-4o-mini',
            'ai_sort_prompt' => ($data['ai_sort_prompt'] ?? null) ?: JobApplicationSetting::DEFAULT_AI_SORT_PROMPT,
            'shortlist_threshold_score' => $data['shortlist_threshold_score'],
            'maybe_threshold_score' => min((int) $data['maybe_threshold_score'], (int) $data['shortlist_threshold_score'] - 1),
            'retention_years' => $data['retention_years'] ?? 7,
            'updated_by_admin_id' => auth()->id(),
        ]);

        // Keep obsolete per-job applicant-fee overrides cleared on every Careers settings save.
        JobPosting::withoutGlobalScopes()
            ->where('tenant_id', $settings->tenant_id)
            ->whereNotNull('application_fee_override')
            ->update(['application_fee_override' => null]);


        AdminAuditLog::recordChange('careers', 'job_application_settings', (string) $oldFee, "{$settings->application_fee_amount} {$settings->application_fee_currency}", 'updated');

        return back()->with('success', 'Career settings saved. Job applications are free; partner verification is configured separately.');
    }

    /* ==================== /admin/settings/agents ==================== */
    public function agentPayoutSettings(): View
    {
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $nextPayout = $settings->nextPayoutDate();
        $unverifiedCount = SalesAgentProfile::query()->where('verification_gate_status', '!=', 'verified')->count();
        $verifiedCount = SalesAgentProfile::query()->where('verification_gate_status', 'verified')->count();
        $pendingApprovalAgents = SalesAgentProfile::query()
            ->with('user')
            ->where('verification_gate_status', 'fee_paid')
            ->latest('verification_fee_paid_at')
            ->limit(25)
            ->get();
        $gatewaysCatalog = $this->feeService->enabledGateways(null, [
            'mpesa_stk', 'snapcashpay', 'airtel_money', 'mtn_momo', 'intasend',
            'paystack', 'flutterwave', 'payfast', 'orange_money', 'vodacom_mpesa',
            'tigo_pesa', 'fawry', 'telebirr', 'wave', 'ecocash', 'stripe', 'bank_transfer',
        ]);

        return view('admin.settings.agents', compact(
            'settings', 'nextPayout', 'unverifiedCount', 'verifiedCount', 'pendingApprovalAgents', 'gatewaysCatalog'
        ));
    }

    public function saveAgentPayoutSettings(Request $request): RedirectResponse
    {
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $data = $request->validate([
            'currency' => 'required|string|max:10',
            'verification_fee_amount' => 'required|numeric|min:0|max:1000000',
            'verification_fee_description_html' => 'nullable|string|max:12000',
            'verification_gateways' => 'nullable|array',
            'payout_cycle' => 'required|in:weekly,biweekly,monthly,custom',
            'payout_cycle_custom_days' => 'nullable|integer|min:1|max:180',
            'payout_day_of_week' => 'required|integer|min:0|max:6',
            'payout_day_of_month' => 'required|integer|min:1|max:28',
            'payout_time' => 'required|string|max:8',
            'payout_timezone' => 'required|string|max:60',
            'minimum_withdrawal_amount' => 'required|numeric|min:0|max:50000000',
            'maximum_withdrawal_amount' => 'nullable|numeric|min:0|max:50000000',
            'daily_withdrawal_limit' => 'nullable|numeric|min:0|max:50000000',
            'monthly_withdrawal_limit' => 'nullable|numeric|min:0|max:50000000',
            'withdrawal_processing_days' => 'required|integer|min:0|max:30',
            'withdrawal_fee_amount' => 'nullable|numeric|min:0|max:100000',
            'withdrawal_fee_percentage' => 'nullable|numeric|min:0|max:25',
            'min_commission_before_withdrawal' => 'nullable|numeric|min:0|max:50000000',
            'withholding_tax_percent' => 'required|numeric|min:0|max:40',
            'vat_percent' => 'nullable|numeric|min:0|max:30',
            'auto_payout_threshold' => 'nullable|numeric|min:0|max:50000000',
        ]);

        $settings->update([
            'currency' => strtoupper(trim($data['currency'])),
            'verification_fee_required' => $request->boolean('verification_fee_required'),
            'verification_fee_amount' => $data['verification_fee_amount'],
            'verification_fee_credit_to_wallet' => $request->boolean('verification_fee_credit_to_wallet'),
            'auto_approve_after_verification' => $request->boolean('auto_approve_after_verification'),
            'verification_fee_description_html' => ($data['verification_fee_description_html'] ?? null) ?: AgentPayoutSetting::DEFAULT_VERIFICATION_HTML,
            'verification_gateways_json' => array_values(array_filter((array) ($data['verification_gateways'] ?? []))),
            'payout_cycle' => $data['payout_cycle'],
            'payout_cycle_custom_days' => ($data['payout_cycle_custom_days'] ?? null) ?: null,
            'payout_day_of_week' => $data['payout_day_of_week'],
            'payout_day_of_month' => $data['payout_day_of_month'],
            'payout_time' => $data['payout_time'],
            'payout_timezone' => $data['payout_timezone'],
            'minimum_withdrawal_amount' => $data['minimum_withdrawal_amount'],
            'maximum_withdrawal_amount' => (($data['maximum_withdrawal_amount'] ?? '') !== '') ? $data['maximum_withdrawal_amount'] : null,
            'daily_withdrawal_limit' => (($data['daily_withdrawal_limit'] ?? '') !== '') ? $data['daily_withdrawal_limit'] : null,
            'monthly_withdrawal_limit' => (($data['monthly_withdrawal_limit'] ?? '') !== '') ? $data['monthly_withdrawal_limit'] : null,
            'withdrawal_processing_days' => $data['withdrawal_processing_days'],
            'withdrawal_fee_amount' => $data['withdrawal_fee_amount'] ?? 0,
            'withdrawal_fee_percentage' => $data['withdrawal_fee_percentage'] ?? 0,
            'min_commission_before_withdrawal' => (($data['min_commission_before_withdrawal'] ?? '') !== '') ? $data['min_commission_before_withdrawal'] : null,
            'withholding_tax_percent' => $data['withholding_tax_percent'],
            'vat_percent' => $data['vat_percent'] ?? 0,
            'require_2fa_for_withdrawal' => $request->boolean('require_2fa_for_withdrawal'),
            'require_kyc_for_withdrawal' => $request->boolean('require_kyc_for_withdrawal'),
            'auto_payout_enabled' => $request->boolean('auto_payout_enabled'),
            'auto_payout_threshold' => (($data['auto_payout_threshold'] ?? '') !== '') ? $data['auto_payout_threshold'] : null,
            'wallet_spend_enabled' => $request->boolean('wallet_spend_enabled'),
            'wallet_topup_enabled' => $request->boolean('wallet_topup_enabled'),
            'updated_by_admin_id' => auth()->id(),
        ]);


        AdminAuditLog::recordChange('agents', 'agent_payout_settings', null, "Fee: {$settings->verification_fee_amount} {$settings->currency}, Cycle: {$settings->payout_cycle}, Min: {$settings->minimum_withdrawal_amount} {$settings->currency}, WHT: {$settings->withholding_tax_percent}%", 'updated');

        return back()->with('success', 'Sales agent verification fee & payout cycle settings updated.');
    }

    public function approveAgentGate(SalesAgentProfile $agent): RedirectResponse
    {
        $agent->update([
            'verification_gate_status' => 'verified',
            'verification_approved_at' => now(),
            'kyc_status' => 'approved',
            'status' => 'active',
        ]);
        if ($agent->user?->email) {
            $this->feeService->sendPoliteEmail($agent->user->email, 'agent_verification_approved', [
                'name' => $agent->user->name,
                'agent_code' => $agent->agent_code,
                'referral_code' => $agent->referral_code,
            ]);
        }

        return back()->with('success', "Sales agent {$agent->agent_code} approved & unlocked.");
    }

    /* ==================== /admin/settings/wallets ==================== */
    public function walletsConsole(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $wallets = AgentWallet::query()
            ->with(['agent', 'user'])
            ->when($q !== '', function ($query) use ($q) {
                $query->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                    ->orWhereHas('agent', fn ($a) => $a->where('agent_code', 'like', "%{$q}%"));
            })
            ->orderByDesc('balance')
            ->paginate(20)
            ->withQueryString();

        $totalBalance = (float) AgentWallet::query()->sum('balance');
        $totalCredited = (float) AgentWallet::query()->sum('lifetime_credited');
        $totalWithdrawn = (float) AgentWallet::query()->sum('lifetime_withdrawn');
        $recentTxs = AgentWalletTransaction::query()->with(['agent.user'])->latest('id')->limit(30)->get();
        $settings = AgentPayoutSetting::forCurrentTenant(true);

        return view('admin.settings.wallets', compact('wallets', 'totalBalance', 'totalCredited', 'totalWithdrawn', 'recentTxs', 'settings', 'q'));
    }

    public function adjustWallet(Request $request, AgentWallet $wallet): RedirectResponse
    {
        $data = $request->validate([
            'direction' => 'required|in:credit,debit',
            'amount' => 'required|numeric|min:0.01|max:5000000',
            'reason' => 'required|string|max:240',
        ]);

        try {
            if ($data['direction'] === 'credit') {
                $this->walletService->credit($wallet->agent, (float) $data['amount'], 'adjustment', $data['reason'], 'admin_adjustment', (string) auth()->id(), 'admin:'.auth()->id());
            } else {
                $this->walletService->debit($wallet->agent, (float) $data['amount'], 'adjustment', $data['reason'], 'admin_adjustment', (string) auth()->id(), 'admin:'.auth()->id());
            }
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AdminAuditLog::recordChange('wallets', "agent_wallet.{$wallet->id}", null, "{$data['direction']} {$data['amount']} {$wallet->currency}: {$data['reason']}", 'adjusted');

        return back()->with('success', 'Wallet balance adjusted and recorded in immutable ledger.');
    }

    public function toggleWalletFreeze(Request $request, AgentWallet $wallet): RedirectResponse
    {
        $newStatus = $wallet->status === 'frozen' ? 'active' : 'frozen';
        $wallet->update([
            'status' => $newStatus,
            'status_reason' => trim((string) $request->input('reason', '')) ?: ($newStatus === 'frozen' ? 'Temporarily frozen by admin' : 'Re-activated by admin'),
        ]);
        AdminAuditLog::recordChange('wallets', "agent_wallet.{$wallet->id}", null, (string) $wallet->status_reason, $newStatus);

        return back()->with('success', "Wallet #{$wallet->id} status updated to {$newStatus}.");
    }

    public function reverseWalletTx(Request $request, AgentWalletTransaction $tx): RedirectResponse
    {
        $reason = trim((string) $request->input('reason', 'Admin ledger reversal'));
        try {
            $this->walletService->reverseTransaction($tx, (int) auth()->id(), $reason);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Transaction #{$tx->id} reversed.");
    }

    /* ==================== Enhanced Admin Job Applications + AI Sorting ==================== */
    public function showApplication(JobApplication $application): View
    {
        $application->load(['jobPosting', 'user', 'autoCreatedUser', 'feeTransaction', 'referringAgent.user', 'timelineNotes']);

        return view('admin.careers.application-show', [
            'application' => $application,
            'settings' => JobApplicationSetting::forCurrentTenant(false),
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function aiSortApplication(JobApplication $application): RedirectResponse
    {
        $res = $this->sorter->scoreApplication($application);

        return back()->with('success', "AI scored {$application->application_code}: {$res['score']}/100 — Recommendation: ".strtoupper($res['recommendation']).'.');
    }

    public function reparseResume(JobApplication $application): RedirectResponse
    {
        $parsed = $this->resumeParser->parseApplication($application, true);
        $conf = (int) data_get($parsed, 'metrics.confidence_score', 0);

        return back()->with('success', "Resume re-parsed (confidence {$conf}%, skills found: ".count((array) ($parsed['skills'] ?? [])).').');
    }

    public function bulkAiSort(Request $request): RedirectResponse
    {
        $ids = array_filter(array_map('intval', (array) $request->input('application_ids', [])));
        $query = JobApplication::query()->whereNull('archived_at');
        if (! empty($ids)) {
            $query->whereIn('id', $ids);
        } else {
            $query->whereNull('ai_sort_score')->limit(50);
        }

        $action = (string) $request->input('bulk_action', 'ai_sort');
        $apps = $query->get();
        $count = 0;

        foreach ($apps as $app) {
            if ($action === 'shortlist') {
                $app->update(['status' => 'shortlisted']);
                $app->appendTimeline('shortlisted', 'Bulk shortlisted by admin.');
            } elseif ($action === 'reject') {
                $app->update(['status' => 'rejected', 'rejection_reason' => 'Bulk review — did not advance.']);
                $app->appendTimeline('rejected', 'Bulk politely declined by admin.');
                $this->feeService->sendPoliteEmail($app->applicant_email, 'application_rejected', [
                    'name' => $app->applicant_name,
                    'job_title' => $app->jobPosting?->title ?? 'Role',
                    'application_code' => $app->application_code,
                ]);
            } elseif ($action === 'archive') {
                $app->update(['archived_at' => now()]);
            } else {
                $this->sorter->scoreApplication($app);
            }
            $count++;
        }

        return back()->with('success', "Bulk action ({$action}) completed for {$count} application(s).");
    }

    public function overrideAiRecommendation(Request $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'ai_sort_recommendation' => 'nullable|in:shortlist,maybe,reject',
            'ai_sort_feedback' => 'nullable|in:up,down',
            'status' => 'nullable|in:pending,under_review,reviewed,shortlisted,interviewed,offered,hired,rejected',
            'note' => 'nullable|string|max:2000',
        ]);

        $upd = array_filter([
            'ai_sort_recommendation' => $data['ai_sort_recommendation'] ?? null,
            'ai_sort_feedback' => $data['ai_sort_feedback'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($v) => $v !== null);

        if (! empty($upd)) {
            $application->update($upd);
            $application->appendTimeline('admin_review', 'Updated fields: '.implode(', ', array_keys($upd)));
        }
        if (! empty($data['note'])) {
            JobApplicationNote::query()->create([
                'application_id' => $application->id,
                'admin_id' => auth()->id(),
                'note' => strip_tags($data['note']),
            ]);
            $application->appendTimeline('note_added', mb_substr(strip_tags($data['note']), 0, 140));
        }

        return back()->with('success', 'Application review & AI feedback saved.');
    }

    public function scheduleInterview(Request $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'interview_at' => 'required|date',
            'interview_location' => 'nullable|string|max:220',
            'interview_link' => 'nullable|url|max:255',
            'feedback_score' => 'nullable|integer|min:1|max:5',
            'feedback_notes' => 'nullable|string|max:2000',
        ]);

        $fb = $application->interview_feedback_json ?? [];
        if (! empty($data['feedback_notes']) || ! empty($data['feedback_score'])) {
            $fb[] = [
                'at' => now()->toIso8601String(),
                'by' => auth()->user()?->name,
                'score' => $data['feedback_score'] ?? null,
                'notes' => strip_tags((string) ($data['feedback_notes'] ?? '')),
            ];
        }

        $application->update([
            'status' => 'interviewed',
            'interview_at' => $data['interview_at'],
            'interview_location' => $data['interview_location'] ?? null,
            'interview_link' => $data['interview_link'] ?? null,
            'interview_feedback_json' => $fb,
        ]);
        $application->appendTimeline('interview_scheduled', 'Scheduled for '.$data['interview_at']);

        $this->feeService->sendPoliteEmail($application->applicant_email, 'interview_invitation', [
            'name' => $application->applicant_name,
            'job_title' => $application->jobPosting?->title ?? 'Role',
            'interview_date' => $data['interview_at'],
            'interview_location' => ($data['interview_location'] ?? '') ?: (($data['interview_link'] ?? '') ?: 'To be confirmed'),
        ]);

        return back()->with('success', 'Interview scheduled & polite invitation email sent.');
    }

    public function sendOfferLetter(Request $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'offer_salary_kes' => 'required|numeric|min:0',
            'offer_letter_html' => 'nullable|string|max:20000',
        ]);

        $brand = BrandingConfig::site();
        $cur = $application->application_fee_currency ?: ($brand['currency_code'] ?? 'KES');
        $html = trim((string) ($data['offer_letter_html'] ?? '')) ?: (
            '<p>Dear <strong>'.e($application->applicant_name).'</strong>,</p>'
            .'<p>We are delighted to extend this formal offer for the position of <strong>'.e($application->jobPosting?->title ?? 'Team Member').'</strong> at <strong>'.e($brand['trade_name']).'</strong>.</p>'
            .'<p>Proposed monthly compensation / target package: <strong>'.e($cur).' '.number_format((float) $data['offer_salary_kes'], 2).'</strong>.</p>'
            .'<p>Please review and electronically sign below to confirm your acceptance.</p>'
        );

        $application->update([
            'status' => 'offered',
            'offer_salary_kes' => $data['offer_salary_kes'],
            'offer_letter_html' => $html,
        ]);
        $application->appendTimeline('offer_sent', "Offer letter issued ({$cur} ".number_format((float) $data['offer_salary_kes'], 2).').');

        $this->feeService->sendPoliteEmail($application->applicant_email, 'offer_letter_sent', [
            'name' => $application->applicant_name,
            'job_title' => $application->jobPosting?->title ?? 'Role',
            'offer_url' => route('careers.offer.view', ['code' => $application->application_code, 'email' => $application->applicant_email]),
        ]);

        return back()->with('success', 'Offer letter generated & dispatched for e-signature.');
    }

    public function refundApplicationFee(Request $request, JobApplication $application): RedirectResponse
    {
        if (! $application->application_fee_paid || $application->fee_refunded_at) {
            return back()->with('error', 'No refundable paid application fee found on this record.');
        }

        $reason = trim((string) $request->input('reason', 'Admin goodwill / duplicate refund'));
        $application->update([
            'fee_refunded_at' => now(),
            'fee_dispute_status' => 'refunded',
        ]);
        if ($application->feeTransaction) {
            $application->feeTransaction->update([
                'status' => 'refunded',
                'refunded_amount' => $application->application_fee_amount,
                'refunded_at' => now(),
            ]);
        }
        $application->appendTimeline('fee_refunded', "Fee {$application->application_fee_currency} {$application->application_fee_amount} refunded: {$reason}");
        AdminAuditLog::recordChange('careers', "application.{$application->id}.fee", 'paid', 'refunded: '.$reason, 'refunded');

        return back()->with('success', 'Application fee marked refunded and audit-logged.');
    }

    public function gdprExport(JobApplication $application): JsonResponse
    {
        return response()->json([
            'exported_at' => now()->toIso8601String(),
            'application_code' => $application->application_code,
            'applicant' => [
                'name' => $application->applicant_name,
                'email' => $application->applicant_email,
                'phone' => $application->applicant_phone,
                'county' => $application->applicant_county,
                'country' => $application->applicant_country,
            ],
            'job' => $application->jobPosting?->only(['title', 'department', 'slug']),
            'status' => $application->status,
            'applied_at' => $application->applied_at,
            'fee' => [
                'paid' => $application->application_fee_paid,
                'amount' => $application->application_fee_amount,
                'currency' => $application->application_fee_currency,
                'invoice_no' => $application->application_fee_invoice_no,
                'gateway' => $application->application_fee_gateway,
            ],
            'resume_parsed' => $application->resume_parsed_json,
            'ai_sort' => [
                'score' => $application->ai_sort_score,
                'recommendation' => $application->ai_sort_recommendation,
                'summary' => $application->ai_sort_summary,
            ],
            'timeline' => $application->timeline_json,
        ]);
    }

    public function gdprDelete(JobApplication $application): RedirectResponse
    {
        if ($application->resume_path && is_file(storage_path('app/'.$application->resume_path))) {
            @File::delete(storage_path('app/'.$application->resume_path));
        }
        $code = $application->application_code;
        $application->delete();
        AdminAuditLog::recordChange('careers', "application.{$code}", 'present', 'erased', 'gdpr_deleted');

        return redirect()->route('admin.careers.applications')->with('success', "Application {$code} and uploaded resume permanently erased (GDPR/KDPA).");
    }

    public function exportApplicationsCsv(): StreamedResponse
    {
        $rows = JobApplication::query()->with('jobPosting')->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Job', 'Name', 'Email', 'Phone', 'Region', 'Status', 'Fee Paid', 'Fee Amount', 'Currency', 'AI Score', 'AI Recommendation', 'Applied At']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->application_code,
                    $r->jobPosting?->title,
                    $r->applicant_name,
                    $r->applicant_email,
                    $r->applicant_phone,
                    $r->applicant_county,
                    $r->status,
                    $r->application_fee_paid ? 'Yes' : 'No',
                    $r->application_fee_amount,
                    $r->application_fee_currency,
                    $r->ai_sort_score,
                    $r->ai_sort_recommendation,
                    $r->applied_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'job-applications-'.date('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ==================== /admin/careers/templates (50 Email + 25 SMS + 25 WhatsApp) ==================== */
    public function templates(Request $request): View
    {
        $channel = in_array($request->query('channel'), ['email', 'sms', 'whatsapp'], true)
            ? (string) $request->query('channel')
            : 'email';
        $q = trim((string) $request->query('q', ''));

        $counts = [
            'email' => CareerCommTemplate::query()->where('channel', 'email')->count(),
            'sms' => CareerCommTemplate::query()->where('channel', 'sms')->count(),
            'whatsapp' => CareerCommTemplate::query()->where('channel', 'whatsapp')->count(),
        ];

        $templates = CareerCommTemplate::query()
            ->where('channel', $channel)
            ->when($q !== '', fn ($qry) => $qry->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")->orWhere('template_key', 'like', "%{$q}%")->orWhere('category', 'like', "%{$q}%")))
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $editing = $request->query('edit')
            ? CareerCommTemplate::query()->find((int) $request->query('edit'))
            : $templates->first();

        return view('admin.careers.templates', compact('channel', 'counts', 'templates', 'editing', 'q'));
    }

    public function saveTemplate(Request $request, CareerCommTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:140',
            'subject' => 'nullable|string|max:220',
            'body' => 'required|string|max:25000',
            'is_active' => 'nullable',
        ]);

        $template->update([
            'name' => strip_tags($data['name']),
            'subject' => $data['subject'] !== null ? strip_tags($data['subject']) : null,
            'body' => $data['body'],
            'is_active' => $request->boolean('is_active'),
            'updated_by_admin_id' => auth()->id(),
        ]);

        return back()->with('success', "Template '{$template->name}' saved.");
    }
}
