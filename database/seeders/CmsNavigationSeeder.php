<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Database\Seeders;

use App\Models\CmsPage;
use App\Models\NavigationMenuItem;
use Illuminate\Database\Seeder;

/**
 * Adds every seeded company page to the main header nav and the hamburger
 * drawer, and every service page to the four-column footer directory.
 */
class CmsNavigationSeeder extends Seeder
{
    /**
     * Service pages grouped into the four footer columns (balanced 21 each).
     *
     * @var array<string, list<string>>
     */
    private const FOOTER_GROUPS = [
        'Hosting, Domains & Support' => [
            'shared-hosting', 'wordpress-hosting', 'reseller-hosting', 'vps-hosting', 'dedicated-servers',
            'cloud-hosting', 'email-hosting', 'hosting-migration', 'managed-hosting', 'staging-environments',
            'domain-registration', 'domain-transfer', 'dns-management', 'whois-privacy', 'domain-renewals',
            'ccTLD-strategy', 'helpdesk-implementation', 'managed-it-support', 'sla-support-desk',
            'user-onboarding-support', 'training-enablement',
        ],
        'Web, Mobile & Payments' => [
            'corporate-websites', 'ecommerce-development', 'web-applications', 'landing-pages',
            'progressive-web-apps', 'api-development', 'website-maintenance', 'platform-migrations',
            'native-mobile-apps', 'cross-platform-apps', 'mobile-app-maintenance', 'mobile-ux-audits',
            'microsoft365-migrations', 'google-workspace-migrations', 'email-security-suite',
            'intranet-collaboration', 'paystack-integration', 'mobile-money-payments',
            'invoicing-automation', 'subscription-billing', 'payment-reconciliation',
        ],
        'Cloud, Security & Networks' => [
            'cloud-migration', 'hybrid-cloud', 'backup-solutions', 'disaster-recovery',
            'container-platforms', 'serverless-architectures', 'cloud-cost-optimization',
            'observability-stacks', 'vulnerability-assessments', 'penetration-testing',
            'security-monitoring', 'security-awareness-training', 'incident-response',
            'compliance-readiness', 'zero-trust-adoptions', 'isp-billing-systems',
            'radius-pppoe-setup', 'fiber-network-planning', 'network-monitoring',
            'captive-portals', 'last-mile-wifi',
        ],
        'Growth, Data & Advisory' => [
            'technical-seo', 'local-seo', 'content-strategy', 'link-building', 'analytics-setup',
            'conversion-optimization', 'seo-reseller-programme', 'social-media-management',
            'brand-identity-design', 'video-production', 'product-photography', 'ai-assistants',
            'document-intelligence', 'data-dashboards', 'process-automation', 'ai-strategy',
            'personalization-engines', 'digital-strategy', 'technology-audits',
            'procurement-advisory', 'fractional-cto',
        ],
    ];

    public function run(): void
    {
        // Company pages → hamburger drawer (all) + concise PC header (top 10 only).
        $companyPages = CmsPage::query()
            ->where('show_in_header', true)
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->get(['slug', 'title']);

        foreach ($companyPages as $i => $page) {
            $url = '/page/'.$page->slug;
            $locations = $i < 10 ? [['header', 100 + $i], ['drawer', 100 + $i]] : [['drawer', 100 + $i]];

            foreach ($locations as [$location, $sort]) {
                $item = NavigationMenuItem::firstOrCreate(
                    ['location' => $location, 'url' => $url],
                    [
                        'group_label' => 'Company',
                        'label' => $page->title,
                        'icon' => '',
                        'route_name' => null,
                        'badge' => null,
                        'badge_color' => 'emerald',
                        'sort_order' => $sort,
                        'is_active' => true,
                        'open_in_new_tab' => false,
                        'visibility' => 'all',
                    ],
                );
                $item->update([
                    'label' => $page->title,
                    'group_label' => 'Company',
                    'sort_order' => $sort,
                    'is_active' => true,
                    'visibility' => 'all',
                ]);
            }
        }

        // Highly important service pages → PC header + drawer (footer keeps the full directory).
        $keyServices = [
            'shared-hosting' => 'Shared Hosting',
            'vps-hosting' => 'VPS Hosting',
            'domain-registration' => 'Domains',
            'corporate-websites' => 'Web Development',
            'ecommerce-development' => 'E-commerce',
            'technical-seo' => 'SEO Services',
            'penetration-testing' => 'Cyber Security',
            'ai-assistants' => 'AI Services',
        ];
        $serviceIndex = 0;
        foreach ($keyServices as $slug => $label) {
            if (! CmsPage::query()->where('slug', $slug)->where('is_published', true)->exists()) {
                continue;
            }
            $url = '/page/'.$slug;
            $locations = $serviceIndex < 6
                ? [['header', 200 + $serviceIndex], ['drawer', 200 + $serviceIndex]]
                : [['drawer', 200 + $serviceIndex]];

            foreach ($locations as [$location, $sort]) {
                $item = NavigationMenuItem::firstOrCreate(
                    ['location' => $location, 'url' => $url],
                    [
                        'group_label' => 'Services',
                        'label' => $label,
                        'icon' => '',
                        'route_name' => null,
                        'badge' => null,
                        'badge_color' => 'emerald',
                        'sort_order' => $sort,
                        'is_active' => true,
                        'open_in_new_tab' => false,
                        'visibility' => 'all',
                    ],
                );
                $item->update([
                    'label' => $label,
                    'group_label' => 'Services',
                    'sort_order' => $sort,
                    'is_active' => true,
                    'visibility' => 'all',
                ]);
            }
            $serviceIndex++;
        }

        // Service pages → four-column footer directory.
        $sort = 500;
        foreach (self::FOOTER_GROUPS as $group => $slugs) {
            foreach ($slugs as $slug) {
                $page = CmsPage::query()->where('slug', $slug)->first(['slug', 'title']);
                if ($page === null) {
                    $this->command?->warn('Missing service page, skipped in nav: '.$slug);

                    continue;
                }

                $item = NavigationMenuItem::firstOrCreate(
                    ['location' => 'footer', 'url' => '/page/'.$slug],
                    [
                        'group_label' => $group,
                        'label' => $page->title,
                        'icon' => '',
                        'route_name' => null,
                        'badge' => null,
                        'badge_color' => 'emerald',
                        'sort_order' => $sort,
                        'is_active' => true,
                        'open_in_new_tab' => false,
                        'visibility' => 'all',
                    ],
                );
                $item->update([
                    'label' => $page->title,
                    'group_label' => $group,
                    'sort_order' => $sort,
                    'is_active' => true,
                    'visibility' => 'all',
                ]);
                $sort++;
            }
        }

        $this->command?->info('Nav seeded: '.count($companyPages).' header, '.count($companyPages).' drawer, '.(array_sum(array_map('count', self::FOOTER_GROUPS))).' footer items.');
    }
}
