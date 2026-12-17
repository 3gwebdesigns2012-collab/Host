<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\ReferralTier;
use Illuminate\Database\Seeder;

/** Seeder 43: Referral & Affiliate Program Commission Tiers */
class ReferralProgramSeeder extends Seeder
{
    public function run(): void
    {
        $tiers = [
            ['bronze', 'Bronze Partner', '🥉', 0, 5.00, 250, 1000, '#b45309', 'Personal referral link, approved digital-services creatives and 5% commission on eligible service orders.', 1],
            ['silver', 'Silver Connector', '🥈', 5, 8.00, 400, 1000, '#475569', '8% commission on eligible software, hosting and technology service packages plus priority partner payouts.', 2],
            ['gold', 'Gold Ambassador', '🥇', 20, 12.00, 750, 500, '#ca8a04', '12% commission on eligible service orders plus a KES 750 bonus for qualified client activations.', 3],
            ['platinum', 'Platinum County Lead', '💎', 50, 15.00, 1500, 500, '#0b1325', '15% commission on eligible service packages and renewals plus a dedicated partner account contact.', 4],
        ];

        foreach ($tiers as [$slug, $name, $icon, $minRef, $comm, $bonus, $minPay, $color, $perks, $order]) {
            ReferralTier::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'icon' => $icon,
                    'min_referrals' => $minRef,
                    'commission_percent' => $comm,
                    'signup_bonus_kes' => $bonus,
                    'min_payout_kes' => $minPay,
                    'color_hex' => $color,
                    'perks' => $perks,
                    'is_active' => true,
                    'sort_order' => $order,
                ]
            );
        }
    }
}
