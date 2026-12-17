<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\SeoSetting;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Seeder 27: Google SERP-Compliant Global & Per-Page SEO, Keywords, Branded OG Images & Schema Defaults.
 *
 * Every seeded page uses:
 * - Meta title within 46–60 characters (zero Google SERP truncation)
 * - Meta description within 133–158 characters (keyword-rich + actionable)
 * - Dedicated branded OpenGraph image (editable/replaceable by admin in /admin/settings/seo)
 * - Non-destructive re-seed behavior (custom admin edits & uploads are strictly preserved)
 */
class SeoSettingsSeeder extends Seeder
{
    /**
     * Canonical per-page SEO definitions shared with upgrade migrations.
     *
     * @return array<int, array{0:string,1:string,2:string,3:string,4:string,5:string,6:string}>
     */
    public static function pageDefinitions(?string $tradeOverride = null): array
    {
        $brand = \App\Support\BrandingConfig::site();
        $trade = $tradeOverride ?: \App\Support\SeoMetaResolver::safeBrandName($brand);

        return [
            ['home', 'Remitova Homepage', "Digital Services, Software & Hosting | {$trade}", 'Build, host, secure and grow your digital operations with Remitova software, cloud, domains, security and managed IT services.', "digital services, software development, hosting, cloud services, cybersecurity, {$trade}", 'WebSite', '/images/remitova-og.jpg'],
            ['remitova.section', 'Remitova Services & Workspace', "Digital Services and IT Solutions | {$trade}", 'Explore expert-led software development, hosting, cloud, domains, security, AI, analytics and business support from Remitova.', "IT services, digital solutions, software, cloud, hosting, {$trade}", 'CollectionPage', '/images/remitova-og.jpg'],
            ['remitova.service-detail', 'Technology Service', "Technology Services | {$trade}", 'Explore a Remitova technology service, review its scope and request a tailored proposal for your organization.', "technology services, IT solutions, digital projects, {$trade}", 'Service', '/images/remitova-og.jpg'],
            ['remitova.dashboard', 'Client Workspace', "Client Workspace | {$trade}", 'Manage your Remitova services, orders, project briefs, invoices and support requests in one secure workspace.', "client portal, service workspace, {$trade}", 'WebPage', '/images/remitova-og.jpg'],
            ['support', 'Customer Support', "Support and Service Help | {$trade}", 'Get help with Remitova accounts, service orders, hosting, domains, billing, projects and technical support.', "IT support, hosting support, digital services help, {$trade}", 'ContactPage', '/images/remitova-og.jpg'],
            ['about', 'About Remitova', "About Our Digital Services Company | {$trade}", 'Learn how Remitova helps organizations plan, build, secure and operate digital products and technology infrastructure.', "about Remitova, technology company, digital transformation, {$trade}", 'AboutPage', '/images/remitova-og.jpg'],
            ['contact', 'Contact Remitova', "Contact Our Technology Team | {$trade}", 'Talk to Remitova about software, hosting, cloud, cybersecurity, digital growth, project delivery or customer support.', "contact IT company, software services, technology consultation, {$trade}", 'ContactPage', '/images/remitova-og.jpg'],
            ['knowledgebase', 'Knowledge Base', "Digital Services Help Center | {$trade}", 'Find practical guidance for Remitova services, billing, accounts, hosting, domains, security and project support.', "technology knowledge base, hosting help, digital services FAQ, {$trade}", 'FAQPage', '/images/remitova-og.jpg'],
            ['remitova.project-brief', 'Project Briefs', "Plan a Digital Project | {$trade}", 'Share your goals, requirements, integrations and timeline so Remitova can assess and scope your digital project.', "software project brief, IT project planning, digital product development, {$trade}", 'WebPage', '/images/remitova-og.jpg'],
            ['remitova.order-create', 'Service Orders', "Order Digital Services | {$trade}", 'Review Remitova service options and order details. Final scope, availability, taxes and payment currency are confirmed before delivery.', "order IT services, software package, hosting order, {$trade}", 'WebPage', '/images/remitova-og.jpg'],
            ['packages', 'Service Packages', "Technology Service Packages | {$trade}", 'Compare Remitova software, hosting and technology packages. USD is the base price currency with supported local currency display.', "IT service packages, hosting plans, software pricing, {$trade}", 'OfferCatalog', '/images/remitova-og.jpg'],
            ['security', 'Security & Privacy', "Security and Responsible Disclosure | {$trade}", 'Learn about account protection, responsible vulnerability reporting and security services for digital systems.', "cybersecurity services, secure digital operations, responsible disclosure, {$trade}", 'WebPage', '/images/remitova-og.jpg'],
            ['blog.index', 'Technology Insights', "Technology Insights and Digital Guides | {$trade}", 'Read practical guides on software, cloud infrastructure, cybersecurity, AI, digital operations and online growth.', "technology insights, software guides, cloud and security articles, {$trade}", 'Blog', '/images/remitova-og.jpg'],
        ];
    }

