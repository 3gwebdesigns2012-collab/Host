<?php

namespace Database\Seeders;

use App\Models\SalesAgentCommissionMatrix;
use Illuminate\Database\Seeder;

/** Seeds reusable referral commissions for Remitova clients and IT-service orders. */
class CommissionMatrixSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['event_key' => 'signup_individual_client', 'label' => 'Verified Individual Client Signup', 'description' => 'Fixed bonus when a referred client registers and verifies an account.', 'commission_type' => 'fixed', 'bronze_value' => 50, 'silver_value' => 75, 'gold_value' => 100, 'platinum_value' => 150, 'sort_order' => 1],
            ['event_key' => 'signup_organization_client', 'label' => 'Verified Organization Client Signup', 'description' => 'Fixed bonus when a referred organization creates and verifies its workspace.', 'commission_type' => 'fixed', 'bronze_value' => 250, 'silver_value' => 350, 'gold_value' => 500, 'platinum_value' => 750, 'sort_order' => 2],
            ['event_key' => 'signup_technology_specialist', 'label' => 'Technology Specialist Signup', 'description' => 'Fixed bonus when an eligible technology specialist completes partner onboarding.', 'commission_type' => 'fixed', 'bronze_value' => 200, 'silver_value' => 250, 'gold_value' => 350, 'platinum_value' => 500, 'sort_order' => 3],
            ['event_key' => 'signup_it_consultant', 'label' => 'IT Consultant Signup', 'description' => 'Fixed bonus for an eligible technology consultant completing onboarding.', 'commission_type' => 'fixed', 'bronze_value' => 200, 'silver_value' => 250, 'gold_value' => 350, 'platinum_value' => 500, 'sort_order' => 4],
            ['event_key' => 'signup_cloud_specialist', 'label' => 'Cloud Infrastructure Specialist Signup', 'description' => 'Fixed bonus for an eligible technology assessor completing onboarding.', 'commission_type' => 'fixed', 'bronze_value' => 250, 'silver_value' => 300, 'gold_value' => 400, 'platinum_value' => 600, 'sort_order' => 5],
            ['event_key' => 'signup_cybersecurity_partner', 'label' => 'Cybersecurity Partner Signup', 'description' => 'Fixed bonus for an eligible digital-solutions partner completing onboarding.', 'commission_type' => 'fixed', 'bronze_value' => 250, 'silver_value' => 300, 'gold_value' => 400, 'platinum_value' => 600, 'sort_order' => 6],
            ['event_key' => 'referral_partner_recruitment', 'label' => 'Referral Partner Recruitment', 'description' => 'Bonus when an invited referral partner completes onboarding and an eligible conversion.', 'commission_type' => 'fixed', 'bronze_value' => 500, 'silver_value' => 750, 'gold_value' => 1000, 'platinum_value' => 1500, 'sort_order' => 7],
            ['event_key' => 'service_package_first_purchase', 'label' => 'First Service Package Purchase', 'description' => 'Percentage of the eligible amount paid for a referred client’s first service package.', 'commission_type' => 'percentage', 'bronze_value' => 15, 'silver_value' => 18, 'gold_value' => 22, 'platinum_value' => 25, 'sort_order' => 8],
            ['event_key' => 'service_package_renewal', 'label' => 'Recurring Service Package Renewal', 'description' => 'Recurring percentage on eligible paid service-plan renewals.', 'commission_type' => 'percentage', 'bronze_value' => 8, 'silver_value' => 10, 'gold_value' => 12, 'platinum_value' => 15, 'sort_order' => 9],
            ['event_key' => 'service_catalog_promotion', 'label' => 'Service Catalog Promotion', 'description' => 'Percentage earned on an eligible paid service-catalog promotion.', 'commission_type' => 'percentage', 'bronze_value' => 12, 'silver_value' => 14, 'gold_value' => 16, 'platinum_value' => 20, 'sort_order' => 10],
            ['event_key' => 'domain_service_order', 'label' => 'Domain Service Order', 'description' => 'Percentage earned when a referred client purchases an eligible domain service.', 'commission_type' => 'percentage', 'bronze_value' => 10, 'silver_value' => 12, 'gold_value' => 15, 'platinum_value' => 18, 'sort_order' => 11],
            ['event_key' => 'technical_assessment_service', 'label' => 'Technology Assessment Service', 'description' => 'Percentage earned on an eligible paid technical assessment, software QA or IT consulting service.', 'commission_type' => 'percentage', 'bronze_value' => 10, 'silver_value' => 12, 'gold_value' => 14, 'platinum_value' => 18, 'sort_order' => 12],
            ['event_key' => 'coupon_redemption_bonus', 'label' => 'Referral Offer Redemption', 'description' => 'Percentage earned when an eligible client redeems a referral offer.', 'commission_type' => 'percentage', 'bronze_value' => 10, 'silver_value' => 12, 'gold_value' => 15, 'platinum_value' => 18, 'sort_order' => 13],
            ['event_key' => 'service_activation', 'label' => 'First Service Activation', 'description' => 'Activation bonus when a referred client activates their first eligible service.', 'commission_type' => 'fixed', 'bronze_value' => 150, 'silver_value' => 200, 'gold_value' => 250, 'platinum_value' => 350, 'sort_order' => 14],
        ];

        foreach ($rows as $row) {
            SalesAgentCommissionMatrix::query()->updateOrCreate(
                ['event_key' => $row['event_key']],
                $row + ['is_active' => true]
            );
        }

        // Retire old marketplace event identifiers after seeding their service equivalents.
        SalesAgentCommissionMatrix::query()->whereIn('event_key', [
            'signup_buyer', 'signup_dealer', 'signup_mechanic', 'signup_consultant', 'signup_valuer', 'signup_insurance_agent',
            'sub_agent_recruit', 'dealer_package_first', 'dealer_package_renewal', 'pro_package_first',
            'pro_package_renewal', 'featured_listing_boost', 'addon_custom_domain',
            'vehicle_inspection_fee', 'first_listing_published', 'partner_service_package_purchase', 'partner_service_package_renewal',
        ])->update(['is_active' => false]);
    }
}
