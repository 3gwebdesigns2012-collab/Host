<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AgentPayoutSetting;
use App\Models\CareerCommTemplate;
use App\Models\JobApplication;
use App\Models\JobApplicationSetting;
use App\Models\JobPosting;
use App\Models\SalesAgentProfile;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BrandingConfig;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Careers account onboarding, separate referral-partner verification deposits, wallet credit, and communications.
 */
class CareerFeeAndOnboardingService
{
    public bool $smtpTransportFailedInRequest = false;

    public ?string $lastEmailError = null;

    public function __construct(
        protected AgentWalletService $walletService,
        protected SalesAgentService $salesAgentService
    ) {}

    /**
     * Calculate exact fee breakdown for an applicant applying to a job.
     *
     * @return array<string, mixed>
     */
    public function calculateApplicationFee(
        JobPosting $job,
        ?string $waiverCode = null,
        ?string $applicantEmail = null,
        ?string $referralCode = null
    ): array {
        $settings = JobApplicationSetting::forCurrentTenant(false);
        $currency = strtoupper((string) ($settings?->application_fee_currency ?: (function_exists('tenant_currency') ? tenant_currency() : 'KES')));

        // Employment applications are free across all tenants and roles. Ignore historical
        // tenant-level fee settings, per-job overrides and waiver codes; retain their database
        // columns only for old records and backwards-compatible receipt rendering.
        return $this->withDisplayCurrency([
            'fee_required' => false,
            'currency' => $currency,
            'base_fee' => 0.0,
            'discount' => 0.0,
            'gateway_fee' => 0.0,
            'vat' => 0.0,
            'total_payable' => 0.0,
            'waiver_reason' => 'No application fee is charged for this position.',
            'waiver_model' => null,
            'already_covered' => false,
            'refundable' => false,
            'gateways' => [],
        ]);
    }

    protected function withDisplayCurrency(array $fee): array
    {
        $srcCurrency = strtoupper((string) ($fee['currency'] ?? 'KES'));
        $targetCurrency = \App\Models\Currency::activeCode();
        $probe = \App\Models\Currency::convert(max(1.0, (float) ($fee['base_fee'] ?? 0)), $srcCurrency, $targetCurrency);
        $dispCurrency = $probe['currency'];
        $rate = (float) $probe['rate'];
        $isConverted = $dispCurrency !== $srcCurrency;

        $fee['display_currency'] = $dispCurrency;
        $fee['display_base_fee'] = $isConverted ? round((float) $fee['base_fee'] * $rate, 2) : round((float) $fee['base_fee'], 2);
        $fee['display_discount'] = $isConverted ? round((float) $fee['discount'] * $rate, 2) : round((float) $fee['discount'], 2);
        $fee['display_gateway_fee'] = $isConverted ? round((float) $fee['gateway_fee'] * $rate, 2) : round((float) $fee['gateway_fee'], 2);
        $fee['display_vat'] = $isConverted ? round((float) $fee['vat'] * $rate, 2) : round((float) $fee['vat'], 2);
        $fee['display_total_payable'] = $isConverted ? round((float) $fee['total_payable'] * $rate, 2) : round((float) $fee['total_payable'], 2);
        $fee['is_converted'] = $isConverted;

        return $fee;
    }

