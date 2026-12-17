<?php

namespace Database\Seeders;

use App\Models\ProfessionalPortalType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Seeds technology-service provider categories and migrates legacy category identifiers in place. */
class ProfessionalPortalTypesSeeder extends Seeder
{
    public function run(): void
    {
        $legacySlugs = [
            'mechanic' => 'software-development',
            'consultant' => 'it-consulting',
            'valuer' => 'cloud-infrastructure',
            'insurance-agent' => 'cybersecurity',
            'inspector' => 'quality-assurance',
            'towing' => 'managed-it-support',
            'detailing' => 'product-design',
            'tracking' => 'data-analytics',
            'driving-school' => 'technology-training',
            'accessories' => 'digital-growth',
        ];

        foreach ($legacySlugs as $oldSlug => $newSlug) {
            $oldType = ProfessionalPortalType::query()->where('slug', $oldSlug)->first();
            if (! $oldType) {
                continue;
            }

            $newType = ProfessionalPortalType::query()->where('slug', $newSlug)->first();
            if (! $newType) {
                $oldType->update(['slug' => $newSlug]);
                continue;
            }

            if (Schema::hasTable('professional_profiles')) {
                DB::table('professional_profiles')->where('portal_type_id', $oldType->id)->update(['portal_type_id' => $newType->id]);
            }
            if (Schema::hasTable('professional_kyc_requirements')) {
                DB::table('professional_kyc_requirements')->where('portal_type_slug', $oldSlug)->update(['portal_type_slug' => $newSlug]);
            }
            $oldType->delete();
        }

        $types = [
            ['software-development', 'Software Development Studio', '💻', 'Web applications, APIs, integrations, maintenance and quality assurance', 10.00, 1],
            ['it-consulting', 'IT & Digital Transformation Consultant', '💼', 'Technology strategy, requirements, architecture and delivery guidance', 7.50, 2],
            ['cloud-infrastructure', 'Cloud & Infrastructure Specialist', '☁️', 'Cloud architecture, hosting, migration, reliability and optimization', 7.50, 3],
            ['cybersecurity', 'Cybersecurity & Risk Specialist', '🛡️', 'Security reviews, vulnerability remediation, privacy and resilience', 8.00, 4],
            ['quality-assurance', 'Software QA & Testing Specialist', '🔍', 'Functional, performance and accessibility testing with clear reports', 10.00, 5],
            ['managed-it-support', 'Managed IT Support Provider', '🧰', 'Help desk, device management, troubleshooting and ongoing support', 8.50, 6],
            ['product-design', 'UI/UX & Product Design Studio', '✨', 'Research, interface design, prototypes and design-system delivery', 7.50, 7],
            ['data-analytics', 'Data & Analytics Specialist', '📊', 'Data engineering, dashboards, reporting and business intelligence', 9.00, 8],
            ['technology-training', 'Technology Training Provider', '🎓', 'Practical software, cloud, security and digital-skills training', 6.00, 9],
            ['digital-growth', 'Digital Growth & Marketing Studio', '📈', 'SEO, content, analytics and conversion-focused digital campaigns', 8.00, 10],
        ];

        foreach ($types as [$slug, $name, $icon, $tagline, $commission, $order]) {
            ProfessionalPortalType::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'icon' => $icon,
                    'tagline' => $tagline,
                    'description' => "Verified {$name} providers delivering digital services and technology solutions to clients across Kenya and beyond.",
                    'commission_percent' => $commission,
                    'requires_kyc' => true,
                    'is_active' => true,
                    'sort_order' => $order,
                ]
            );
        }
    }
}
