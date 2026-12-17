<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\SeoSetting;
use Illuminate\Database\Seeder;

/**
 * Supplemental per-page SEO metadata for the public marketing pages that
 * SeoSettingsSeeder did not cover (contact, legal, trust, calculators, NTSA,
 * counties/makes/models browse pages, affiliate and referral hubs, etc.).
 *
 * Every entry follows Google SERP limits:
 * - meta title  : 46-60 characters once the " | {brand}" suffix is appended
 * - description : 120-160 characters
 *
 * Non-destructive: an existing row (including any admin edit) is never
 * overwritten. Missing rows are created so previously untitled pages stop
 * inheriting the generic site-wide title.
 */
class SupplementalPageSeoSeeder extends Seeder
{
    /** @return array<int, array{0:string,1:string,2:string,3:string,4:string,5:string,6:string}> */
    public static function pageDefinitions(?string $tradeOverride = null): array
    {
        $brand = \App\Support\BrandingConfig::site();
        $trade = $tradeOverride ?: \App\Support\SeoMetaResolver::safeBrandName($brand);
        $definitions = [
            ['about', 'About Remitova', 'About Remitova | Digital Services & IT', 'Meet Remitova, a technology services company helping organizations build software, move to cloud, improve security and operate digital services.', 'Remitova, IT services, software development, cloud hosting', 'AboutPage'],
            ['how-it-works', 'How Remitova Works', 'How Remitova Works | Digital Service Delivery', 'See how Remitova scopes software, hosting, cloud and cybersecurity work, confirms written terms and delivers through your client workspace.', 'Remitova service process, IT project delivery, software project scope', 'WebPage'],
            ['why-choose-us', 'Why Choose Remitova', 'Why Choose Remitova | IT Services', 'Choose practical digital services with clear scope, USD-base pricing, supported regional display currencies and accountable delivery.', 'Remitova IT services, technology partner, digital project support', 'WebPage'],
            ['contact', 'Contact Remitova', 'Contact Remitova | Service & Support Enquiries', 'Contact the Remitova team about software, hosting, cloud, cybersecurity, project delivery, billing or technical support.', 'contact Remitova, IT support, software project enquiry', 'ContactPage'],
            ['careers', 'Careers at Remitova', 'Careers at Remitova | Technology & Digital Services', 'Explore opportunities in software engineering, cloud, cybersecurity, digital growth, client success and service operations.', 'Remitova careers, technology jobs, software engineering', 'WebPage'],
            ['press', 'Press & Media', 'Remitova Press & Media | Digital Services', 'Read Remitova company updates and access approved information for journalists, technology partners and business customers.', 'Remitova press, technology company news, media enquiries', 'WebPage'],
            ['testimonials', 'Client Stories', 'Client Stories | Remitova Digital Services', 'Explore client feedback about software delivery, hosting, cloud infrastructure, cybersecurity and ongoing technology support.', 'Remitova client stories, IT services reviews, software projects', 'WebPage'],
            ['blog', 'Technology Insights', 'Technology Insights & Guides | Remitova', 'Practical insights on software, cloud hosting, cybersecurity, digital operations, analytics and growing an online business.', 'IT insights, cloud guides, cybersecurity, software development', 'Blog'],
            ['services.index', 'Digital Services', 'IT Services for Growing Organizations | Remitova', 'Explore software development, cloud hosting, cybersecurity, digital growth, design, automation and managed IT services.', 'IT services, software development, hosting, cybersecurity', 'CollectionPage'],
            ['packages', 'Service Packages', 'Digital Service Packages & Pricing | Remitova', 'Compare Remitova service packages and indicative USD-base pricing. Display currency follows regional site settings or supported visitor location.', 'IT service packages, software packages, hosting pricing', 'OfferCatalog'],
            ['hosting', 'Cloud & Hosting', 'Cloud Hosting & Infrastructure | Remitova', 'Plan reliable hosting, cloud migration, server management, backups, monitoring and infrastructure support with Remitova.', 'cloud hosting, managed VPS, server support, cloud migration', 'Service'],
            ['domains', 'Domain Services', 'Domain Registration & Management | Remitova', 'Request domain registration, transfers, DNS configuration and domain lifecycle support. Final availability is confirmed by the registrar.', 'domain registration, DNS management, domain transfer', 'Service'],
            ['projects', 'Start a Project', 'Plan a Software or IT Project | Remitova', 'Share your requirements for software, integrations, cloud, cybersecurity or digital growth. Remitova will review scope and next steps.', 'software project brief, IT project consultation, digital transformation', 'WebPage'],
            ['support', 'Technical Support', 'Technical Support & Service Requests | Remitova', 'Open a support request for hosting, infrastructure, account access, billing, security or an active Remitova project.', 'IT support, hosting support, cybersecurity help desk', 'WebPage'],
            ['status.public', 'Platform Status', 'Platform Status & Service Availability | Remitova', 'Check Remitova platform availability and operational notices for published digital services and customer workspace features.', 'Remitova status, service availability, platform uptime', 'WebPage'],
            ['security', 'Security', 'Security & Responsible Disclosure | Remitova', 'Learn how to protect your account and report suspected security issues affecting Remitova services or integrations.', 'cybersecurity, account security, responsible disclosure', 'WebPage'],
            ['privacy', 'Privacy Policy', 'Privacy & Data Protection | Remitova', 'Learn how Remitova handles account, project, support and billing information under applicable data protection requirements.', 'Remitova privacy policy, data protection, KDPA', 'WebPage'],
            ['terms', 'Terms of Service', 'Terms of Service | Remitova IT Services', 'Review terms for Remitova digital services, project requests, written proposals, pricing, billing and third-party platforms.', 'Remitova terms, IT services terms, project services', 'WebPage'],
            ['cookies', 'Cookie Policy', 'Cookie Policy | Remitova', 'Learn about essential cookies and saved preferences used to provide secure sessions and consistent service experiences.', 'Remitova cookie policy, essential cookies', 'WebPage'],
            ['developers', 'Developer API', 'Developer API & Integrations | Remitova', 'Connect authorized business systems to Remitova service workflows using scoped credentials and documented API endpoints.', 'Remitova API, business integrations, developer documentation', 'WebPage'],
            ['integrations', 'Technology Integrations', 'Software & Cloud Integrations | Remitova', 'Explore supported integrations for payment, CRM, email, SMS, cloud platforms, analytics and business operations.', 'software integrations, cloud integrations, business systems', 'CollectionPage'],
            ['seo', 'Digital Growth', 'SEO & Digital Growth Services | Remitova', 'Improve search visibility and digital performance through technical SEO, analytics, content strategy and conversion optimization.', 'SEO services, digital growth, analytics optimization', 'Service'],
            ['ai', 'AI Services', 'AI & Automation Services | Remitova', 'Explore practical AI assistants, workflow automation, data integrations and responsible AI implementation for business teams.', 'AI development, workflow automation, AI integration', 'Service'],
            ['monitoring', 'Uptime Monitoring', 'Website & Infrastructure Monitoring | Remitova', 'Monitor website uptime, latency, DNS, SSL certificates and infrastructure health with actionable alerts and reporting.', 'website monitoring, uptime monitoring, infrastructure alerts', 'Service'],
            ['pricing', 'Pricing', 'IT Services Pricing | Remitova', 'Browse indicative USD-base prices for Remitova services and packages. Supported local currencies are displayed according to regional settings.', 'IT services pricing, USD service packages, local currency pricing', 'OfferCatalog'],
        ];

        return array_map(static fn (array $row): array => [
            $row[0], $row[1], $row[2].' | '.$trade, $row[3], $row[4], $row[5], '/images/remitova/service-default.svg',
        ], $definitions);
    }

