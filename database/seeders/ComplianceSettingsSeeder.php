<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 114 — Part 11 (Part 70 Pillar EC): Regional Privacy & Data Protection Profiles.
 * Covers KDPA (KE), UG DPPA, TZ PDPA, RW DPL, POPIA (ZA), NDPR (NG), GH DPA, CNDP (MA), EG PDPL, GDPR & CCPA.
 */
class ComplianceSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_compliance_profiles') || ! Schema::hasTable('tenants')) {
            return;
        }
        $laws = [
            'KE' => ['KDPA', 'Kenya Data Protection Act 2019', 'ODPC (Office of the Data Protection Commissioner)', 21, 72],
            'UG' => ['UG_DPPA', 'Uganda Data Protection and Privacy Act 2019', 'PDPO Uganda', 30, 48],
            'TZ' => ['TZ_PDPA', 'Tanzania Personal Data Protection Act 2022', 'PDPC Tanzania', 30, 72],
            'RW' => ['RW_DPL', 'Rwanda Law No. 058/2021 (Data Protection)', 'NCSA Data Protection Office', 30, 48],
            'ZA' => ['POPIA', 'Protection of Personal Information Act (POPIA)', 'Information Regulator South Africa', 30, 72],
            'NG' => ['NDPA', 'Nigeria Data Protection Act 2023 (NDPR/NDPA)', 'NDPC Nigeria', 30, 72],
            'GH' => ['GH_DPA', 'Ghana Data Protection Act 2012 (Act 843)', 'Data Protection Commission Ghana', 30, 72],
            'MA' => ['MA_0908', 'Morocco Law 09-08', 'CNDP Morocco', 30, 72],
            'EG' => ['EG_PDPL', 'Egypt Personal Data Protection Law 151/2020', 'Personal Data Protection Center', 30, 72],
            'BW' => ['BW_DPA', 'Botswana Data Protection Act 2018', 'Information & Data Protection Commission', 30, 72],
            'ZM' => ['ZM_DPA', 'Zambia Data Protection Act 2021', 'Office of the Data Protection Commissioner', 30, 24],
            'ZW' => ['ZW_CDPA', 'Zimbabwe Cyber and Data Protection Act 2021', 'POTRAZ', 30, 24],
            'MU' => ['MU_DPA', 'Mauritius Data Protection Act 2017 (GDPR-aligned)', 'Data Protection Office Mauritius', 30, 72],
            'SN' => ['SN_CDP', 'Senegal Law No. 2008-12', 'CDP Senegal', 30, 72],
            'CI' => ['CI_ARTCI', "Côte d'Ivoire Law No. 2013-450", 'ARTCI', 30, 72],
        ];
        $now = now();
        $rows = [];
        foreach (DB::table('tenants')->select('id', 'country_code', 'primary_domain')->get() as $t) {
            $cc = strtoupper((string) ($t->country_code ?: 'KE'));
            [$code, $name, $reg, $sla, $breach] = $laws[$cc] ?? ['GDPR_ALIGNED', 'International Data Protection Framework (GDPR / CCPA-aligned)', 'National Data Protection Authority', 30, 72];
            $host = $t->primary_domain ?: 'localhost';
            $rows[] = [
                'tenant_id' => $t->id,
                'primary_law_code' => $code,
                'primary_law_name' => $name,
                'regulator_name' => $reg,
                'dpo_name' => 'Data Protection Officer',
                'dpo_email' => 'dpo@'.$host,
                'dsar_sla_days' => $sla,
                'breach_notify_hours' => $breach,
                'minimum_user_age' => 18,
                'gdpr_enabled' => true,
                'ccpa_enabled' => true,
                'cookie_consent_required' => true,
                'data_retention_days' => 2555,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('tenant_compliance_profiles')->insertOrIgnore($chunk);
        }
    }
}