    /**
     * Resolve the configured referral-partner verification deposit; employment applicant accounts are fee-free.
     *
     * @return array{required:bool,amount:float,base_amount:float,currency:string,credit_to_wallet:bool,auto_approve:bool,source:string}
     */
    public function resolveVerificationFee(?SalesAgentProfile $agent = null, ?User $user = null): array
    {
        $user = $user ?: $agent?->user;
        $tenantDefaultCur = strtoupper((string) ((function_exists('tenant') ? tenant()?->default_currency : null) ?: 'KES'));

        if ($agent === null && $user !== null && $user->role !== 'sales_agent') {
            return [
                'required' => false,
                'amount' => 0.0,
                'base_amount' => 0.0,
                'currency' => $tenantDefaultCur,
                'credit_to_wallet' => false,
                'auto_approve' => false,
                'source' => 'employment_applications_free',
            ];
        }

        $agentSettings = AgentPayoutSetting::forCurrentTenant(false);
        if ($agentSettings === null) {
            return [
                'required' => false,
                'amount' => 0.0,
                'base_amount' => 0.0,
                'currency' => $tenantDefaultCur,
                'credit_to_wallet' => true,
                'auto_approve' => true,
                'source' => 'no_partner_deposit_configured',
            ];
        }

        $amount = round((float) $agentSettings->verification_fee_amount, 2);
        $required = (bool) $agentSettings->verification_fee_required && $amount > 0;

        return [
            'required' => $required,
            'amount' => $required ? $amount : 0.0,
            'base_amount' => $amount,
            'currency' => strtoupper((string) ($agentSettings->currency ?: $tenantDefaultCur)),
            'credit_to_wallet' => (bool) $agentSettings->verification_fee_credit_to_wallet,
            'auto_approve' => (bool) $agentSettings->auto_approve_after_verification,
            'source' => 'agent_payout_settings',
        ];
    }

