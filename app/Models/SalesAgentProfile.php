<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesAgentProfile extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id', 'agent_code', 'referral_code', 'coupon_id', 'tier',
        'commission_balance', 'pending_balance', 'lifetime_earnings', 'paid_to_date',
        'total_clicks', 'total_signups', 'total_conversions', 'total_revenue_generated',
        'mpesa_number', 'mpesa_name', 'kra_pin', 'bank_account_json',
        'address', 'marketing_experience',
        'national_id_front', 'national_id_back', 'selfie_path',
        'kyc_status', 'kyc_rejection_reason', 'profile_completion_percent',
        'terms_accepted_at', 'training_certified_at', 'monthly_goal_kes',
        'last_payout_at', 'next_payout_at', 'status', 'manager_id', 'joined_at',
        'verification_gate_status', 'verification_fee_paid', 'verification_fee_amount',
        'verification_fee_currency', 'verification_fee_paid_at', 'verification_fee_transaction_id',
        'verification_fee_gateway', 'verification_fee_acknowledged_at',
        'verification_approved_at', 'verification_rejected_reason',
    ];

    protected $casts = [
        'commission_balance' => 'decimal:2',
        'pending_balance' => 'decimal:2',
        'lifetime_earnings' => 'decimal:2',
        'paid_to_date' => 'decimal:2',
        'total_clicks' => 'integer',
        'total_signups' => 'integer',
        'total_conversions' => 'integer',
        'total_revenue_generated' => 'decimal:2',
        'bank_account_json' => 'array',
        'profile_completion_percent' => 'integer',
        'terms_accepted_at' => 'datetime',
        'training_certified_at' => 'datetime',
        'monthly_goal_kes' => 'decimal:2',
        'last_payout_at' => 'datetime',
        'next_payout_at' => 'datetime',
        'joined_at' => 'datetime',
        'verification_fee_paid' => 'boolean',
        'verification_fee_amount' => 'decimal:2',
        'verification_fee_paid_at' => 'datetime',
        'verification_fee_acknowledged_at' => 'datetime',
        'verification_approved_at' => 'datetime',
    ];

    public function wallet(): HasOne
    {
        return $this->hasOne(AgentWallet::class, 'agent_id');
    }

    public function isGateVerified(): bool
    {
        return $this->verification_gate_status === 'verified'
            || ($this->verification_fee_paid && $this->kyc_status === 'approved');
    }

    public function requiresVerificationGate(): bool
    {
        $cfg = AgentPayoutSetting::forCurrentTenant(false);
        if (! $cfg || ! $cfg->verification_fee_required) {
            return false;
        }

        return ! $this->isGateVerified();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(SalesAgentClick::class, 'agent_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(SalesAgentReferral::class, 'agent_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(SalesAgentEarning::class, 'agent_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(SalesAgentPayout::class, 'agent_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SalesAgentMessage::class, 'agent_id');
    }

    public function referralUrl(string $path = '/register'): string
    {
        return rtrim(url($path), '/').'?ref='.urlencode($this->referral_code);
    }

    public function recalculateCompleteness(): int
    {
        $score = 15; // Account created
        if ($this->user && $this->user->name && $this->user->phone) {
            $score += 15;
        }
        if ($this->address || ($this->user && $this->user->county)) {
            $score += 10;
        }
        if ($this->mpesa_number && $this->mpesa_name) {
            $score += 20;
        }
        if ($this->kra_pin) {
            $score += 10;
        }
        if ($this->national_id_front && $this->national_id_back) {
            $score += 15;
        }
        if ($this->selfie_path) {
            $score += 5;
        }
        if ($this->terms_accepted_at) {
            $score += 10;
        }

        return min(100, $score);
    }
}