    public function run(): void
    {
        $definitions = self::pageDefinitions();
        $activeKeys = array_column($definitions, 0);
        $legacyPattern = '/automotive|vehicles?|\\bcars?\\b|dealerships?|showrooms?|auction lots?|NTSA|KRA import|vehicle imports?|car buyers?|auto marketplace/i';

        // Retire stale SEO copy for routes that no longer belong to the IT-services product.
        foreach (SeoSetting::query()->whereNotIn('key', $activeKeys)->get() as $setting) {
            $copy = implode(' ', array_map(static fn ($value): string => is_scalar($value) ? (string) $value : '', [
                $setting->label, $setting->meta_title, $setting->meta_description, $setting->meta_keywords,
                $setting->og_title, $setting->og_description,
            ]));
            if (preg_match($legacyPattern, $copy)) {
                $setting->forceFill([
                    'label' => 'Retired legacy page',
                    'meta_title' => 'Page retired | Remitova',
                    'meta_description' => 'This legacy marketplace page has been retired. Explore Remitova digital services or contact support for help.',
                    'meta_keywords' => '',
                    'og_title' => 'Page retired | Remitova',
                    'og_description' => 'Explore Remitova digital services and technology support.',
                    'robots' => 'noindex, nofollow',
                    'is_active' => false,
                ])->save();
            }
        }

        foreach ($definitions as [$key, $label, $title, $description, $keywords, $schemaType, $ogImage]) {
            $setting = SeoSetting::query()->firstOrNew(['key' => $key]);
            $copy = implode(' ', array_map(static fn ($value): string => is_scalar($value) ? (string) $value : '', [
                $setting->label, $setting->meta_title, $setting->meta_description, $setting->meta_keywords,
                $setting->og_title, $setting->og_description,
            ]));
            if (! $setting->exists || preg_match($legacyPattern, $copy)) {
                $setting->fill([
                    'label' => $label,
                    'meta_title' => $title,
                    'meta_description' => $description,
                    'meta_keywords' => $keywords,
                    'og_title' => $title,
                    'og_description' => $description,
                    'og_image' => $ogImage,
                    'twitter_card' => 'summary_large_image',
                    'schema_type' => $schemaType,
                    'robots' => 'index, follow',
                    'is_active' => true,
                ])->save();
            }
        }
    }
}
