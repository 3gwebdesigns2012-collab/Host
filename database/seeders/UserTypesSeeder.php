<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\UserType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserTypesSeeder extends Seeder
{
    public function run(): void
    {
        // Re-key public/admin account-type labels; legacy slugs are retained as inactive aliases when needed.
        foreach ([
            'buyer' => 'individual-client',
            'dealer' => 'business-client',
            'agent' => 'implementation-partner',
            'mechanic' => 'technology-specialist',
            'consultant' => 'it-consultant',
            'valuer' => 'technology-assessor',
            'insurance_agent' => 'solutions-partner',
            'sales_agent' => 'services-referral-partner',
        ] as $legacySlug => $currentSlug) {
            $legacy = UserType::query()->where('slug', $legacySlug)->first();
            if (! $legacy) {
                continue;
            }
            if (UserType::query()->where('slug', $currentSlug)->exists()) {
                $legacy->update(['is_active' => false]);
            } else {
                $legacy->update(['slug' => $currentSlug]);
            }
        }

        $types = [
            ['name' => 'Individual Client', 'slug' => 'individual-client', 'role' => 'user', 'description' => 'Individual client purchasing digital products, software or IT services.', 'requires_kyc' => false, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 0, 'inquiry_rate_limit_daily' => 40, 'icon' => '👤', 'color' => '#2563eb', 'sort_order' => 1],
            ['name' => 'Business Client', 'slug' => 'business-client', 'role' => 'organization', 'description' => 'Organization procuring software, cloud, web or technology services.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 0, 'inquiry_rate_limit_daily' => 200, 'icon' => '🏢', 'color' => '#dc2626', 'sort_order' => 2],
            ['name' => 'Implementation Partner', 'slug' => 'implementation-partner', 'role' => 'agent', 'description' => 'Independent technology partner supporting client onboarding and delivery.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 0, 'inquiry_rate_limit_daily' => 150, 'icon' => '🤝', 'color' => '#ea580c', 'sort_order' => 3],
            ['name' => 'Technical Specialist', 'slug' => 'technology-specialist', 'role' => 'technical_specialist', 'description' => 'Qualified IT professional providing implementation, support or technical services.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 5, 'inquiry_rate_limit_daily' => 100, 'icon' => '💻', 'color' => '#0d9488', 'sort_order' => 4],
            ['name' => 'IT Consultant', 'slug' => 'it-consultant', 'role' => 'consultant', 'description' => 'Technology advisor providing digital transformation and systems consulting.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 5, 'inquiry_rate_limit_daily' => 100, 'icon' => '📊', 'color' => '#4f46e5', 'sort_order' => 5],
            ['name' => 'Technology Assessor', 'slug' => 'technology-assessor', 'role' => 'technology_assessor', 'description' => 'Technology professional assessing systems, security, architecture or project requirements.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 5, 'inquiry_rate_limit_daily' => 100, 'icon' => '📋', 'color' => '#7c3aed', 'sort_order' => 6],
            ['name' => 'Solutions Partner', 'slug' => 'solutions-partner', 'role' => 'solutions_partner', 'description' => 'Business partner referring or supporting Remitova IT solutions.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/portal', 'withholding_tax_percent' => 5, 'inquiry_rate_limit_daily' => 100, 'icon' => '🛡️', 'color' => '#0284c7', 'sort_order' => 7],
            ['name' => 'Services Referral Partner', 'slug' => 'services-referral-partner', 'role' => 'sales_agent', 'description' => 'Private referral and growth partner earning commissions on eligible IT service sales. No public profile.', 'requires_kyc' => true, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => true, 'has_coupon' => true, 'default_package_slug' => null, 'redirect_after_login' => '/portal/sales-agent', 'withholding_tax_percent' => 5, 'inquiry_rate_limit_daily' => 100, 'icon' => '💼', 'color' => '#16a34a', 'sort_order' => 8],
            ['name' => 'Support Staff', 'slug' => 'support', 'role' => 'support', 'description' => 'Customer care, service coordination and issue resolution team member.', 'requires_kyc' => false, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/admin/remitova', 'withholding_tax_percent' => 0, 'inquiry_rate_limit_daily' => 500, 'icon' => '🎧', 'color' => '#475569', 'sort_order' => 9],
            ['name' => 'Administrator', 'slug' => 'admin', 'role' => 'admin', 'description' => 'Full platform governance, billing, security & operations administrator.', 'requires_kyc' => false, 'has_public_profile' => false, 'requires_verification_to_post' => false, 'can_earn_commission' => false, 'has_coupon' => false, 'default_package_slug' => null, 'redirect_after_login' => '/admin/remitova', 'withholding_tax_percent' => 0, 'inquiry_rate_limit_daily' => 1000, 'icon' => '⚡', 'color' => '#0b1325', 'sort_order' => 10],
        ];

        foreach ($types as $row) {
            UserType::updateOrCreate(['slug' => $row['slug']], $row + ['is_active' => true]);
        }

        // Re-key legacy marketplace roles while preserving existing accounts and their relationships.
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            DB::table('users')->where('role', 'dealer')->update(['role' => 'organization']);
            DB::table('users')->where('role', 'mechanic')->update(['role' => 'technical_specialist']);
            DB::table('users')->where('role', 'valuer')->update(['role' => 'technology_assessor']);
            DB::table('users')->where('role', 'insurance_agent')->update(['role' => 'solutions_partner']);
        }
    }
}
