<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\TrustBadgeTier;
use Illuminate\Database\Seeder;

/** Seeder 26: Professional Trust Points & Badge Tiers (Bronze -> Diamond) */
class TrustBadgeTiersSeeder extends Seeder
{
    public function run(): void
    {
        $tiers = [
            ['bronze', 'Bronze Pro', '🥉', '#b45309', 100, 0.00, 'Verified profile badge, QR business card & public directory listing', 1],
            ['silver', 'Silver Pro', '🥈', '#475569', 500, 0.50, 'Higher county search placement & verified client reviews highlight', 2],
            ['gold', 'Gold Pro', '🥇', '#ca8a04', 1000, 1.00, 'Priority lead routing, 1% commission discount & featured tag', 3],
            ['platinum', 'Platinum Pro', '💎', '#0284c7', 5000, 1.50, 'Homepage showcase eligibility, 1.5% commission discount & instant support', 4],
            ['diamond', 'Diamond Elite', '👑', '#7c3aed', 10000, 2.50, 'Top national rank, 2.5% commission discount & enterprise fleet referrals', 5],
        ];

        foreach ($tiers as [$slug, $name, $icon, $color, $minPts, $discount, $perks, $order]) {
            TrustBadgeTier::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'icon' => $icon,
                    'color_hex' => $color,
                    'min_points' => $minPts,
                    'commission_discount_percent' => $discount,
                    'perks' => $perks,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }
    }
}