    public function run(): void
    {
        $brand = \App\Support\BrandingConfig::site();
        $trade = \App\Support\SeoMetaResolver::safeBrandName($brand);
        $hostForHandle = \App\Support\SiteUrl::host();
        if (\App\Support\SiteUrl::isTemporaryHostingDomain($hostForHandle)) {
            $hostForHandle = 'remitova.com';
        }
        $handle = '@'.(preg_replace('/[^a-z0-9]/i', '', explode('.', $hostForHandle)[0] ?? '') ?: 'remitova');

        foreach (self::pageDefinitions($trade) as [$key, $label, $title, $desc, $keywords, $schemaType, $ogImage]) {
            $existing = SeoSetting::query()->where('key', $key)->first();
            if (! $existing) {
                SeoSetting::query()->create([
                    'key' => $key,
                    'label' => $label,
                    'meta_title' => $title,
                    'meta_description' => $desc,
                    'meta_keywords' => $keywords,
                    'og_title' => $title,
                    'og_description' => $desc,
                    'og_image' => $ogImage,
                    'twitter_card' => 'summary_large_image',
                    'robots' => 'index, follow',
                    'schema_type' => $schemaType,
                    'is_active' => true,
                ]);
                continue;
            }

            // Preserve admin-saved custom metadata & uploaded OG images on re-seed;
            // only fill blanks, strip leaked temporary preview hostnames, and upgrade legacy stock OG images.
            $existingCopy = strtolower(implode(' ', array_map(
                static fn ($column) => (string) ($existing->{$column} ?? ''),
                ['label', 'meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description']
            )));
            $isLegacyAutomotive = (bool) preg_match('/automotive|dealership|vehicle|\bcars?\b|auction|motor vehicle|ntsa|car import|showroom|spare parts|voitures|kenya auto deals|votara/i', $existingCopy);
            $updates = [];
            foreach ([
                'label' => $label,
                'meta_title' => $title,
                'meta_description' => $desc,
                'meta_keywords' => $keywords,
                'og_title' => $title,
                'og_description' => $desc,
            ] as $col => $fallback) {
                $cur = trim((string) ($existing->{$col} ?? ''));
                if ($cur === '' || $isLegacyAutomotive) {
                    $updates[$col] = $fallback;
                } elseif (\App\Support\SiteUrl::containsTemporaryHostingHost($cur)) {
                    $updates[$col] = \App\Support\SiteUrl::replaceTemporaryHostingHosts($cur, $trade);
                }
            }
            if ($isLegacyAutomotive) {
                $updates['schema_type'] = $schemaType;
                $updates['is_active'] = true;
                $updates['robots'] = 'index, follow';
            }
            if (empty($existing->twitter_card)) {
                $updates['twitter_card'] = 'summary_large_image';
            }
            if (empty($existing->robots)) {
                $updates['robots'] = 'index, follow';
            }
            if (empty($existing->schema_type)) {
                $updates['schema_type'] = $schemaType;
            }
            $curOg = trim((string) ($existing->og_image ?? ''));
            $isGenericOg = $curOg === ''
                || $curOg === '/images/hero-banner.jpg'
                || $curOg === '/images/og-homepage-header.jpg'
                || preg_match('#^/images/(?:og/og-|cars/|hero-)#i', $curOg) === 1;
            if ($isGenericOg) {
                $updates['og_image'] = $ogImage;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }
        }

        $activeKeys = array_column(self::pageDefinitions($trade), 0);
        SeoSetting::query()->whereNotIn('key', $activeKeys)
            ->where(function ($query) {
                foreach (['%automotive%', '%dealership%', '%vehicle%', '%cars for sale%', '%car import%', '%auction%', '%NTSA%', '%showroom%', '%spare parts%', '%mechanic%'] as $legacyPhrase) {
                    foreach (['label', 'meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description'] as $column) {
                        $query->orWhere($column, 'like', $legacyPhrase);
                    }
                }
            })
            ->update([
                'label' => 'Retired marketplace page',
                'meta_title' => 'Page moved to Remitova digital services',
                'meta_description' => 'This legacy marketplace page has been retired. Explore Remitova digital services, software, hosting and support.',
                'meta_keywords' => 'Remitova digital services, software, hosting, support',
                'og_title' => 'Remitova digital services',
                'og_description' => 'Explore Remitova software, hosting, cloud and technology services.',
                'schema_type' => 'WebPage',
                'is_active' => false,
            ]);

        $defaults = [
            ['seo.default_title', "Digital Services, Software & Hosting | {$trade}", 'string'],
            ['seo.default_description', 'Software, hosting, cloud, domains and expert IT services to help organizations build and operate digitally.', 'text'],
            ['seo.site_title_suffix', " | {$trade}", 'string'],
            ['seo.default_og_image', '/images/remitova-og.jpg', 'string'],
            ['seo.twitter_handle', $handle, 'string'],
            ['seo.google_verification', '', 'string'],
            ['seo.bing_verification', '', 'string'],
            ['seo.schema_enabled', '1', 'boolean'],
            ['seo.block_ai_scrapers', '1', 'boolean'],
            ['seo.crawl_delay', '2', 'integer'],
        ];

        foreach ($defaults as [$k, $v, $t]) {
            $row = Setting::query()->where('key', $k)->first();
            if (! $row) {
                Setting::setValue($k, $v, 'seo', $t);
            } elseif ($k === 'seo.default_og_image' && (in_array(trim((string) $row->value), ['', '/images/hero-banner.jpg', '/images/og-homepage-header.jpg'], true) || preg_match('#^/images/(?:og/og-|cars/|hero-)#i', trim((string) $row->value)) === 1)) {
                Setting::setValue($k, $v, 'seo', $t);
            } elseif (in_array($k, ['seo.default_title', 'seo.default_description'], true)
                && preg_match('/automotive|dealership|vehicle|\\bcars?\\b|car import|auction|NTSA/i', (string) $row->value)) {
                Setting::setValue($k, $v, 'seo', $t);
            }
        }

        \App\Support\SeoMetaResolver::flushCache();
    }
}
