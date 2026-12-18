<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesAgentSetting extends Model
{
    protected $fillable = [
        'default_coupon_percent', 'default_coupon_validity_days', 'default_coupon_max_uses',
        'coupon_stackable', 'cookie_duration_days', 'attribution_model',
        'restrict_kenya_only', 'block_self_referral', 'block_same_ip',
        'withholding_tax_percent', 'vat_enabled', 'vat_percent',
        'payout_threshold_kes', 'payout_frequency', 'payout_day',
        'payout_gateway_primary', 'payout_gateway_fallback', 'fee_bearer',
        'require_kyc_for_referral', 'require_kra_pin_for_payout', 'auto_approve_days',
        'silver_min_signups', 'gold_min_signups', 'platinum_min_signups',
        'silver_multiplier', 'gold_multiplier', 'platinum_multiplier',
        'agent_can_customize_banners', 'support_whatsapp', 'support_email', 'updated_by',
    ];

    protected $casts = [
        'default_coupon_percent' => 'decimal:2',
        'default_coupon_validity_days' => 'integer',
        'default_coupon_max_uses' => 'integer',
        'coupon_stackable' => 'boolean',
        'cookie_duration_days' => 'integer',
        'restrict_kenya_only' => 'boolean',
        'block_self_referral' => 'boolean',
        'block_same_ip' => 'boolean',
        'withholding_tax_percent' => 'decimal:2',
        'vat_enabled' => 'boolean',
        'vat_percent' => 'decimal:2',
        'payout_threshold_kes' => 'decimal:2',
        'require_kyc_for_referral' => 'boolean',
        'require_kra_pin_for_payout' => 'boolean',
        'auto_approve_days' => 'integer',
        'silver_min_signups' => 'integer',
        'gold_min_signups' => 'integer',
        'platinum_min_signups' => 'integer',
        'silver_multiplier' => 'decimal:2',
        'gold_multiplier' => 'decimal:2',
        'platinum_multiplier' => 'decimal:2',
        'agent_can_customize_banners' => 'boolean',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([
            'support_whatsapp' => Setting::getValue('general.whatsapp', '+254710496209'),
            'support_email' => \App\Support\BrandingConfig::site()['email_support'],
        ]);
    }
}
