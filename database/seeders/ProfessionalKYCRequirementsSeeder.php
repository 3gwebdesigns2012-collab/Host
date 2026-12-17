<?php

namespace Database\Seeders;

use App\Models\ProfessionalKycRequirement;
use Illuminate\Database\Seeder;

/** Seeds evidence checks for technology specialists and migrates pre-transformation rule keys. */
class ProfessionalKYCRequirementsSeeder extends Seeder
{
    public function run(): void
    {
        $legacyCodes = [
            'pro_mechanic_nita' => 'it_software_experience',
            'pro_valuer_license' => 'it_cloud_assessment',
            'pro_ira_license' => 'it_cybersecurity_credentials',
            'pro_inspector_cert' => 'it_qa_experience',
            'pro_towing_ntsa' => 'it_managed_support',
            'pro_tracking_ca' => 'it_data_analytics',
            'pro_driving_ntsa' => 'it_technology_training',
        ];
        foreach ($legacyCodes as $oldCode => $newCode) {
            $old = ProfessionalKycRequirement::query()->where('code', $oldCode)->first();
            if (! $old) {
                continue;
            }
            if (ProfessionalKycRequirement::query()->where('code', $newCode)->exists()) {
                $old->delete();
            } else {
                $old->update(['code' => $newCode]);
            }
        }

        $rows = [
            ['pro_national_id', 'all', 'National ID or Passport (Front & Back)', 'Clear government-issued photo ID verifying individual identity.', true, 'pdf,jpg,jpeg,png,webp', 1],
            ['pro_tax_registration', 'all', 'Tax Registration Details (where applicable)', 'Provide tax registration details or documents required for your business and service region.', false, 'pdf,jpg,jpeg,png', 2],
            ['pro_trust_reference', 'all', 'Professional Reference (optional)', 'Share a professional reference or public portfolio link to support profile trust.', false, 'pdf,jpg,jpeg,png', 3],
            ['pro_business_registration', 'all', 'Business Registration or Independent Practice Details', 'Provide organization registration or a clear description of your independent professional practice.', false, 'pdf,jpg,jpeg,png', 4],
            ['it_software_experience', 'software-development', 'Software and Technical Experience', 'Share relevant software, systems, delivery experience or technical certifications.', true, 'pdf,jpg,jpeg,png,webp', 10],
            ['it_cloud_assessment', 'cloud-infrastructure', 'Cloud Architecture and Assessment Credentials', 'Provide relevant cloud, architecture or technology-assessment credentials.', true, 'pdf,jpg,jpeg,png', 11],
            ['it_cybersecurity_credentials', 'cybersecurity', 'Cybersecurity or Privacy Credentials', 'Provide relevant security, privacy, risk-management or compliance credentials.', true, 'pdf,jpg,jpeg,png', 12],
            ['it_qa_experience', 'quality-assurance', 'Software QA and Testing Experience', 'Share testing, accessibility, performance or software-quality credentials and examples.', true, 'pdf,jpg,jpeg,png,webp', 13],
            ['it_managed_support', 'managed-it-support', 'Managed IT Support Service Details', 'Describe support coverage, escalation process, service hours and applicable qualifications.', true, 'pdf,jpg,jpeg,png', 14],
            ['it_data_analytics', 'data-analytics', 'Data and Analytics Service Credentials', 'Provide relevant data, analytics, cloud-platform or vendor-partner credentials.', false, 'pdf,jpg,jpeg,png', 15],
            ['it_technology_training', 'technology-training', 'Technology Training Credentials', 'Provide course outlines, relevant instructor experience and training-provider details.', true, 'pdf,jpg,jpeg,png', 16],
        ];

        foreach ($rows as [$code, $portalSlug, $title, $desc, $required, $mimes, $order]) {
            ProfessionalKycRequirement::query()->updateOrCreate(
                ['code' => $code],
                [
                    'portal_type_slug' => $portalSlug,
                    'title' => $title,
                    'description' => $desc,
                    'is_required' => $required,
                    'accepted_mimes' => $mimes,
                    'max_size_kb' => 5120,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }
    }
}
