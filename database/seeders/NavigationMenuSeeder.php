<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\NavigationMenuItem;
use Illuminate\Database\Seeder;

/**
 * Default Admin-Editable Header (concise PC tabs) & Complete Left Sidebar/Drawer Navigation Items.
 * Audited in PR #30 so every public route & feature has a clean navigation entry.
 */
class NavigationMenuSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['header', null, 'Home', '⌂', '/', 'home', null, 'emerald', 1, 'all'],
            ['header', null, 'Services', '✦', '/services', null, null, 'emerald', 2, 'all'],
            ['header', null, 'Packages', '▣', '/packages', null, null, 'emerald', 3, 'all'],
            ['header', null, 'ISP billing', '📡', '/isp/', null, 'NEW', 'sky', 4, 'all'],
            ['header', null, 'Hosting', '☁️', '/hosting', null, null, 'emerald', 4, 'all'],
            ['header', null, 'Domains', '🌐', '/domains', null, null, 'emerald', 5, 'all'],
            ['header', null, 'Insights', '✍️', '/blog', 'blog', null, 'slate', 6, 'all'],
            ['header', null, 'About', 'ℹ️', '/about', 'about', null, 'slate', 7, 'all'],
            ['header', null, 'Contact', '✉️', '/contact', 'contact', null, 'slate', 8, 'all'],
            ['header', null, 'Careers', '💼', '/careers', 'careers', null, 'slate', 9, 'all'],

            ['drawer', 'Workspace', 'Home', '⌂', '/', 'home', null, 'emerald', 1, 'all'],
            ['drawer', 'Workspace', 'Services catalog', '✦', '/services', null, null, 'emerald', 2, 'all'],
            ['drawer', 'Workspace', 'Packages', '▣', '/packages', null, null, 'emerald', 3, 'all'],
            ['drawer', 'Workspace', 'Start a project', '📝', '/projects', null, null, 'emerald', 4, 'all'],
            ['drawer', 'Manage services', 'Hosting', '☁️', '/hosting', null, null, 'emerald', 10, 'all'],
            ['drawer', 'Manage services', 'Domains', '🌐', '/domains', null, null, 'emerald', 11, 'all'],
            ['drawer', 'Manage services', 'Orders', '📦', '/orders', null, null, 'emerald', 12, 'auth'],
            ['drawer', 'Manage services', 'Billing', '💳', '/billing', null, null, 'emerald', 13, 'auth'],
            ['drawer', 'Manage services', 'Support', '🎧', '/support', null, null, 'emerald', 14, 'all'],
            ['drawer', 'Manage services', 'ISP billing system', '📡', '/portal/isp', null, null, 'sky', 16, 'auth'],
            ['drawer', 'Manage services', 'Digital specialists', '👩‍💻', '/professionals', 'professionals.index', null, 'emerald', 15, 'all'],
            ['drawer', 'Partner resources', 'Referral partner FAQ', '❔', '/sales-agent/wallet-faq', 'wallet.faq', null, 'emerald', 19, 'all'],
            ['drawer', 'Growth & support', 'SEO intelligence', '📈', '/seo', null, null, 'emerald', 20, 'all'],
            ['drawer', 'Growth & support', 'Social growth', '📣', '/smm', null, null, 'emerald', 21, 'all'],
            ['drawer', 'Growth & support', 'Uptime monitoring', '⏱', '/monitoring', null, null, 'emerald', 22, 'all'],
            ['drawer', 'Growth & support', 'AI workspace', '✨', '/ai', null, null, 'emerald', 23, 'all'],
            ['drawer', 'Company', 'About Remitova', 'ℹ️', '/about', 'about', null, 'emerald', 30, 'all'],
            ['drawer', 'Company', 'Contact', '✉️', '/contact', 'contact', null, 'emerald', 31, 'all'],
            ['drawer', 'Company', 'Careers', '💼', '/careers', 'careers', null, 'emerald', 32, 'all'],
            ['drawer', 'Company', 'Careers fee policy', '📋', '/careers/fee-policy', 'careers.fee-policy', null, 'emerald', 33, 'all'],
            ['drawer', 'Company', 'Insights', '✍️', '/blog', 'blog', null, 'emerald', 34, 'all'],
            ['drawer', 'Company', 'Privacy', '🛡️', '/privacy-policy', null, null, 'emerald', 35, 'all'],
            ['drawer', 'Company', 'Terms', '📄', '/terms-of-service', null, null, 'emerald', 36, 'all'],
            ['drawer', 'Admin', 'Operations dashboard', '🛡️', '/admin/remitova', null, null, 'emerald', 40, 'admin'],

            ['footer', 'Services', 'Services catalog', '✦', '/services', null, null, 'emerald', 1, 'all'],
            ['footer', 'Services', 'Packages', '▣', '/packages', null, null, 'emerald', 2, 'all'],
            ['footer', 'Services', 'Hosting', '☁️', '/hosting', null, null, 'emerald', 3, 'all'],
            ['footer', 'Services', 'Domains', '🌐', '/domains', null, null, 'emerald', 4, 'all'],
            ['footer', 'Services', 'Digital specialists', '👩‍💻', '/professionals', 'professionals.index', null, 'emerald', 5, 'all'],
            ['footer', 'Workspace', 'Start a project', '📝', '/projects', null, null, 'emerald', 10, 'all'],
            ['footer', 'Workspace', 'Orders', '📦', '/orders', null, null, 'emerald', 11, 'auth'],
            ['footer', 'Workspace', 'Billing', '💳', '/billing', null, null, 'emerald', 12, 'auth'],
            ['footer', 'Workspace', 'Support', '🎧', '/support', null, null, 'emerald', 13, 'all'],
            ['footer', 'Company', 'About Remitova', 'ℹ️', '/about', 'about', null, 'emerald', 20, 'all'],
            ['footer', 'Company', 'Contact', '✉️', '/contact', 'contact', null, 'emerald', 21, 'all'],
            ['footer', 'Company', 'Insights', '✍️', '/blog', 'blog', null, 'emerald', 22, 'all'],
            ['footer', 'Company', 'Privacy', '🛡️', '/privacy-policy', null, null, 'emerald', 23, 'all'],
            ['footer', 'Company', 'Terms', '📄', '/terms-of-service', null, null, 'emerald', 24, 'all'],
        ];

        // Remove obsolete automotive items before rebuilding the Remitova menu.
        NavigationMenuItem::query()->where(function ($query): void {
            foreach (['/cars', '/vehicles', '/car/', '/dealer', '/dealers', '/import', '/sell', '/auctions', '/rentals', '/parts', '/mechanics', '/salvages', '/financing', '/insurance', '/world-first'] as $prefix) {
                $query->orWhere('url', 'like', $prefix.'%');
            }
        })->delete();

        foreach ($items as [$loc, $group, $label, $icon, $url, $route, $badge, $color, $order, $vis]) {
            NavigationMenuItem::query()->firstOrCreate(
                ['location' => $loc, 'label' => $label, 'url' => $url],
                [
                    'group_label' => $group,
                    'icon' => $icon,
                    'route_name' => $route,
                    'badge' => $badge,
                    'badge_color' => $color,
                    'sort_order' => $order,
                    'is_active' => true,
                    'open_in_new_tab' => false,
                    'visibility' => $vis,
                ]
            );
        }

        NavigationMenuItem::clearCache();
    }
}
