<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Coupon;
use App\Models\Currency;
use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentClick;
use App\Models\SalesAgentCommissionMatrix;
use App\Models\SalesAgentEarning;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\SalesAgentReferral;
use App\Models\SalesAgentSetting;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SalesAgentService
{
    public const REF_COOKIE = 'kad_sales_ref';

    public function settings(): SalesAgentSetting
    {
        return SalesAgentSetting::current();
    }

    /**
     * Provision a private SalesAgentProfile + unique agent_code + referral_code + auto 10% coupon.
     */
    public function provisionAgentProfile(User $user, array $overrides = []): SalesAgentProfile
    {
        $existing = SalesAgentProfile::withoutGlobalScopes()->where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        $settings = $this->settings();

        try {
            $payoutDay = trim((string) ($settings->payout_day ?: 'Friday'));
            $nextPayoutAt = now()->next(in_array(strtolower($payoutDay), ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], true) ? $payoutDay : 'Friday');
        } catch (\Throwable) {
            $nextPayoutAt = now()->next('Friday');
        }

        $tenantId = $user->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1);

        $profile = $this->createProfileWithUniqueCodes($user, $tenantId, $overrides, $nextPayoutAt);

        // Keep user.referral_code aligned
        if (Schema::hasColumn('users', 'referral_code')) {
            $user->forceFill(['referral_code' => $profile->referral_code])->save();
        }
        $agentCode = $profile->agent_code;
        $referralCode = $profile->referral_code;

        // Auto-create linked discount coupon (default 10% OFF) without blocking profile creation on conflict
        if (Schema::hasTable('coupons')) {
            try {
                $pct = (float) ($overrides['coupon_percent'] ?? $settings->default_coupon_percent ?? 10);
                $days = max(30, (int) ($settings->default_coupon_validity_days ?: 365));
                $coupon = Coupon::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'code' => $referralCode,
                    'description' => mb_substr("Sales Agent {$agentCode} ({$user->name}) referral discount coupon", 0, 240),
                    'discount_type' => 'percentage',
                    'discount_value' => $pct,
                    'applicable_to' => 'all',
                    'max_uses' => $settings->default_coupon_max_uses,
                    'per_user_limit' => 5,
                    'used_count' => 0,
                    'starts_at' => now(),
                    'expires_at' => now()->addDays($days),
                    'is_active' => true,
                    'agent_id' => $profile->id,
                    'created_by' => $overrides['manager_id'] ?? null,
                    'is_stackable' => (bool) $settings->coupon_stackable,
                ]);
                $profile->update(['coupon_id' => $coupon->id]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Auto-coupon creation for sales agent skipped', [
                    'agent_id' => $profile->id,
                    'code' => $referralCode,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $profile->fresh(['coupon', 'user']) ?? $profile;
    }

    /**
     * Create the private agent profile, transparently retrying with freshly allocated
     * agent_code / referral_code whenever a concurrent provisioning (double-click, webhook retry,
     * bulk creation) grabbed the same code between the uniqueness probe and the INSERT.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createProfileWithUniqueCodes(User $user, int $tenantId, array $overrides, mixed $nextPayoutAt): SalesAgentProfile
    {
        $attempts = 0;
        $lastError = null;

        while ($attempts < 5) {
            $attempts++;
            $codes = $this->generateUniqueCodes($user);

            try {
                return SalesAgentProfile::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'agent_code' => $codes[0],
                    'referral_code' => $codes[1],
                    'tier' => 'bronze',
                    'mpesa_number' => mb_substr(trim((string) ($overrides['mpesa_number'] ?? $user->phone ?? '')), 0, 32) ?: null,
                    'mpesa_name' => mb_substr(trim((string) ($overrides['mpesa_name'] ?? $user->name ?? '')), 0, 120) ?: null,
                    'kyc_status' => 'incomplete',
                    'profile_completion_percent' => $user->phone ? 35 : 20,
                    'monthly_goal_kes' => 25000,
                    'next_payout_at' => $nextPayoutAt,
                    'status' => 'active',
                    'manager_id' => $overrides['manager_id'] ?? null,
                    'joined_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                $lastError = $e;

                // Another request provisioned this exact user first — return the existing profile.
                $concurrent = SalesAgentProfile::withoutGlobalScopes()->where('user_id', $user->id)->first();
                if ($concurrent) {
                    return $concurrent;
                }
            }
        }

        throw $lastError ?? new \RuntimeException('Unable to allocate a unique sales agent code.');
    }

    /**
     * Generate a unique `SA-00000` agent code + `RMT…` referral code pair.
     *
     * @return array{0:string,1:string}
     */
    protected function generateUniqueCodes(User $user): array
    {
        $nextNum = ((int) SalesAgentProfile::withoutGlobalScopes()->max('id')) + 1;
        $attempts = 0;
        do {
            $agentCode = 'SA-'.str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
            $nextNum++;
            $attempts++;
        } while ($attempts < 10000 && SalesAgentProfile::withoutGlobalScopes()->where('agent_code', $agentCode)->exists());

        $firstToken = strtoupper(preg_replace('/[^A-Za-z]/', '', Str::before($user->name ?: 'AGENT', ' ')) ?? '');
        $firstToken = substr($firstToken ?: 'AGENT', 0, 6);
        $refNum = $nextNum - 1;
        $attempts = 0;
        do {
            $referralCode = 'RMT'.$firstToken.$refNum;
            $refNum++;
            $attempts++;
        } while (
            $attempts < 10000
            && (
                SalesAgentProfile::withoutGlobalScopes()->where('referral_code', $referralCode)->exists()
                || (Schema::hasTable('coupons') && Coupon::withoutGlobalScopes()->where('code', $referralCode)->exists())
            )
        );

        return [$agentCode, $referralCode];
    }

    /**
     * Log a referral click when ?ref=CODE is visited.
     */
    public function recordClick(string $code, Request $request): ?SalesAgentProfile
    {
        if (! Schema::hasTable('sales_agent_profiles')) {
            return null;
        }

        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        $agent = SalesAgentProfile::where('referral_code', $clean)
            ->where('status', 'active')
            ->first();

        if (! $agent) {
            return null;
        }

        $ua = substr((string) $request->userAgent(), 0, 290);
        $device = preg_match('/mobile|android|iphone|ipad/i', $ua) ? 'mobile' : 'desktop';

        SalesAgentClick::create([
            'agent_id' => $agent->id,
            'referral_code' => $clean,
            'ip_address' => $request->ip(),
            'user_agent' => $ua,
            'device_type' => $device,
            'country' => 'KE',
            'utm_source' => $request->query('utm_source') ? substr((string) $request->query('utm_source'), 0, 80) : null,
            'utm_medium' => $request->query('utm_medium') ? substr((string) $request->query('utm_medium'), 0, 80) : null,
            'utm_campaign' => $request->query('utm_campaign') ? substr((string) $request->query('utm_campaign'), 0, 80) : null,
            'landing_page' => substr('/'.ltrim($request->path(), '/'), 0, 250),
            'clicked_at' => now(),
        ]);

        $agent->increment('total_clicks');

        return $agent;
    }

    /**
     * Attribute a newly registered user to a Sales Agent (with self-referral & same-IP fraud guard).
     */
    public function attributeSignup(User $newUser, ?string $explicitCode = null, ?Request $request = null): ?SalesAgentReferral
    {
        if (! Schema::hasTable('sales_agent_profiles') || ! Schema::hasTable('sales_agent_referrals')) {
            return null;
        }

        if (SalesAgentReferral::where('referred_user_id', $newUser->id)->exists()) {
            return null;
        }

        $meta = [];
        $cookieRaw = $request?->cookie(self::REF_COOKIE) ?? session('kad_sales_ref_meta');
        if (is_string($cookieRaw)) {
            $decoded = json_decode($cookieRaw, true);
            $meta = is_array($decoded) ? $decoded : ['code' => $cookieRaw];
        } elseif (is_array($cookieRaw)) {
            $meta = $cookieRaw;
        }

        $code = strtoupper(trim((string) ($explicitCode ?: ($meta['code'] ?? ''))));
        if ($code === '') {
            return null;
        }

        $agent = SalesAgentProfile::with('user')
            ->where('referral_code', $code)
            ->where('status', 'active')
            ->first();

        if (! $agent) {
            return null;
        }

        $settings = $this->settings();

        // KYC gate if enabled by Admin
        if ($settings->require_kyc_for_referral && $agent->kyc_status !== 'approved') {
            return null;
        }

        // Anti-fraud: block self-referral (same user ID, email, or phone)
        if ($settings->block_self_referral) {
            if ((int) $agent->user_id === (int) $newUser->id) {
                return null;
            }
            if ($agent->user && strtolower((string) $agent->user->email) === strtolower((string) $newUser->email)) {
                return null;
            }
            if ($agent->mpesa_number && $newUser->phone && preg_replace('/\D+/', '', $agent->mpesa_number) === preg_replace('/\D+/', '', $newUser->phone)) {
                return null;
            }
        }

        $signupIp = $request?->ip();
        $flaggedSameIp = false;
        if ($settings->block_same_ip && $signupIp && ! in_array($signupIp, ['127.0.0.1', '::1'], true)) {
            $recentSameIp = SalesAgentReferral::where('agent_id', $agent->id)
                ->where('signup_ip', $signupIp)
                ->where('created_at', '>=', now()->subHours(24))
                ->exists();
            if ($recentSameIp) {
                $flaggedSameIp = true;
            }
        }

        $referral = SalesAgentReferral::create([
            'agent_id' => $agent->id,
            'referred_user_id' => $newUser->id,
            'referral_code_used' => $code,
            'signup_ip' => $signupIp,
            'signup_device' => $request ? (preg_match('/mobile|android|iphone/i', (string) $request->userAgent()) ? 'mobile' : 'desktop') : 'web',
            'signup_country' => 'KE',
            'utm_source' => $meta['utm_source'] ?? null,
            'utm_medium' => $meta['utm_medium'] ?? null,
            'utm_campaign' => $meta['utm_campaign'] ?? null,
            'landing_page' => $meta['landing_page'] ?? '/register',
            'signup_at' => now(),
            'status' => $flaggedSameIp ? 'flagged' : 'signed_up',
            'notes' => $flaggedSameIp ? 'Flagged automatically: duplicate IP signup within 24h.' : null,
        ]);

        if (Schema::hasColumn('users', 'referred_by_agent_id')) {
            $newUser->forceFill(['referred_by_agent_id' => $agent->id])->save();
        }

        if (! $flaggedSameIp) {
            $agent->increment('total_signups');
            $this->recalculateTier($agent);

            // Credit fixed signup bonus according to user role & matrix
            $eventKey = match ($newUser->role) {
                'dealer', 'organization', 'agent' => 'signup_organization_client',
                'mechanic', 'technical_specialist' => 'signup_technology_specialist',
                'consultant' => 'signup_it_consultant',
                'valuer', 'technology_assessor' => 'signup_cloud_specialist',
                'insurance_agent', 'solutions_partner' => 'signup_cybersecurity_partner',
                'sales_agent' => 'referral_partner_recruitment',
                default => 'signup_individual_client',
            };
            $this->creditCommission($agent, $eventKey, 0.0, 'signup', $referral, 'User', $newUser->id, "Verified signup: {$newUser->name}");
        }

        return $referral;
    }

    /**
     * Credit commission on a paid checkout transaction (via referral link OR agent coupon).
     */
    public function creditPurchaseCommission(object $tx): ?SalesAgentEarning
    {
        if (! Schema::hasTable('sales_agent_profiles') || ! Schema::hasTable('sales_agent_earnings')) {
            return null;
        }

        $sourceAmount = (float) ($tx->amount ?? $tx->amount_kes ?? 0);
        if ($sourceAmount <= 0) {
            return null;
        }
        $sourceCurrency = strtoupper((string) ($tx->currency ?? (isset($tx->amount) ? 'USD' : 'KES')));
        $conversion = Currency::convert($sourceAmount, $sourceCurrency, 'KES');
        if (($conversion['currency'] ?? null) !== 'KES') {
            return null; // Do not calculate a KES payout commission from an unconvertible amount.
        }
        $gross = (float) $conversion['amount'];
        if ($gross <= 0) {
            return null;
        }

        // Prevent duplicate commission on idempotent webhook retries
        $alreadyCredited = SalesAgentEarning::where('reference_type', 'Transaction')
            ->where('reference_id', $tx->id)
            ->exists();
        if ($alreadyCredited) {
            return null;
        }

        $agent = null;
        $referral = null;
        $viaCoupon = false;

        // 1. Direct referral attribution
        if ($tx->user_id) {
            $referral = SalesAgentReferral::with('agent')
                ->where('referred_user_id', $tx->user_id)
                ->where('status', '!=', 'flagged')
                ->first();
            $agent = $referral?->agent;
        }

        // 2. Fallback: coupon attribution (if user checked out with agent's coupon)
        $meta = is_array($tx->metadata_json ?? null) ? $tx->metadata_json : [];
        $couponCode = $meta['coupon_code'] ?? $tx->coupon_code ?? null;
        if (! $agent && $couponCode && Schema::hasTable('coupons')) {
            $coupon = Coupon::where('code', strtoupper(trim((string) $couponCode)))
                ->whereNotNull('agent_id')
                ->first();
            if ($coupon) {
                $agent = SalesAgentProfile::find($coupon->agent_id);
                $viaCoupon = true;
            }
        }

        if (! $agent || $agent->status !== 'active') {
            return null;
        }

        // Prevent self-purchase commission
        if ($this->settings()->block_self_referral && (int) $agent->user_id === (int) $tx->user_id) {
            return null;
        }

        $isFirstPurchase = $referral ? $referral->first_purchase_at === null : true;
        $purpose = (string) ($tx->payable_type ?? $tx->purpose ?? 'subscription');
        $purposeKey = strtolower($purpose);
        $isServicePackagePurchase = in_array($purposeKey, ['subscription', 'remitova_invoice', 'service_order', 'service_package'], true)
            || str_contains($purposeKey, 'servicepackage');
        $isDomainPurchase = str_contains($purposeKey, 'domain');
        $isPromotionPurchase = str_contains($purposeKey, 'service_catalog_promotion') || str_contains($purposeKey, 'featured_service');
        $isAssessmentPurchase = str_contains($purposeKey, 'assessment') || str_contains($purposeKey, 'audit');
        if (! ($isServicePackagePurchase || $isDomainPurchase || $isPromotionPurchase || $isAssessmentPurchase)) {
            return null; // Do not reward retired marketplace, wallet-top-up or unrelated transactions.
        }

        $eventKey = match (true) {
            $viaCoupon => 'coupon_redemption_bonus',
            $isDomainPurchase => 'domain_service_order',
            $isPromotionPurchase => 'service_catalog_promotion',
            $isAssessmentPurchase => 'technical_assessment_service',
            default => $isFirstPurchase ? 'service_package_first_purchase' : 'service_package_renewal',
        };

        $earning = $this->creditCommission(
            agent: $agent,
            eventKey: $eventKey,
            grossAmount: $gross,
            type: 'purchase',
            referral: $referral,
            refType: 'Transaction',
            refId: (int) $tx->id,
            notes: "Paid {$purpose} #{$tx->id} ({$sourceCurrency} ".number_format($sourceAmount, 2)."; KES ".number_format($gross, 2)." commission basis)"
        );

        if ($referral) {
            $referral->forceFill([
                'first_purchase_at' => $referral->first_purchase_at ?? now(),
                'total_spent' => (float) $referral->total_spent + $gross,
                'status' => 'converted',
            ])->save();
        }

        if ($isFirstPurchase) {
            $agent->increment('total_conversions');
        }
        $agent->increment('total_revenue_generated', $gross);

        return $earning;
    }

    /**
     * Compute and persist a pending commission earning using the admin-editable Commission Matrix + 5% WHT.
     */
    public function creditCommission(
        SalesAgentProfile $agent,
        string $eventKey,
        float $grossAmount,
        string $type = 'purchase',
        ?SalesAgentReferral $referral = null,
        ?string $refType = null,
        ?int $refId = null,
        string $notes = '',
        bool $autoApprove = false,
    ): ?SalesAgentEarning {
        $matrix = SalesAgentCommissionMatrix::where('event_key', $eventKey)
            ->where('is_active', true)
            ->first();

        if (! $matrix) {
            return null;
        }

        $rate = $matrix->valueForTier($agent->tier);
        if ($rate <= 0) {
            return null;
        }

        $commission = $matrix->commission_type === 'percentage'
            ? round($grossAmount * ($rate / 100), 2)
            : round($rate, 2);

        if ($commission <= 0) {
            return null;
        }

        $whtPct = (float) ($this->settings()->withholding_tax_percent ?? 5.0);
        $wht = round($commission * ($whtPct / 100), 2);
        $net = max(0, round($commission - $wht, 2));

        $earning = SalesAgentEarning::create([
            'agent_id' => $agent->id,
            'referral_id' => $referral?->id,
            'type' => $type,
            'event_key' => $eventKey,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'gross_amount' => $grossAmount,
            'commission_rate' => $rate,
            'commission_amount' => $commission,
            'wht_amount' => $wht,
            'net_amount' => $net,
            'status' => $autoApprove ? 'approved' : 'pending',
            'approved_at' => $autoApprove ? now() : null,
            'notes' => $notes ?: $matrix->label,
        ]);

        if ($autoApprove) {
            $agent->increment('commission_balance', $net);
        } else {
            $agent->increment('pending_balance', $net);
        }
        $agent->increment('lifetime_earnings', $net);

        try {
            UserNotification::sendTo(
                userId: $agent->user_id,
                category: 'billing',
                title: 'New Commission: KES '.number_format($net, 2).' net',
                body: "{$matrix->label} — Gross KES ".number_format($commission, 2)." minus KES ".number_format($wht, 2)." ({$whtPct}% WHT). Status: {$earning->status}.",
                actionUrl: url('/portal/sales-agent/earnings'),
                icon: '💰',
                level: 'success',
            );
        } catch (\Throwable) {
        }

        return $earning;
    }

    /**
     * Auto-approve mature pending commissions (after admin-configured auto_approve_days, default 7).
     */
    public function autoApproveMatureEarnings(): int
    {
        if (! Schema::hasTable('sales_agent_earnings')) {
            return 0;
        }

        $days = max(0, (int) ($this->settings()->auto_approve_days ?? 7));
        $cutoff = now()->subDays($days);

        $earnings = SalesAgentEarning::with('agent')
            ->where('status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->get();

        $count = 0;
        foreach ($earnings as $earning) {
            if ($this->approveEarning($earning)) {
                $count++;
            }
        }

        return $count;
    }

    public function approveEarning(SalesAgentEarning $earning, ?int $adminId = null): bool
    {
        if ($earning->status !== 'pending') {
            return false;
        }

        return DB::transaction(function () use ($earning, $adminId) {
            $earning->forceFill([
                'status' => 'approved',
                'approved_by' => $adminId,
                'approved_at' => now(),
            ])->save();

            $agent = $earning->agent;
            if ($agent) {
                $net = (float) $earning->net_amount;
                $agent->forceFill([
                    'pending_balance' => max(0, (float) $agent->pending_balance - $net),
                    'commission_balance' => (float) $agent->commission_balance + $net,
                ])->save();
            }

            return true;
        });
    }

    /**
     * Recalculate agent tier based on verified signups.
     */
    public function recalculateTier(SalesAgentProfile $agent): string
    {
        $s = $this->settings();
        $signups = (int) $agent->total_signups;

        $newTier = match (true) {
            $signups >= (int) $s->platinum_min_signups => 'platinum',
            $signups >= (int) $s->gold_min_signups => 'gold',
            $signups >= (int) $s->silver_min_signups => 'silver',
            default => 'bronze',
        };

        if ($newTier !== $agent->tier) {
            $agent->forceFill(['tier' => $newTier])->save();
        }

        return $newTier;
    }

    /**
     * Execute a mass M-Pesa / Bank payout batch across eligible agents.
     * Supports IntaSend, SnapCashPay, Daraja B2C, Paystack & Bank with automatic fallback routing.
     *
     * @param  array<int, int>|null  $agentIds
     * @return array{batch_id:string,count:int,total_gross:float,total_wht:float,total_net:float,payouts:array}
     */
    public function executeMassPayoutBatch(?array $agentIds = null, ?string $gateway = null, ?int $adminId = null, string $notes = ''): array
    {
        $settings = $this->settings();
        $threshold = (float) ($settings->payout_threshold_kes ?: 1000);
        $primaryGw = $gateway ?: ($settings->payout_gateway_primary ?: 'intasend');
        $fallbackGw = $settings->payout_gateway_fallback ?: 'snapcashpay';
        $whtPct = (float) ($settings->withholding_tax_percent ?? 5.0);

        $query = SalesAgentProfile::with('user')
            ->where('status', 'active')
            ->where('commission_balance', '>=', $threshold);

        if ($agentIds !== null && count($agentIds) > 0) {
            $query->whereIn('id', $agentIds);
        }

        if ($settings->require_kra_pin_for_payout) {
            $query->whereNotNull('kra_pin')->where('kra_pin', '!=', '');
        }

        $agents = $query->get();
        $batchId = 'BATCH-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));
        $created = [];
        $totalGross = 0.0;
        $totalWht = 0.0;
        $totalNet = 0.0;

        $triggers = app(NotificationTriggerService::class);

        foreach ($agents as $agent) {
            $destination = trim((string) ($agent->mpesa_number ?: $agent->user?->phone ?: ''));
            if ($destination === '') {
                continue;
            }

            $netAmount = round((float) $agent->commission_balance, 2);
            if ($netAmount < $threshold) {
                continue;
            }

            // Reconstruct gross & WHT from approved unpaid earnings or setting %
            $approvedEarnings = SalesAgentEarning::where('agent_id', $agent->id)
                ->where('status', 'approved')
                ->whereNull('payout_id')
                ->get();

            $gross = $approvedEarnings->isNotEmpty()
                ? round((float) $approvedEarnings->sum('commission_amount'), 2)
                : round($whtPct < 100 ? $netAmount / (1 - $whtPct / 100) : $netAmount, 2);
            $wht = $approvedEarnings->isNotEmpty()
                ? round((float) $approvedEarnings->sum('wht_amount'), 2)
                : round($gross - $netAmount, 2);

            $usedGw = $primaryGw;
            $ref = strtoupper(substr($usedGw, 0, 4)).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            $status = 'success';
            $failure = null;
            $liveDispatcher = app(AgentPayoutDispatcherService::class);
            $readiness = $liveDispatcher->readinessSummary();
            $primaryCanonical = AgentPayoutDispatcherService::canonicalGateway($primaryGw);
            $fallbackCanonical = AgentPayoutDispatcherService::canonicalGateway($fallbackGw);
            $shouldLiveDispatch = false;

            if (in_array($primaryCanonical, ['snapcashpay', 'mpesa'], true) && ! empty($readiness[$primaryCanonical]['ready'])) {
                $shouldLiveDispatch = true;
                $status = 'pending';
            } elseif (
                in_array($primaryCanonical, ['snapcashpay', 'mpesa'], true)
                && in_array($fallbackCanonical, ['snapcashpay', 'mpesa'], true)
                && ! empty($readiness[$fallbackCanonical]['ready'])
            ) {
                $usedGw = $fallbackGw;
                $ref = strtoupper(substr($usedGw, 0, 4)).'-FB-'.strtoupper(Str::random(6));
                $shouldLiveDispatch = true;
                $status = 'pending';
                Log::warning('Mass payout routed to ready fallback gateway', ['primary' => $primaryGw, 'fallback' => $fallbackGw]);
            } elseif ($primaryGw === 'disabled') {
                $usedGw = $fallbackGw;
                $ref = strtoupper(substr($usedGw, 0, 4)).'-FB-'.strtoupper(Str::random(6));
            }

            AgentPayoutDispatcherService::ensurePayoutSchema();

            $payout = DB::transaction(function () use (
                $agent, $batchId, $gross, $wht, $netAmount, $usedGw, $destination,
                $ref, $status, $failure, $adminId, $notes, $approvedEarnings, $settings
            ) {
                $payout = SalesAgentPayout::withoutGlobalScopes()->create(AgentPayoutDispatcherService::filterPayoutColumns([
                    'tenant_id' => $agent->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
                    'agent_id' => $agent->id,
                    'batch_id' => $batchId,
                    'gross_amount' => $gross,
                    'wht_amount' => $wht,
                    'fee_amount' => 0,
                    'gateway_fee' => 0,
                    'amount' => $netAmount,
                    'currency' => 'KES',
                    'method' => $usedGw === 'bank' ? 'bank' : 'bulk_mpesa',
                    'gateway' => mb_substr($usedGw, 0, 32),
                    'destination' => mb_substr((string) $destination, 0, 120),
                    'reference' => $ref,
                    'idempotency_key' => 'batch-'.$ref,
                    'status' => $status,
                    'auto_disbursed' => false,
                    'failure_reason' => $failure,
                    'admin_id' => $adminId,
                    'notes' => $notes ?: "Weekly {$settings->payout_day} mass commission disbursement",
                    'paid_at' => $status === 'success' ? now() : null,
                ]));

                if ($approvedEarnings->isNotEmpty()) {
                    SalesAgentEarning::whereIn('id', $approvedEarnings->pluck('id'))
                        ->update([
                            'status' => 'paid',
                            'paid_at' => now(),
                            'payout_id' => $payout->id,
                        ]);
                }

                $agent->forceFill([
                    'commission_balance' => 0,
                    'paid_to_date' => (float) $agent->paid_to_date + $netAmount,
                    'last_payout_at' => now(),
                    'next_payout_at' => now()->next($settings->payout_day ?: 'Friday'),
                ])->save();

                return $payout;
            });

            if ($shouldLiveDispatch) {
                $disp = $liveDispatcher->dispatch($payout, $usedGw, [
                    'auto' => true,
                    'admin_id' => $adminId,
                    'refund_on_failure' => false,
                ]);
                $payout = $disp['payout'];
                $ref = (string) ($payout->network_receipt ?: $payout->gateway_reference ?: $payout->reference);
            }

            if ($agent->user) {
                try {
                    $triggers->fire('sales_agent_payout', $agent->user, [
                        'name' => $agent->user->name,
                        'amount' => 'KES '.number_format($netAmount, 2),
                        'wht_amount' => 'KES '.number_format($wht, 2),
                        'gateway' => strtoupper($usedGw),
                        'destination' => $destination,
                        'reference' => $ref,
                        'url' => url('/portal/sales-agent/payouts'),
                    ]);
                } catch (\Throwable) {
                }
            }

            $created[] = $payout;
            $totalGross += $gross;
            $totalWht += $wht;
            $totalNet += $netAmount;
        }

        return [
            'batch_id' => $batchId,
            'count' => count($created),
            'total_gross' => round($totalGross, 2),
            'total_wht' => round($totalWht, 2),
            'total_net' => round($totalNet, 2),
            'payouts' => $created,
        ];
    }

    /**
     * Dynamically render a real-photo, brand-locked SVG marketing banner embedding
     * the website logo, name, URL, agent code, promo/referral code & tracking link.
     */
    public function renderBannerSvg(SalesAgentBannerTemplate $template, SalesAgentProfile $agent, array $custom = []): string
    {
        return app(AgentBannerSvgRenderer::class)->render($template, $agent, $custom);
    }
}
