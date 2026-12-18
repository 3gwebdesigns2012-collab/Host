<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class AgentPayoutSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'currency',
        'verification_fee_required', 'verification_fee_amount',
        'verification_fee_credit_to_wallet', 'auto_approve_after_verification',
        'verification_fee_description_html', 'verification_gateways_json',
        'payout_cycle', 'payout_cycle_custom_days', 'payout_day_of_week',
        'payout_day_of_month', 'payout_time', 'payout_timezone',
        'minimum_withdrawal_amount', 'maximum_withdrawal_amount',
        'daily_withdrawal_limit', 'monthly_withdrawal_limit',
        'withdrawal_processing_days', 'withdrawal_fee_amount',
        'withdrawal_fee_percentage', 'min_commission_before_withdrawal',
        'withholding_tax_percent', 'vat_percent',
        'require_2fa_for_withdrawal', 'require_kyc_for_withdrawal',
        'auto_payout_enabled', 'auto_payout_threshold',
        'wallet_spend_enabled', 'wallet_topup_enabled',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'verification_fee_required' => 'boolean',
        'verification_fee_amount' => 'decimal:2',
        'verification_fee_credit_to_wallet' => 'boolean',
        'auto_approve_after_verification' => 'boolean',
        'verification_gateways_json' => 'array',
        'minimum_withdrawal_amount' => 'decimal:2',
        'maximum_withdrawal_amount' => 'decimal:2',
        'daily_withdrawal_limit' => 'decimal:2',
        'monthly_withdrawal_limit' => 'decimal:2',
        'withdrawal_fee_amount' => 'decimal:2',
        'withdrawal_fee_percentage' => 'decimal:2',
        'min_commission_before_withdrawal' => 'decimal:2',
        'withholding_tax_percent' => 'decimal:2',
        'vat_percent' => 'decimal:2',
        'require_2fa_for_withdrawal' => 'boolean',
        'require_kyc_for_withdrawal' => 'boolean',
        'auto_payout_enabled' => 'boolean',
        'auto_payout_threshold' => 'decimal:2',
        'wallet_spend_enabled' => 'boolean',
        'wallet_topup_enabled' => 'boolean',
    ];

    public const DEFAULT_VERIFICATION_HTML = '<p>This is a <strong>refundable partner-verification deposit</strong>. It supports identity and business checks before referral tools are enabled. After successful payment, the <strong>full amount is credited to your Remitova wallet</strong>. You may use eligible wallet credit for approved digital-service promotions or package upgrades, or request a withdrawal when you meet the minimum threshold.</p>';

    public static function forCurrentTenant(bool $createIfMissing = false): ?self
    {
        if (! Schema::hasTable('agent_payout_settings')) {
            return null;
        }
        $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $row = static::withoutGlobalScopes()->where('tenant_id', $tid)->first();
        if (! $row && $createIfMissing) {
            $t = function_exists('tenant') ? tenant() : null;
            $row = static::withoutGlobalScopes()->create([
                'tenant_id' => $tid,
                'currency' => $t?->default_currency ?: 'KES',
                'payout_timezone' => $t?->timezone ?: 'Africa/Nairobi',
                'verification_fee_amount' => 100.00,
                'verification_fee_description_html' => self::DEFAULT_VERIFICATION_HTML,
                'verification_gateways_json' => ['mpesa_stk', 'snapcashpay', 'airtel_money', 'paystack'],
                'minimum_withdrawal_amount' => 1000.00,
                'withholding_tax_percent' => 5.00,
            ]);
        }

        if ($row && preg_match('/automotive|vehicles?|\\bcars?\\b|marketplace|dealership|featured listings?|listing packages|package purchases/i', strip_tags((string) $row->verification_fee_description_html)) === 1) {
            $row->verification_fee_description_html = self::DEFAULT_VERIFICATION_HTML;
            $row->save();
        }

        return $row;
    }

    public function nextPayoutDate(): Carbon
    {
        $tz = $this->payout_timezone ?: 'Africa/Nairobi';
        $now = Carbon::now($tz);
        [$h, $m] = array_pad(explode(':', $this->payout_time ?: '09:00'), 2, 0);

        if ($this->payout_cycle === 'monthly') {
            $day = max(1, min(28, (int) $this->payout_day_of_month));
            $candidate = $now->copy()->day($day)->setTime((int) $h, (int) $m, 0);
            if ($candidate->lte($now)) {
                $candidate->addMonth();
            }

            return $candidate;
        }

        if ($this->payout_cycle === 'custom') {
            $days = max(1, (int) ($this->payout_cycle_custom_days ?: 14));

            return $now->copy()->addDays($days)->setTime((int) $h, (int) $m, 0);
        }

        // weekly or biweekly
        $dow = max(0, min(6, (int) $this->payout_day_of_week));
        $candidate = $now->copy()->setTime((int) $h, (int) $m, 0);
        $diff = ($dow - $candidate->dayOfWeek + 7) % 7;
        if ($diff === 0 && $candidate->lte($now)) {
            $diff = 7;
        }
        $candidate->addDays($diff);
        if ($this->payout_cycle === 'biweekly' && $candidate->weekOfYear % 2 === 1) {
            $candidate->addWeek();
        }

        return $candidate;
    }

    public function dayOfWeekLabel(): string
    {
        return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][(int) $this->payout_day_of_week] ?? 'Friday';
    }
}
