<?php
namespace App\Support;

/**
 * Catalogue of the public website's billing services (single source of truth for the home tiles,
 * the services page, the left-hand service menu and each service's own page).
 *
 * RemitOva does not sell internet: it sells the billing that hotspot and WLAN operators run their
 * internet business on. Every entry below is therefore a billing service.
 */
final class SiteMenu
{
    public const SERVICES = [
        ['slug' => 'hotspot-billing', 'icon' => '⌁', 'title' => 'Hotspot Billing', 'blurb' => 'Captive portal, prepaid bundles and automatic MikroTik access.', 'menu' => true, 'menu_label' => 'Hotspot billing', 'menu_small' => 'Bundles, portal, auto access', 'menu_icon' => '⌁'],
        ['slug' => 'wlan-pppoe-billing', 'icon' => '▦', 'title' => 'WLAN & PPPoE Billing', 'blurb' => 'Monthly plans, RADIUS, renewals and dunning for WLAN and fibre customers.', 'menu' => true, 'menu_label' => 'WLAN & PPPoE billing', 'menu_small' => 'Monthly plans and RADIUS', 'menu_icon' => '▦'],
        ['slug' => 'payments', 'icon' => '▣', 'title' => 'Payments & Reconciliation', 'blurb' => 'M-Pesa, SnapCashPay, Airtel Money, cards and bank — matched to every session.', 'menu' => true, 'menu_label' => 'Payments & reconciliation', 'menu_small' => 'M-Pesa, SnapCashPay, cards, bank', 'menu_icon' => '▣'],
        ['slug' => 'vouchers', 'icon' => '▧', 'title' => 'Vouchers & Counter Sales', 'blurb' => 'Printed or digital codes sold at the shop, agents or via WhatsApp.', 'menu' => true, 'menu_label' => 'Vouchers & counter sales', 'menu_small' => 'Codes, cards, agents', 'menu_icon' => '▧'],
        ['slug' => 'captive-portal', 'icon' => '◉', 'title' => 'Branded Captive Portal', 'blurb' => 'Customers land on your brand, pick a bundle and pay — on any device.', 'menu' => true, 'menu_label' => 'Branded captive portal', 'menu_small' => 'Your logo, 50+ templates', 'menu_icon' => '◉'],
        ['slug' => 'customer-portal', 'icon' => '♙', 'title' => 'Customer Self-Service', 'blurb' => 'Receipts, usage, renewal, referrals and support tickets without a phone call.', 'menu' => true, 'menu_label' => 'Customer self-service', 'menu_small' => 'Receipts, usage, tickets', 'menu_icon' => '♙'],
        ['slug' => 'notifications', 'icon' => '♧', 'title' => 'SMS, WhatsApp & E-mail', 'blurb' => 'Receipts, expiry reminders and campaigns you control from one place.', 'menu' => true, 'menu_label' => 'SMS, WhatsApp & e-mail', 'menu_small' => 'Receipts, reminders, campaigns', 'menu_icon' => '♧'],
        ['slug' => 'reports', 'icon' => '▥', 'title' => 'Reports & KRA eTIMS', 'blurb' => 'Revenue, usage and router health, with tax-ready invoices and exports.', 'menu' => true, 'menu_label' => 'Reports & KRA eTIMS', 'menu_small' => 'Revenue, usage, tax invoices', 'menu_icon' => '▥'],
    ];

    /** Package category pages kept for the packages section navigation; packages themselves come from the database. */
    public const PACKAGES = [];

    /** Left-hand services menu in the exact order of the home page design. */
    public static function serviceMenu(): array
    {
        return [
            ['label' => 'Internet billing packages', 'small' => 'Starter, Growth, Enterprise', 'icon' => '▣', 'href' => '/packages'],
            ['label' => 'Hotspot billing', 'small' => 'Bundles, portal, auto access', 'icon' => '⌁', 'href' => '/services/hotspot-billing'],
            ['label' => 'WLAN & PPPoE billing', 'small' => 'Monthly plans and RADIUS', 'icon' => '▦', 'href' => '/services/wlan-pppoe-billing'],
            ['label' => 'Payments & reconciliation', 'small' => 'M-Pesa, SnapCashPay, cards, bank', 'icon' => '▣', 'href' => '/services/payments'],
            ['label' => 'Vouchers & counter sales', 'small' => 'Codes, cards, agents', 'icon' => '▧', 'href' => '/services/vouchers'],
            ['label' => 'Branded captive portal', 'small' => 'Your logo, 50+ templates', 'icon' => '◉', 'href' => '/services/captive-portal'],
            ['label' => 'Customer self-service', 'small' => 'Receipts, usage, tickets', 'icon' => '♙', 'href' => '/services/customer-portal'],
            ['label' => 'Reports & KRA eTIMS', 'small' => 'Revenue, usage, tax invoices', 'icon' => '▥', 'href' => '/services/reports'],
        ];
    }

    public static function find(string $slug): ?array
    {
        foreach (self::SERVICES as $service) { if ($service['slug'] === $slug) { return $service; } }
        return null;
    }
}
