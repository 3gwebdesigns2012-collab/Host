<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AgentWallet;
use App\Models\AgentWalletTransaction;
use App\Models\SalesAgentProfile;
use App\Models\User;
use App\Services\SalesAgentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder 108 — Demo service-referral partners (Verified + Unverified) with wallets and ledger history.
 */
class SalesAgentWalletDemoSeeder extends Seeder
{
    public function run(): void
    {
        $svc = app(SalesAgentService::class);

        $verifiedUser = User::query()->firstOrCreate(
            ['email' => 'verified.agent.demo@example.com'],
            [
                'tenant_id' => 1,
                'name' => 'Grace Wanjiku (Verified Technology Partner)',
                'phone' => '+254700000101',
                'county' => 'Nairobi',
                'role' => 'sales_agent',
                'password' => Hash::make('DemoAgent!2026'),
                'is_verified' => true,
                'otp_verified_at' => now(),
                'email_verified_at' => now(),
                'must_change_password' => false,
            ]
        );
        $vProfile = $svc->provisionAgentProfile($verifiedUser);
        $vProfile->update([
            'verification_gate_status' => 'verified',
            'verification_fee_paid' => true,
            'verification_fee_amount' => 100.00,
            'verification_fee_currency' => 'KES',
            'verification_fee_paid_at' => now()->subDays(12),
            'verification_approved_at' => now()->subDays(12),
            'kyc_status' => 'approved',
            'status' => 'active',
            'profile_completion_percent' => 100,
        ]);

        $vWallet = AgentWallet::withoutGlobalScopes()->firstOrCreate(
            ['agent_id' => $vProfile->id],
            [
                'tenant_id' => 1,
                'user_id' => $verifiedUser->id,
                'balance' => 3600.00,
                'currency' => 'KES',
                'lifetime_credited' => 5600.00,
                'lifetime_withdrawn' => 2000.00,
                'status' => 'active',
            ]
        );
        if (AgentWalletTransaction::withoutGlobalScopes()->where('wallet_id', $vWallet->id)->count() === 0) {
            AgentWalletTransaction::withoutGlobalScopes()->create([
                'tenant_id' => 1, 'wallet_id' => $vWallet->id, 'agent_id' => $vProfile->id,
                'type' => 'verification_credit', 'amount' => 100.00, 'balance_before' => 0.00, 'balance_after' => 100.00,
                'reference_type' => 'seed', 'reference_id' => 'SEED-VER-101',
                'description' => 'Refundable verification deposit credited immediately upon activation',
                'status' => 'completed', 'created_by' => 'system',
            ]);
            AgentWalletTransaction::withoutGlobalScopes()->create([
                'tenant_id' => 1, 'wallet_id' => $vWallet->id, 'agent_id' => $vProfile->id,
                'type' => 'commission', 'amount' => 5500.00, 'balance_before' => 100.00, 'balance_after' => 5600.00,
                'reference_type' => 'seed', 'reference_id' => 'SEED-COM-101',
                'description' => 'Approved digital-services package referral commissions',
                'status' => 'completed', 'created_by' => 'system',
            ]);
            AgentWalletTransaction::withoutGlobalScopes()->create([
                'tenant_id' => 1, 'wallet_id' => $vWallet->id, 'agent_id' => $vProfile->id,
                'type' => 'withdrawal', 'amount' => -2000.00, 'balance_before' => 5600.00, 'balance_after' => 3600.00,
                'reference_type' => 'seed', 'reference_id' => 'SEED-WDR-101',
                'description' => 'Weekly Friday payout disbursed via M-Pesa B2C',
                'status' => 'completed', 'created_by' => 'system',
            ]);
        }

        // Unverified demo agent showing the locked gate experience
        $unverifiedUser = User::query()->firstOrCreate(
            ['email' => 'unverified.agent.demo@example.com'],
            [
                'tenant_id' => 1,
                'name' => 'Peter Ochieng (Unverified Technology Partner)',
                'phone' => '+254700000102',
                'county' => 'Kisumu',
                'role' => 'sales_agent',
                'password' => Hash::make('DemoAgent!2026'),
                'is_verified' => true,
                'otp_verified_at' => now(),
                'email_verified_at' => now(),
                'must_change_password' => false,
            ]
        );
        $uProfile = $svc->provisionAgentProfile($unverifiedUser);
        $uProfile->update([
            'verification_gate_status' => 'unverified',
            'verification_fee_paid' => false,
            'kyc_status' => 'not_submitted',
        ]);
        AgentWallet::withoutGlobalScopes()->firstOrCreate(
            ['agent_id' => $uProfile->id],
            [
                'tenant_id' => 1,
                'user_id' => $unverifiedUser->id,
                'balance' => 0.00,
                'currency' => 'KES',
                'lifetime_credited' => 0.00,
                'lifetime_withdrawn' => 0.00,
                'status' => 'active',
            ]
        );
    }
}
