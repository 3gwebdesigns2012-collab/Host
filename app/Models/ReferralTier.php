<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralTier extends Model
{
    protected $fillable = ['slug', 'name', 'icon', 'min_referrals', 'commission_percent', 'signup_bonus_kes', 'min_payout_kes', 'color_hex', 'perks', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'min_referrals' => 'integer',
            'commission_percent' => 'float',
            'signup_bonus_kes' => 'float',
            'min_payout_kes' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public static function resolveForCount(int $referrals): ?self
    {
        return self::query()
            ->where('is_active', true)
            ->where('min_referrals', '<=', $referrals)
            ->orderByDesc('min_referrals')
            ->first();
    }
}
