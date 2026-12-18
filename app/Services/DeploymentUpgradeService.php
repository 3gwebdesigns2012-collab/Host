<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\FeatureFlag;
use App\Models\NavigationMenuItem;
use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Detects fresh deployments on already-installed Hostinger servers and automatically
 * runs pending migrations + non-destructive, idempotent core reference seeding
 * WITHOUT ever overwriting live admin API keys, pricing edits, or DB credentials.
 */
class DeploymentUpgradeService
{
    public const LOCK_FILE = 'installed.lock';

    public const VERSION_FILE = 'deploy_migrations.hash';

    /**
     * Authoritative registry of ALL non-destructive core reference seeders.
     *
     * Every entry uses firstOrCreate / insertOrIgnore inside its seeder class so
     * backfilling a partially-populated production table ONLY inserts missing rows
     * (e.g. SnapCashPay, 26 core + 117 deep AI models, bundled/standalone addon-domain
     * packages, Part 6 & Part 7 consoles) and never overwrites admin customizations.
     *
     * @return array<int, array{label:string, table:string, seeder:string, min:int, required_slugs?:array<int,string>, slug_column?:string, always?:bool}>
     */
    public static function coreSeederSpecs(): array
    {
        return [
            ['label' => 'Primary Administrator Credentials', 'table' => 'users', 'seeder' => 'AdminCredentialsSeeder', 'min' => 1, 'required_slugs' => ['qualityessayswriters@gmail.com'], 'slug_column' => 'email', 'always' => true],
            ['label' => 'Action API Credentials (/api.php)', 'table' => 'settings', 'seeder' => 'ActionApiSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Core Settings & CMS Pages', 'table' => 'settings', 'seeder' => 'SettingsAndCmsSeeder', 'min' => 25, 'always' => true],
            ['label' => 'IT Service Settings, Pricing Currency & Notifications', 'table' => 'settings', 'seeder' => 'AdminSettingsSeeder', 'min' => 25, 'always' => true],
            ['label' => 'Remitova IT Service Catalog & USD Packages', 'table' => 'services', 'seeder' => 'RemitovaSeeder', 'min' => 80, 'required_slugs' => ['corporate-websites', 'shared-hosting', 'ai-chatbot-development'], 'always' => true],
            ['label' => 'Retire automotive public content and seed IT help pages', 'table' => 'cms_pages', 'seeder' => 'LegacyAutomotiveRetirementSeeder', 'min' => 0, 'always' => true],
            ['label' => 'Remitova Regional Currencies', 'table' => 'currencies', 'seeder' => 'RemitovaSeeder', 'min' => 6, 'required_slugs' => ['KES', 'USD', 'GBP', 'AUD', 'AED', 'ZAR'], 'slug_column' => 'code'],
            ['label' => 'Remitova IT Service Packages', 'table' => 'service_packages', 'seeder' => 'RemitovaSeeder', 'min' => 12, 'required_slugs' => ['launch', 'scale', 'ecommerce-starter', 'web-app-mvp', 'mobile-app-mvp', 'managed-vps', 'business-hosting', 'cloud-operations', 'growth-seo', 'managed-it-support', 'security-essentials', 'uptime-monitoring']],
            ['label' => 'Archive retired marketplace subscription plans', 'table' => 'subscription_packages', 'seeder' => 'SubscriptionPackagesSeeder', 'min' => 0, 'always' => true],
            ['label' => 'Remitova Customer Knowledge Base', 'table' => 'faqs', 'seeder' => 'FaqSeeder', 'min' => 40, 'always' => true],
            ['label' => 'Payment Gateways (incl. SnapCashPay)', 'table' => 'payment_gateways', 'seeder' => 'PaymentGatewaysSeeder', 'min' => 4, 'required_slugs' => ['mpesa', 'snapcashpay', 'intasend', 'paystack']],
            ['label' => 'Core AI Providers (26 Providers)', 'table' => 'ai_providers', 'seeder' => 'AIProvidersSeeder', 'min' => 26, 'required_slugs' => ['openai', 'anthropic', 'gemini', 'deepseek', 'groq', 'openrouter', 'local-llama']],
            ['label' => 'Part 7 AI Models Catalog (Remitova IT)', 'table' => 'ai_providers', 'seeder' => 'AIProviderModelsSeeder', 'min' => 140, 'always' => true],
            ['label' => 'Header & Left-Sidebar Menus', 'table' => 'navigation_menu_items', 'seeder' => 'NavigationMenuSeeder', 'min' => 8],
            ['label' => 'Kenya Counties (47)', 'table' => 'counties', 'seeder' => 'KenyaCountiesSeeder', 'min' => 47],
            ['label' => 'Kenya Towns (500+)', 'table' => 'towns', 'seeder' => 'KenyaTownsSeeder', 'min' => 1],
            ['label' => 'AI Image Enhancement Settings', 'table' => 'image_enhancement_settings', 'seeder' => 'ImageEnhancementSettingsSeeder', 'min' => 1],
            ['label' => 'IT Service Provider Types', 'table' => 'professional_portal_types', 'seeder' => 'ProfessionalPortalTypesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Refresh IT Services Partner Directory', 'table' => 'professional_partners', 'seeder' => 'ProfessionalPartnersSeeder', 'min' => 0, 'always' => true],
            ['label' => 'Technology Provider Verification Requirements', 'table' => 'professional_kyc_requirements', 'seeder' => 'ProfessionalKYCRequirementsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Business and Service Provider Verification Requirements', 'table' => 'verification_requirements', 'seeder' => 'VerificationRequirementsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Trust Badge Tiers', 'table' => 'trust_badge_tiers', 'seeder' => 'TrustBadgeTiersSeeder', 'min' => 1],
            ['label' => 'Remitova SEO Metadata', 'table' => 'seo_settings', 'seeder' => 'SeoSettingsSeeder', 'min' => 5, 'always' => true],
            ['label' => 'IT Service Page SEO & Legacy Metadata Retirement', 'table' => 'seo_settings', 'seeder' => 'SupplementalPageSeoSeeder', 'min' => 5, 'always' => true],
            ['label' => 'Custom Code Snippets', 'table' => 'custom_code_snippets', 'seeder' => 'CustomCodeSnippetsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'IT Services Video Studio Templates, Scripts & Branding', 'table' => 'video_template_categories', 'seeder' => 'Part12VideoStudioMasterSeeder', 'min' => 0, 'always' => true],
            ['label' => 'Remitova IT Service Advertisements', 'table' => 'advertisements', 'seeder' => 'AdvertisementsSeeder', 'min' => 4, 'always' => true],
            ['label' => 'Retired Legacy Storefront Add-ons', 'table' => 'addon_settings', 'seeder' => 'AddonSettingsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Email, SMS & WhatsApp Templates', 'table' => 'career_comm_templates', 'seeder' => 'EmailTemplatesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'SMS Message Templates', 'table' => 'career_comm_templates', 'seeder' => 'SmsTemplatesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'WhatsApp Message Templates', 'table' => 'career_comm_templates', 'seeder' => 'WhatsappTemplatesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Remitova Notification Triggers', 'table' => 'notification_triggers', 'seeder' => 'NotificationTriggersSeeder', 'min' => 40, 'always' => true],
            ['label' => 'Remitova IT Services Newsroom Articles', 'table' => 'blog_posts', 'seeder' => 'BlogPostsSeeder', 'min' => 20, 'required_slugs' => ['how-to-choose-a-website-platform-for-a-growing-business', 'a-practical-guide-to-planning-a-software-project', 'what-to-check-before-moving-business-email-to-the-cloud'], 'always' => true],
            ['label' => 'Company Profile CMS Pages (29)', 'table' => 'cms_pages', 'seeder' => 'CmsCompanyPagesSeeder', 'min' => 29, 'required_slugs' => ['our-story', 'mission-vision', 'certifications']],
            ['label' => 'Service Catalog CMS Pages (84)', 'table' => 'cms_pages', 'seeder' => 'CmsServicePagesSeeder', 'min' => 113, 'required_slugs' => ['shared-hosting', 'domain-registration', 'fractional-cto']],
            ['label' => 'Header, Drawer & Footer Navigation', 'table' => 'navigation_menu_items', 'seeder' => 'CmsNavigationSeeder', 'min' => 8, 'always' => true],
            ['label' => 'Service & ISP Billing Newsroom Articles', 'table' => 'blog_posts', 'seeder' => 'ServiceBlogPostsSeeder', 'min' => 45, 'required_slugs' => ['choosing-between-paystack-and-bank-transfers-for-collections', 'how-radius-keeps-isp-subscriber-sessions-reliable']],
            ['label' => 'Remitova Support Templates', 'table' => 'support_templates', 'seeder' => 'SupportTemplatesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Digital Services Reports and AI Agents', 'table' => 'report_definitions', 'seeder' => 'ReportDefinitionsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Remitova Service Automation Rules', 'table' => 'automation_rules', 'seeder' => 'AutomationRulesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Remitova Client and Partner Journeys', 'table' => 'journey_templates', 'seeder' => 'JourneyTemplatesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Digital Service Fraud and Security Rules', 'table' => 'fraud_rules', 'seeder' => 'FraudRulesSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Remitova Security and Privacy Documents', 'table' => 'compliance_documents', 'seeder' => 'ComplianceDocumentsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Services Referral Partner Tiers', 'table' => 'referral_tiers', 'seeder' => 'ReferralProgramSeeder', 'min' => 1, 'always' => true],
            // Ultimate Edition Part 7 (Seeders 45–50)
            ['label' => 'Remitova Mobile Configuration and IT Feature Flags', 'table' => 'mobile_app_configs', 'seeder' => 'MobileAppConfigSeeder', 'min' => 3, 'always' => true],
            ['label' => 'Part 7 Feature Flags & Kill Switches', 'table' => 'feature_flags', 'seeder' => 'MobileAppConfigSeeder', 'min' => 30],
            ['label' => 'Technology and Business Integrations', 'table' => 'integration_clients', 'seeder' => 'IntegrationClientsSeeder', 'min' => 150, 'always' => true],
            ['label' => 'Remitova Service API Scopes', 'table' => 'api_scopes', 'seeder' => 'APIKeysSeeder', 'min' => 21, 'always' => true],
            // Part 8 (User Creation, Private Sales Agents & Careers — Seeders 51–60)
            ['label' => 'Remitova User Types Registry', 'table' => 'user_types', 'seeder' => 'UserTypesSeeder', 'min' => 10, 'always' => true],
            ['label' => 'Remitova Admin User Creation Settings', 'table' => 'admin_user_creation_settings', 'seeder' => 'AdminUserCreationSettingsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Referral Partner Portal Settings', 'table' => 'sales_agent_settings', 'seeder' => 'SalesAgentSettingsSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Referral Partner Commission Matrix', 'table' => 'sales_agent_commission_matrices', 'seeder' => 'CommissionMatrixSeeder', 'min' => 16, 'always' => true],
            ['label' => 'Digital Services Referral Creatives', 'table' => 'sales_agent_banner_templates', 'seeder' => 'BannerTemplatesSeeder', 'min' => 15, 'always' => true],
            ['label' => 'Tenant-Branded IT Service Referral Banners', 'table' => 'sales_agent_banner_templates', 'seeder' => 'TenantBannersSeeder', 'min' => 1, 'always' => true],
            ['label' => 'Remitova Careers', 'table' => 'job_postings', 'seeder' => 'JobPostingsSeeder', 'min' => 10, 'always' => true],
            ['label' => 'Receptionist Opening', 'table' => 'job_postings', 'seeder' => 'ReceptionistJobPostingSeeder', 'min' => 1, 'required_slugs' => ['receptionist']],
            ['label' => 'Remitova Careers Page Settings', 'table' => 'settings', 'seeder' => 'CareersPageSeeder', 'min' => 1, 'always' => true],
            // Part 9 (Multi-Tenancy & Multi-Country White-Label — Seeders 61–100)
            ['label' => 'Regional IT-service country and currency data', 'table' => 'countries', 'seeder' => 'CountriesSeeder', 'min' => 22, 'always' => true],
            ['label' => 'White-Label Country Tenants (22)', 'table' => 'tenants', 'seeder' => 'TenantsSeeder', 'min' => 22],
            ['label' => 'Remitova Tenant Branding and Regional Copy', 'table' => 'tenant_branding', 'seeder' => 'TenantBrandingSeeder', 'min' => 22, 'always' => true],
            ['label' => 'Tenant Primary Domains (22)', 'table' => 'tenant_domains', 'seeder' => 'TenantDomainsSeeder', 'min' => 22],
            ['label' => 'Tenant Currencies (Local + USD)', 'table' => 'tenant_currencies', 'seeder' => 'TenantCurrenciesSeeder', 'min' => 22],
            ['label' => 'Tenant Payment Gateways', 'table' => 'tenant_payment_gateways', 'seeder' => 'TenantPaymentGatewaysSeeder', 'min' => 22],
            ['label' => 'Remitova Tenant Languages & Regional Translations', 'table' => 'tenant_languages', 'seeder' => 'TenantLanguagesSeeder', 'min' => 22, 'always' => true],
            ['label' => 'Tenant Administrative Regions', 'table' => 'tenant_regions', 'seeder' => 'MultiTenantMasterSeeder', 'min' => 100],
            ['label' => 'Tenant Feature Flags', 'table' => 'tenant_feature_flags', 'seeder' => 'TenantFeatureFlagsSeeder', 'min' => 22],
            ['label' => 'Tenant Country Legal Pages', 'table' => 'tenant_legal_pages', 'seeder' => 'TenantLegalPagesSeeder', 'min' => 22, 'always' => true],
        ];
    }

    public static function isInstalled(): bool
    {
        if (file_exists(storage_path(self::LOCK_FILE))) {
            return true;
        }

        if (filter_var(config('app.installed', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        // Allow PHPUnit test suite running against dedicated MariaDB/MySQL test DB
        if (app()->runningUnitTests()) {
            return true;
        }

        return false;
    }

    public static function markInstalled(array $meta = []): void
    {
        $payload = array_merge([
            'installed_at' => now()->toIso8601String(),
            'app_url' => config('app.url'),
            'migrations_hash' => self::computeMigrationsHash(),
        ], $meta);

        @mkdir(storage_path('app'), 0755, true);
        file_put_contents(storage_path(self::LOCK_FILE), json_encode($payload, JSON_PRETTY_PRINT), LOCK_EX);
        file_put_contents(storage_path(self::VERSION_FILE), $payload['migrations_hash'], LOCK_EX);
    }

    /**
     * Computes a deterministic fingerprint across BOTH migrations AND core seeders
     * so seeder-only updates (like SnapCashPay, 143 AI providers, or addon-domain plans)
     * automatically trigger a safe, non-destructive sync on the next deployment.
     */
    public static function computeMigrationsHash(): string
    {
        $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
        $seederFiles = glob(database_path('seeders/*.php')) ?: [];
        $files = array_merge($migrationFiles, $seederFiles);
        sort($files);

        $sig = '';
        foreach ($files as $f) {
            $sig .= basename(dirname($f)).'/'.basename($f).':'.filemtime($f).':'.filesize($f).'|';
        }

        return sha1($sig);
    }

    /**
     * Automatically migrate & idempotently seed new core reference data whenever a new
     * deployment adds migrations or updates seeders on an already-installed instance.
     */
    public function runIfNeeded(): bool
    {
        if (! self::isInstalled() || app()->runningUnitTests()) {
            return false;
        }

        $currentHash = self::computeMigrationsHash();
        $storedPath = storage_path(self::VERSION_FILE);
        $storedHash = file_exists($storedPath) ? trim((string) file_get_contents($storedPath)) : '';

        if ($storedHash !== '' && hash_equals($storedHash, $currentHash)) {
            return false;
        }

        $mutexPath = storage_path('framework/auto_upgrade.lock');
        @mkdir(dirname($mutexPath), 0755, true);
        $handle = @fopen($mutexPath, 'c+');
        if (! $handle || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) {
                fclose($handle);
            }

            return false;
        }

        try {
            @set_time_limit(300);
            $this->syncAll(false);
            file_put_contents($storedPath, $currentHash, LOCK_EX);

            return true;
        } catch (Throwable $e) {
            Log::error('Auto-upgrade on deployment failed: '.$e->getMessage());

            return false;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Run pending migrations and non-destructively backfill all missing core reference records.
     *
     * @return array{migrated:bool, ran:array<int,string>, skipped:array<int,string>, errors:array<string,string>}
     */
    public function syncAll(bool $force = false, bool $includeOptionalVerticalSamples = false): array
    {
        // A single broken data-quality migration (e.g. a catalog update) must never abort the
        // remaining reference seeding or take the whole deployment run down with it.
        $migrationError = null;
        try {
            Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $e) {
            $migrationError = $e->getMessage();
            Log::error('Migrations failed during auto-upgrade: '.$migrationError);

            // Re-run with --step so already-applied batches are preserved and only the failing
            // migration blocks its own batch instead of rolling the schema forward inconsistently.
            try {
                Artisan::call('migrate', ['--force' => true, '--step' => true]);
            } catch (Throwable $retry) {
                Log::error('Step migration retry failed during auto-upgrade: '.$retry->getMessage());
            }
        }

        $result = $this->syncCoreReferenceTables($force, $includeOptionalVerticalSamples);
        if ($migrationError !== null) {
            $result['errors']['migrate'] = $migrationError;
        }

        // Flush cached settings, menus & feature flags so Admin sees fresh data immediately
        try {
            Setting::clearCache();
        } catch (Throwable) {
        }
        try {
            NavigationMenuItem::clearCache();
        } catch (Throwable) {
        }
        try {
            FeatureFlag::clearCache();
        } catch (Throwable) {
        }
        try {
            app(TenantManager::class)->clearDomainCache();
        } catch (Throwable) {
        }
        Cache::forget('kad_global_view_settings_v1');
        Cache::forget('branding_site_config');
        Cache::forget('kad_active_search_synonyms_v1');
        Cache::forget('kad_admin_dashboard_kpis_v1');
        Cache::forget('filter.makes_with_models');
        Cache::forget('filter.makes_with_models_v2');
        Cache::forget('home.makes_with_models');

        if (! app()->runningUnitTests()) {
            foreach (['config:clear', 'route:clear', 'view:clear', 'event:clear'] as $cmd) {
                try {
                    Artisan::call($cmd);
                } catch (Throwable) {
                }
            }
            if (function_exists('opcache_reset')) {
                try {
                    @opcache_reset();
                } catch (Throwable) {
                }
            }
            @file_put_contents(storage_path(self::VERSION_FILE), self::computeMigrationsHash(), LOCK_EX);
        }

        return array_merge(['migrated' => true], $result);
    }

    /**
     * Non-destructively run every core reference seeder whose table is empty, below
     * its expected minimum count, or missing a required slug (e.g. snapcashpay).
     *
     * @return array{ran:array<int,string>, skipped:array<int,string>, errors:array<string,string>}
     */
    public function syncCoreReferenceTables(bool $force = false, bool $includeOptionalVerticalSamples = false): array
    {
        $ran = [];
        $skipped = [];
        $errors = [];
        $executedSeeders = [];

        foreach (self::coreSeederSpecs() as $spec) {
            $table = $spec['table'];
            $seeder = $spec['seeder'];
            $fqcn = 'Database\\Seeders\\'.$seeder;

            if (isset($executedSeeders[$seeder]) || ! class_exists($fqcn)) {
                continue;
            }

            if (! Schema::hasTable($table)) {
                $skipped[] = "{$seeder} (table {$table} missing)";
                continue;
            }

            $needsRun = $force || ($spec['always'] ?? false);

            if (! $needsRun) {
                $count = DB::table($table)->count();
                if ($count < $spec['min']) {
                    $needsRun = true;
                } elseif (! empty($spec['required_slugs'])) {
                    $col = $spec['slug_column'] ?? 'slug';
                    if (Schema::hasColumn($table, $col)) {
                        $present = DB::table($table)->whereIn($col, $spec['required_slugs'])->count();
                        if ($present < count($spec['required_slugs'])) {
                            $needsRun = true;
                        }
                    }
                }
            }

            if (! $needsRun) {
                $skipped[] = $seeder;
                continue;
            }

            try {
                Artisan::call('db:seed', [
                    '--class' => $fqcn,
                    '--force' => true,
                ]);
                $executedSeeders[$seeder] = true;
                $ran[] = $seeder;
            } catch (Throwable $e) {
                $errors[$seeder] = $e->getMessage();
                Log::warning("Core sync warning for {$seeder}: ".$e->getMessage());
            }
        }

        // Automotive sample verticals (auctions and rentals) are intentionally not seeded.
        // Keep the legacy parameter for backwards-compatible callers, but never reintroduce those datasets.

        return [
            'ran' => $ran,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Live audit matrix of core reference tables, row counts, and required feature keys.
     *
     * @return array<int, array{label:string, table:string, seeder:string, exists:bool, count:int, min:int, missing_slugs:array<int,string>, status:string}>
     */
    public function auditTables(): array
    {
        $rows = [];

        foreach (self::coreSeederSpecs() as $spec) {
            // Run the retirement seeder during sync, but keep the legacy table out of the IT admin audit UI.
            if ($spec['seeder'] === 'SubscriptionPackagesSeeder') {
                continue;
            }

            $table = $spec['table'];
            $exists = Schema::hasTable($table);
            $count = $exists ? (int) DB::table($table)->count() : 0;
            $missingSlugs = [];

            if ($exists && ! empty($spec['required_slugs'])) {
                $col = $spec['slug_column'] ?? 'slug';
                if (Schema::hasColumn($table, $col)) {
                    $existing = DB::table($table)->whereIn($col, $spec['required_slugs'])->pluck($col)->all();
                    $missingSlugs = array_values(array_diff($spec['required_slugs'], $existing));
                }
            }

            if (! $exists) {
                $status = 'missing';
            } elseif ($count === 0) {
                $status = 'empty';
            } elseif ($count < $spec['min'] || $missingSlugs !== []) {
                $status = 'partial';
            } else {
                $status = 'ok';
            }

            $rows[] = [
                'label' => $spec['label'],
                'table' => $table,
                'seeder' => $spec['seeder'],
                'exists' => $exists,
                'count' => $count,
                'min' => $spec['min'],
                'missing_slugs' => $missingSlugs,
                'status' => $status,
            ];
        }

        return $rows;
    }

    /**
     * Lightweight, single-seeder bootstrap helper for critical Admin consoles
     * (e.g. Payment Gateways with SnapCashPay, 143 AI Providers, Packages) so an
     * upgraded live site never renders an empty or stale partial screen.
     */
    public static function ensurePaymentGateways(): void
    {
        if (app()->runningUnitTests() || ! Schema::hasTable('payment_gateways')) {
            return;
        }

        $hasSnap = DB::table('payment_gateways')->where('slug', 'snapcashpay')->exists();
        if (! $hasSnap || DB::table('payment_gateways')->count() < 4) {
            try {
                Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PaymentGatewaysSeeder', '--force' => true]);
            } catch (Throwable $e) {
                Log::warning('PaymentGatewaysSeeder auto-sync warning: '.$e->getMessage());
            }
        }
    }

    public static function ensureAiProviders(): void
    {
        if (app()->runningUnitTests() || ! Schema::hasTable('ai_providers')) {
            return;
        }

        $count = DB::table('ai_providers')->count();
        if ($count < 26) {
            try {
                Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\AIProvidersSeeder', '--force' => true]);
            } catch (Throwable $e) {
                Log::warning('AIProvidersSeeder auto-sync warning: '.$e->getMessage());
            }
        }

        if (DB::table('ai_providers')->count() < 140 && class_exists('Database\\Seeders\\AIProviderModelsSeeder')) {
            try {
                Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\AIProviderModelsSeeder', '--force' => true]);
            } catch (Throwable $e) {
                Log::warning('AIProviderModelsSeeder auto-sync warning: '.$e->getMessage());
            }
        }
    }
}
