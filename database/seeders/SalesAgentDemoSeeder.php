<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Intentionally disabled: the original fixture contained fabricated customer identities,
 * automotive referral claims, KYC values and payout history. Add reviewed synthetic IT demo
 * records in a dedicated non-production fixture if a showcase environment needs them.
 */
class SalesAgentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->warn('SalesAgentDemoSeeder is disabled; it previously generated fictitious identities and financial activity.');
    }
}