    /**
     * Resolve whether a referral partner must visit the verification window.
     */
    public function pendingVerificationRedirectUrl(?User $user): ?string
    {
        if (! $user || $user->isAdmin()) {
            return null;
        }

        if ($user->role === 'sales_agent' && \Illuminate\Support\Facades\Schema::hasTable('sales_agent_profiles')) {
            $profile = SalesAgentProfile::query()->where('user_id', $user->id)->first();
            if ($profile && ! $profile->isGateVerified()) {
                $fee = $this->resolveVerificationFee($profile, $user);
                if ($fee['required'] && $fee['amount'] > 0) {
                    return route('sales-agent.verify');
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Return strictly ADMIN-ACTIVATED payment gateways from the system (`payment_gateways.is_active = true`).
     * Never exposes deactivated payment methods on any public/portal page.
     *
     * @return array<int, array{key:string,label:string,type:string}>
     */
    public function enabledGateways(?JobApplicationSetting $settings = null, ?array $overrideKeys = null, ?string $currency = null): array
    {
        $gwManager = app(\App\Services\Payments\PaymentGatewayManager::class);

        if ($gwManager->hasConfiguredGateways()) {
            $active = $gwManager->activeGateways($currency);
            if ($active->isEmpty()) {
                return [];
            }

            $out = [];
            foreach ($active as $gw) {
                $slug = (string) $gw->slug;
                $type = match ($slug) {
                    'paystack', 'stripe', 'flutterwave', 'payfast' => 'card',
                    'bank_transfer' => 'bank',
                    default => 'mobile_money',
                };
                $out[] = [
                    'key' => $slug,
                    'label' => (string) $gw->name,
                    'type' => $type,
                ];
            }

            return $out;
        }

        // Only in unseeded unit tests (0 rows in payment_gateways) return minimal safe catalog
        if (! app()->runningUnitTests()) {
            return [];
        }

        $catalog = [
            'mpesa' => ['key' => 'mpesa', 'label' => 'M-Pesa STK Push', 'type' => 'mobile_money'],
            'mpesa_stk' => ['key' => 'mpesa_stk', 'label' => 'M-Pesa STK Push', 'type' => 'mobile_money'],
            'snapcashpay' => ['key' => 'snapcashpay', 'label' => 'SnapCashPay (Mobile Money)', 'type' => 'mobile_money'],
            'intasend' => ['key' => 'intasend', 'label' => 'IntaSend (M-Pesa / Card)', 'type' => 'mobile_money'],
            'paystack' => ['key' => 'paystack', 'label' => 'Paystack (Card / Mobile)', 'type' => 'card'],
        ];

        $keys = $overrideKeys ?? ($settings?->fee_payment_gateways_json ?: ['mpesa']);
        $out = [];
        foreach ((array) $keys as $k) {
            $k = (string) $k;
            if (isset($catalog[$k])) {
                $out[] = $catalog[$k];
            }
        }

        return $out;
    }

    /**
     * Auto-create user account on application submission with first-login OTP flag when configured.
     *
     * @return array{user:User,temp_password:?string,otp_code:?string,created:bool}
     */
    public function ensureApplicantAccount(JobApplication $application, JobPosting $job, ?JobApplicationSetting $settings = null): array
    {
        $email = strtolower(trim($application->applicant_email));
        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            if ($job->target_user_type === 'sales_agent' && $existing->role === 'sales_agent' && Schema::hasTable('sales_agent_profiles')) {
                try {
                    $profile = $this->salesAgentService->provisionAgentProfile($existing);
                    if (Schema::hasTable('agent_wallets')) {
                        $this->walletService->getOrCreateWallet($profile);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Existing applicant agent profile/wallet ensure failed', [
                        'user_id' => $existing->id,
                        'application_id' => $application->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            $application->update([
                'user_id' => $existing->id,
                'auto_created_user_id' => $existing->id,
            ]);

            return ['user' => $existing, 'temp_password' => null, 'otp_code' => null, 'created' => false, 'email_sent' => true];
        }

        $role = match ($job->target_user_type) {
            'sales_agent' => 'sales_agent',
            'support', 'support_staff' => 'support_staff',
            'dealer', 'organization' => 'organization',
            'mechanic', 'technical_specialist', 'technology-specialist' => 'technical_specialist',
            'valuer', 'technology_assessor', 'technology-assessor' => 'technology_assessor',
            'insurance_agent', 'solutions_partner', 'solutions-partner' => 'solutions_partner',
            default => 'user',
        };

        $tempPassword = Str::password(12, true, true, true, false);
        $requireOtp = $settings !== null ? (bool) $settings->require_otp_on_first_login : true;
        $otpCode = $requireOtp ? str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT) : null;

        $user = User::query()->create([
            'tenant_id' => $application->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
            'name' => mb_substr(trim((string) $application->applicant_name), 0, 120),
            'email' => $email,
            'phone' => mb_substr(trim((string) ($application->applicant_phone ?? '')), 0, 32),
            'county' => mb_substr(trim((string) ($application->applicant_county ?? '')), 0, 80) ?: (string) config('kenya.default_county', 'Nairobi'),
            'role' => $role,
            'password' => Hash::make($tempPassword),
            'is_verified' => true,
            'otp_verified_at' => now(),
            'email_verified_at' => now(),
            'must_change_password' => true,
            'must_confirm_otp_on_first_login' => $requireOtp,
            'first_login_otp_code' => $otpCode,
            'first_login_otp_expires_at' => $requireOtp ? now()->addHours(24) : null,
            'profile_completion_status' => 'pending_first_login',
            'referred_by_agent_id' => $application->referred_by_agent_id,
        ]);

        // Link application immediately so the account is always attached even if a later step logs a warning
        $application->update([
            'user_id' => $user->id,
            'auto_created_user_id' => $user->id,
        ]);

        if ($role === 'sales_agent' && Schema::hasTable('sales_agent_profiles')) {
            try {
                $profile = $this->salesAgentService->provisionAgentProfile($user);
                if (Schema::hasColumn('sales_agent_profiles', 'verification_gate_status')) {
                    $profile->update(['verification_gate_status' => 'unverified']);
                }
                if (Schema::hasTable('agent_wallets')) {
                    $this->walletService->getOrCreateWallet($profile);
                }
            } catch (\Throwable $e) {
                Log::error('Sales agent profile/wallet provisioning failed after user creation', [
                    'user_id' => $user->id,
                    'application_id' => $application->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Send polite welcome / credentials email using tenant template (with full HTML fallback).
        // Never fails the HTTP request if SMTP is misconfigured or unreachable.
        $emailSent = false;
        try {
            $brand = BrandingConfig::site();
            $loginUrl = route('login');
            $fallbackSubject = "Your {$brand['trade_name']} Account & Login Credentials ({$application->application_code})";
            $fallbackBody = '<p>Hello <strong>'.e($user->name).'</strong>,</p>'
                .'<p>Thank you for applying for <strong>'.e($job->title).'</strong> (Ref: <code>'.e($application->application_code).'</code>). Your portal account has been created automatically!</p>'
                .'<ul>'
                .'<li><strong>Login Page:</strong> <a href="'.e($loginUrl).'">'.e($loginUrl).'</a></li>'
                .'<li><strong>Email:</strong> '.e($user->email).'</li>'
                .'<li><strong>Temporary Password:</strong> <code>'.e($tempPassword).'</code></li>'
                .($otpCode ? '<li><strong>6-Digit First-Login OTP:</strong> <code><strong>'.e($otpCode).'</strong></code> (valid 24 hours)</li>' : '')
                .'</ul>'
                .'<p><strong>Next Steps:</strong> Sign in with the credentials above'
                .($otpCode ? ', enter your 6-digit OTP code' : '')
                .', set your personal password, complete your quick account verification'
                .($role === 'sales_agent' ? ' (your verification deposit is <strong>redeposited 100% into your wallet immediately</strong>)' : '')
                .', update your profile, and start working!</p>';

            $emailSent = $this->sendPoliteEmail($email, 'account_created_after_application', [
                'name' => $user->name,
                'email' => $user->email,
                'job_title' => $job->title,
                'application_code' => $application->application_code,
                'temp_password' => $tempPassword,
                'otp_code' => $otpCode ?: 'N/A',
                'login_url' => $loginUrl,
            ], $fallbackSubject, $fallbackBody);
        } catch (\Throwable $e) {
            Log::warning('Applicant credentials email failed', [
                'user_id' => $user->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'user' => $user,
            'temp_password' => $tempPassword,
            'otp_code' => $otpCode,
            'created' => true,
            'email_sent' => $emailSent,
        ];
    }

    /**
     * Part 64 — Complete Sales Agent refundable verification deposit & IMMEDIATELY redeposit into wallet.
     * Strictly charges the exact database-configured amount saved by the admin.
     *
     * @return array{transaction:Transaction,wallet_tx:?\App\Models\AgentWalletTransaction,auto_approved:bool,amount:float,currency:string}
     */
    public function completeSalesAgentVerificationPayment(
        SalesAgentProfile $agent,
        string $gateway,
        string $payerPhone,
        ?string $gatewayRef = null
    ): array {
        $resolved = $this->resolveVerificationFee($agent, $agent->user);
        $amount = round((float) $resolved['amount'], 2);
        $currency = $resolved['currency'] ?: 'KES';
        $user = $agent->user;

        $ref = 'AGVER-'.strtoupper(Str::random(10));
        $tx = Transaction::query()->create([
            'tenant_id' => $agent->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
            'user_id' => $agent->user_id,
            'gateway' => $gateway,
            'purpose' => 'sales_agent_verification_fee',
            'fee_type' => 'sales_agent_verification_fee',
            'amount' => $amount,
            'currency' => $currency,
            'reference' => $ref,
            'gateway_reference' => $gatewayRef ?: ('VER-'.strtoupper(Str::random(8))),
            'status' => 'success',
            'payer_phone' => $payerPhone,
            'payer_email' => $user?->email,
            'payer_name' => $user?->name,
            'paid_at' => now(),
            'metadata_json' => [
                'agent_id' => $agent->id,
                'agent_code' => $agent->agent_code,
                'credited_to_wallet' => (bool) $resolved['credit_to_wallet'],
                'fee_source' => $resolved['source'],
            ],
            'fee_context_json' => [
                'type' => 'sales_agent_verification_fee',
                'refundable_deposit' => true,
                'credit_to_wallet_immediately' => (bool) $resolved['credit_to_wallet'],
            ],
        ]);

        return $this->fulfillSalesAgentVerificationTransaction($tx);
    }

    /**
     * Idempotently verify a referral partner and redeposit the configured verification deposit
     * into their platform wallet. Employment application records remain separate and fee-free.
     * Invoked automatically by PaymentGatewayManager::markPaid() on gateway callback / webhook / poll!
     *
     * @return array{transaction:Transaction,wallet_tx:?\App\Models\AgentWalletTransaction,auto_approved:bool,amount:float,currency:string}
     */
    public function fulfillSalesAgentVerificationTransaction(Transaction $tx): array
    {
        $meta = (array) ($tx->metadata_json ?? []);
        $agent = ! empty($meta['agent_id'])
            ? SalesAgentProfile::query()->find((int) $meta['agent_id'])
            : ($tx->user_id ? SalesAgentProfile::query()->where('user_id', $tx->user_id)->first() : null);

        if (! $agent && $tx->user_id) {
            $u = User::query()->find($tx->user_id);
            if ($u) {
                $agent = $this->salesAgentService->provisionAgentProfile($u);
            }
        }

        $amount = round((float) $tx->amount, 2);
        $currency = strtoupper((string) ($tx->currency ?: 'KES'));
        $agentSettings = AgentPayoutSetting::forCurrentTenant(false);
        $creditToWallet = array_key_exists('credited_to_wallet', $meta)
            ? (bool) $meta['credited_to_wallet']
            : ($agentSettings !== null ? (bool) $agentSettings->verification_fee_credit_to_wallet : true);
        $autoApprove = $agentSettings !== null
            ? (bool) $agentSettings->auto_approve_after_verification
            : true;

        $walletTx = null;
        if ($agent) {
            $agent = $agent->fresh();
            // Strictly idempotent wallet credit — never double-credit on duplicate webhook/poll!
            $existingCredit = \App\Models\AgentWalletTransaction::query()
                ->where('reference_type', 'transaction')
                ->where('reference_id', (string) $tx->id)
                ->first();

            if ($existingCredit) {
                $walletTx = $existingCredit;
            } elseif ($creditToWallet && $amount > 0) {
                $walletTx = $this->walletService->credit(
                    $agent,
                    $amount,
                    'verification_credit',
                    "Verification / application fee redeposited ({$tx->reference} via {$tx->gateway})",
                    'transaction',
                    (string) $tx->id,
                    'system'
                );
            }

            $agent->update([
                'verification_fee_paid' => true,
                'verification_fee_amount' => $amount,
                'verification_fee_currency' => $currency,
                'verification_fee_paid_at' => $agent->verification_fee_paid_at ?? now(),
                'verification_fee_transaction_id' => $tx->id,
                'verification_fee_gateway' => $tx->gateway,
                'verification_fee_acknowledged_at' => $agent->verification_fee_acknowledged_at ?? now(),
                'verification_gate_status' => $autoApprove ? 'verified' : 'fee_paid',
                'verification_approved_at' => $autoApprove ? ($agent->verification_approved_at ?? now()) : null,
                'kyc_status' => $autoApprove ? 'approved' : ($agent->kyc_status === 'not_submitted' ? 'pending' : $agent->kyc_status),
                'status' => 'active',
            ]);
        }

        $user = $agent?->user ?? ($tx->user_id ? User::query()->find($tx->user_id) : null);
        if ($user && empty($meta['verification_email_sent_at'])) {
            $user->forceFill(['profile_completion_status' => 'verified_ready'])->save();
            if ($user->email && $agent) {
                $walletBal = $walletTx ? (float) $walletTx->balance_after : (float) ($this->walletService->getOrCreateWallet($agent)->balance);
                $this->sendPoliteEmail($user->email, $autoApprove ? 'agent_verification_approved' : 'agent_verification_fee_paid', [
                    'name' => $user->name,
                    'agent_code' => $agent->agent_code,
                    'amount' => number_format($amount, 2),
                    'currency' => $currency,
                    'reference' => $tx->reference,
                    'wallet_balance' => number_format($walletBal, 2),
                    'min_withdrawal' => number_format((float) ($agentSettings?->minimum_withdrawal_amount ?? 0), 2),
                    'referral_code' => $agent->referral_code,
                ]);
            }
            $meta['verification_email_sent_at'] = now()->toIso8601String();
            $meta['fulfilled_at'] = now()->toIso8601String();
            $tx->update(['metadata_json' => $meta]);
        }

        return [
            'transaction' => $tx->fresh(),
            'wallet_tx' => $walletTx,
            'auto_approved' => $autoApprove,
            'amount' => $amount,
            'currency' => $currency,
        ];
    }

    /**
     * Legacy callback compatibility only: employment applications are free, so a historical
     * job_application_fee transaction must never change an application or applicant account.
     */
    public function fulfillDeferredJobApplicationTransaction(Transaction $tx): void
    {
        // Intentionally no-op. PaymentGatewayManager records the legacy transaction as fulfilled.
    }

    /**
     * Dispatch a polite HTML email using a tenant CareerCommTemplate.
     * Always fails gracefully (logs a warning and returns false) so SMTP outages never cause HTTP 500.
     */
    public function sendPoliteEmail(string $toEmail, string $templateKey, array $vars = [], ?string $fallbackSubject = null, ?string $fallbackBody = null): bool
    {
        $this->lastEmailError = null;
        if (! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Fast-skip if SMTP transport already failed in this same request to avoid doubling socket waits
        if ($this->smtpTransportFailedInRequest && config('mail.default') === 'smtp') {
            Log::info('Skipping secondary career email after earlier SMTP failure in same request', [
                'template' => $templateKey,
                'to' => $toEmail,
            ]);

            return false;
        }

        // Fast-skip unconfigured SMTP host rather than attempting a blocking socket connection
        if (config('mail.default') === 'smtp' && trim((string) config('mail.mailers.smtp.host', '')) === '') {
            $this->smtpTransportFailedInRequest = true;
            $this->lastEmailError = 'SMTP host is not configured.';
            Log::warning('Career email skipped: SMTP host is empty', ['template' => $templateKey, 'to' => $toEmail]);

            return false;
        }

        try {
            $rendered = CareerCommTemplate::render('email', $templateKey, $vars);
            $brand = BrandingConfig::site();
            $tradeName = (string) ($brand['trade_name'] ?? config('app.name', 'Remitova'));
            $subject = $rendered['subject'] ?? ($fallbackSubject ?: ($tradeName.' Notification'));
            $body = $rendered['body'] ?? ($fallbackBody ?: '<p>Thank you for engaging with '.e($tradeName).'.</p>');

            // Prefer configured SMTP/app From address so strict SMTP relays (e.g. Hostinger) do not reject with 553
            $configuredFrom = trim((string) config('mail.from.address', ''));
            $smtpUser = trim((string) config('mail.mailers.smtp.username', ''));
            $brandNoReply = trim((string) ($brand['email_noreply'] ?? ''));
            $fromAddr = filter_var($configuredFrom, FILTER_VALIDATE_EMAIL)
                ? $configuredFrom
                : (config('mail.default') === 'smtp' && filter_var($smtpUser, FILTER_VALIDATE_EMAIL)
                    ? $smtpUser
                    : (filter_var($brandNoReply, FILTER_VALIDATE_EMAIL) ? $brandNoReply : null));
            $fromName = trim((string) config('mail.from.name', '')) ?: $tradeName;

            Mail::send('emails.raw-html-wrapper', [
                'title' => $subject,
                'banner' => 'Careers & Partner Notice',
                'htmlBody' => $body,
                'recipientEmail' => $toEmail,
            ], function ($m) use ($toEmail, $subject, $fromAddr, $fromName) {
                $m->to($toEmail)->subject($subject);
                if ($fromAddr) {
                    $m->from($fromAddr, $fromName);
                }
            });

            return true;
        } catch (\Throwable $e) {
            if (config('mail.default') === 'smtp') {
                $this->smtpTransportFailedInRequest = true;
            }
            $this->lastEmailError = $e->getMessage();
            Log::warning('Career email dispatch failed (non-fatal)', [
                'template' => $templateKey,
                'to' => $toEmail,
                'mailer' => config('mail.default'),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
