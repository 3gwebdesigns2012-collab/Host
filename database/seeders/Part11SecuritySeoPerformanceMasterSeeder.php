<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Master orchestrator for Seeders 111–117 + MessagingProvidersSeeder (29 WhatsApp + 20 SMS).
 */
class Part11SecuritySeoPerformanceMasterSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MessagingProvidersSeeder::class,
            SecuritySettingsSeeder::class,
            PerformanceBudgetsSeeder::class,
            SeoSettingsPerTenantSeeder::class,
            ComplianceSettingsSeeder::class,
            RateLimitSettingsSeeder::class,
            WafRulesSeeder::class,
            AuditLogSettingsSeeder::class,
        ]);
    }
}
