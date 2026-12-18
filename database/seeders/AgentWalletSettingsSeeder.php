<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AgentWallet;
use App\Models\SalesAgentProfile;
use Illuminate\Database\Seeder;

/**
 * Seeder 103 — Ensure every existing SalesAgentProfile has an initialized AgentWallet.
 */
class AgentWalletSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SalesAgentProfile::withoutGlobalScopes()->get() as $agent) {
            AgentWallet::withoutGlobalScopes()->firstOrCreate(
                ['agent_id' => $agent->id],
                [
                    'tenant_id' => $agent->tenant_id ?: 1,
                    'user_id' => $agent->user_id,
                    'balance' => (float) ($agent->commission_balance ?? 0),
                    'currency' => $agent->verification_fee_currency ?: 'KES',
                    'lifetime_credited' => (float) ($agent->lifetime_earnings ?? 0),
                    'lifetime_withdrawn' => (float) ($agent->paid_to_date ?? 0),
                    'status' => 'active',
                ]
            );
        }
    }
}
