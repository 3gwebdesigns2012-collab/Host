<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Remitova business platform seed profile; automotive sample datasets are intentionally excluded. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminCredentialsSeeder::class,
            ActionApiSeeder::class,
            SettingsAndCmsSeeder::class,
            // Refresh supported country/currency definitions before constructing tenant rates.
            CountriesSeeder::class,
            RemitovaSeeder::class,
            SubscriptionPackagesSeeder::class,
            NavigationMenuSeeder::class,
            AdminSettingsSeeder::class,
            UserTypesSeeder::class,
            RbacSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            EmailTemplatesSeeder::class,
            SmsTemplatesSeeder::class,
            WhatsappTemplatesSeeder::class,
            NotificationTriggersSeeder::class,
            FaqSeeder::class,
            SupportTemplatesSeeder::class,
            TestimonialsSeeder::class,
            ProfessionalPortalTypesSeeder::class,
            ProfessionalPartnersSeeder::class,
            ProfessionalKYCRequirementsSeeder::class,
            VerificationRequirementsSeeder::class,
            SeoSettingsSeeder::class,
            SupplementalPageSeoSeeder::class,
            CareersPageSeeder::class,
            JobPostingsSeeder::class,
            CommissionMatrixSeeder::class,
            SalesAgentSettingsSeeder::class,
            BannerTemplatesSeeder::class,
            Part12VideoStudioMasterSeeder::class,
            TenantBannersSeeder::class,
            ReferralProgramSeeder::class,
            ComplianceDocumentsSeeder::class,
            FraudRulesSeeder::class,
            WafRulesSeeder::class,
            MobileAppConfigSeeder::class,
            APIKeysSeeder::class,
            IntegrationClientsSeeder::class,
            ReportDefinitionsSeeder::class,
            AutomationRulesSeeder::class,
            JourneyTemplatesSeeder::class,
            AdvertisementsSeeder::class,
            AddonSettingsSeeder::class,
            BlogPostsSeeder::class,
            CmsCompanyPagesSeeder::class,
            CmsServicePagesSeeder::class,
            CmsNavigationSeeder::class,
            ServiceBlogPostsSeeder::class,
            // Scrub any stale public/admin content written by earlier compatibility seeders last.
            LegacyAutomotiveRetirementSeeder::class,
        ]);
    }
}
