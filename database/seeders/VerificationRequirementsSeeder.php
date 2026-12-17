<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\VerificationRequirement;
use Illuminate\Database\Seeder;

/** Provider identity and business verification requirements plus contact and account defaults. */
class VerificationRequirementsSeeder extends Seeder
{
    public function run(): void
    {
        // Re-key requirements whose original automotive identifiers are now obsolete.
        foreach ([
            'import_license' => 'technology_partner_authorization',
            'yard_signage_photo' => 'business_presence_reference',
        ] as $legacyCode => $currentCode) {
            $legacy = VerificationRequirement::query()->where('code', $legacyCode)->first();
            if (! $legacy) {
                continue;
            }
            if (VerificationRequirement::query()->where('code', $currentCode)->exists()) {
                $legacy->update([
                    'title' => 'Retired duplicate verification requirement',
                    'description' => 'This historical verification requirement has been replaced by its current IT-services equivalent.',
                    'is_active' => false,
                ]);
            } else {
                $legacy->update(['code' => $currentCode]);
            }
        }

        $reqs = [
            ['director_id_front', 'Owner or Authorized Representative Identity (Front)', 'Clear color scan or photo of a government-issued identity document.', 2, 'all', true, 'pdf,jpg,jpeg,png,webp', 1],
            ['director_id_back', 'Owner or Authorized Representative Identity (Back)', 'Provide the reverse side when the identity document includes relevant details.', 2, 'all', false, 'pdf,jpg,jpeg,png,webp', 2],
            ['director_selfie', 'Identity Verification Photo', 'Optional additional evidence to help verify the account representative.', 2, 'all', false, 'jpg,jpeg,png,webp', 3],
            ['cert_incorporation', 'Business Registration or Professional Practice Details', 'Provide organization registration evidence or describe your independent professional practice.', 3, 'company', false, 'pdf,jpg,jpeg,png', 4],
            ['kra_pin_cert', 'Tax Registration Details (where applicable)', 'Provide tax registration evidence required for your business and service region.', 3, 'all', false, 'pdf,jpg,jpeg,png', 5],
            ['county_permit', 'Business Operating Permit (where applicable)', 'Provide a current operating permit when required in your jurisdiction.', 3, 'company', false, 'pdf,jpg,jpeg,png', 6],
            ['technology_partner_authorization', 'Technology Vendor or Cloud Partner Authorization', 'Optional evidence of authorization to resell, implement or support a third-party technology product.', 3, 'company', false, 'pdf,jpg,jpeg,png', 7],
            ['business_presence_reference', 'Business or Professional Presence', 'Share a business website, portfolio or professional workspace reference.', 4, 'all', false, 'jpg,jpeg,png,webp', 8],
            ['bank_statement_letter', 'Business Payout Account Confirmation', 'Optional confirmation that the payout destination is associated with the verified provider.', 5, 'all', false, 'pdf,jpg,jpeg,png', 9],
        ];

        foreach ($reqs as [$code, $title, $desc, $step, $applies, $req, $mimes, $order]) {
            VerificationRequirement::query()->updateOrCreate(
                ['code' => $code],
                [
                    'title' => $title,
                    'description' => $desc,
                    'wizard_step' => $step,
                    'applies_to' => $applies,
                    'is_required' => $req,
                    'accepted_mimes' => $mimes,
                    'max_size_kb' => 5120,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }

        $settings = [
            // Part 21: Verification Gate (open signup; posting gated behind KYC when toggled ON)
            ['verification.gate_enabled', '0', 'verification', 'boolean'],
            ['verification.allow_draft_before_kyc', '1', 'verification', 'boolean'],
            ['verification.auto_badge_on_approve', '1', 'verification', 'boolean'],
            ['verification.sla_hours', '24', 'verification', 'integer'],
            ['verification.banner_message', 'Complete provider verification to build trust and help clients understand your digital-services expertise.', 'verification', 'string'],

            // Part 24: Gated Contact Details (disabled by default so guest UX stays smooth until admin enables)

            // Part 26: Live Visitor Stats
            ['visitor_stats.enabled', '1', 'visitor_stats', 'boolean'],
            ['visitor_stats.show_hero_bar', '1', 'visitor_stats', 'boolean'],
            ['visitor_stats.online_window_minutes', '5', 'visitor_stats', 'integer'],
            ['visitor_stats.base_offset_year', '0', 'visitor_stats', 'integer'],

            // Part 27: Impersonation
            ['security.impersonation_timeout_minutes', '30', 'security', 'integer'],
            ['security.impersonation_require_reason', '1', 'security', 'boolean'],
            ['security.impersonation_default_readonly', '1', 'security', 'boolean'],

            // Part 28: Professional Points Rules
            ['professionals.points_profile_complete', '50', 'professionals', 'integer'],
            ['professionals.points_kyc_approved', '100', 'professionals', 'integer'],
            ['professionals.points_verified_review', '25', 'professionals', 'integer'],
            ['professionals.points_completed_job', '40', 'professionals', 'integer'],
        ];

        foreach ($settings as [$k, $v, $g, $t]) {
            $existing = Setting::query()->where('key', $k)->first();
            if (! $existing) {
                Setting::setValue($k, $v, $g, $t);
                continue;
            }
            $current = (string) ($existing->decrypted_value ?? $existing->value ?? '');
            if (preg_match('/automotive|vehicles?|cars?|dealership|showroom|seller phone|vehicle publishing/i', $current)) {
                Setting::setValue($k, $v, $g, $t);
            }
        }
    }
}
