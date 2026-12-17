<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MASTER feature set (Part 7): starter rows for the platform-level tables the admin consoles edit.
 * Everything is insert-if-absent, so the installer (migrate --force) can run it on the live site
 * and re-running never duplicates. Owners change or remove rows from the admin pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('currency_rates')) {
            foreach ([['KES', 'USD', '0.007750'], ['KES', 'EUR', '0.007140'], ['KES', 'GBP', '0.006060'], ['KES', 'UGX', '26.000000'], ['KES', 'TZS', '20.000000']] as [$base, $quote, $rate]) {
                DB::table('currency_rates')->insertOrIgnore(['base' => $base, 'quote' => $quote, 'rate' => $rate, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('tax_rules') && DB::table('tax_rules')->count() === 0) {
            DB::table('tax_rules')->insert(['name' => 'Kenya VAT', 'rate_bps' => 1600, 'applies_to' => 'both', 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        if (Schema::hasTable('status_services') && DB::table('status_services')->count() === 0) {
            foreach ([['Portal & API', 'Captive portals, customer portal and the REST API'], ['M-Pesa & card payments', 'STK push, Paybill/Till, Paystack, PayPal and aggregators'], ['RADIUS authentication', 'Hotspot and WLAN session authorisation'], ['SMS & WhatsApp', 'Receipts, reminders and campaigns'], ['Router synchronisation', 'RouterOS provisioning and health checks']] as $n => [$name, $description]) {
                DB::table('status_services')->insert(['name' => $name, 'status' => 'operational', 'description' => $description, 'sort_order' => $n + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('feature_flags')) {
            foreach ([['coupons', 'Coupons & promo codes', 'Customers can apply a coupon at checkout'], ['guest_pass', 'Guest passes', 'Free guest-pass codes on the captive portal'], ['speed_test', 'Speed test', 'Speed test tab on the portal and customer dashboard'], ['whatsapp', 'WhatsApp support & notices', 'WhatsApp channel for support links and notifications'], ['referral', 'Referral rewards', 'Customers earn credit for referring friends'], ['tracking', 'Portal analytics', 'Page views, device and language tracking for portal analytics'], ['dark_mode', 'Portal dark mode', 'Dark theme toggle on the captive portal'], ['pwa', 'Installable portal', 'Manifest and service worker so the portal can be installed']] as [$key, $label, $description]) {
                DB::table('feature_flags')->insertOrIgnore(['key' => $key, 'label' => $label, 'description' => $description, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('kb_articles')) {
            $articles = [
                ['buy-a-bundle', 'Buying a hotspot bundle', "Connect to the Wi-Fi, open the portal page and pick a bundle under <b>Buy</b>. Enter your phone number, choose M-Pesa (STK push) or Paybill/Till, then confirm the prompt on your phone. Access starts as soon as the payment is confirmed.", 'getting-started'],
                ['pay-with-paybill', 'Paying with M-Pesa Paybill or Till', "Go to M-Pesa, Lipa na M-Pesa, Pay Bill. Enter the Paybill number shown on the portal, use your phone number as the account number and send the bundle price. Open <b>Buy</b> on the portal and press <b>I have paid</b> — your bundle activates automatically once the payment appears on the statement.", 'payments'],
                ['voucher', 'Redeeming a voucher', "Open the portal and choose the <b>Voucher</b> tab. Type the code printed on the card and press Redeem. Each code works once and the bundle time starts immediately.", 'getting-started'],
                ['session-and-receipts', 'Checking your session and receipts', "The <b>Session</b> tab shows time left, data used and your device address. The <b>Receipts</b> tab lists every payment with a PDF receipt you can download or share.", 'account'],
                ['speed-test', 'Testing your speed', "The <b>Speed</b> tab measures latency, download and upload speed to the router. Results are saved so support can see the history when you report a slow connection.", 'support'],
                ['referrals', 'Earning with referrals', "Open <b>Rewards</b> to copy your personal link and code. When a friend buys their first bundle through it, credit is added to your account.", 'account'],
            ];
            foreach ($articles as $n => [$slug, $title, $body, $category]) {
                DB::table('kb_articles')->insertOrIgnore(['slug' => $slug, 'title' => $title, 'body' => $body, 'category' => $category, 'audience' => 'public', 'published' => true, 'sort_order' => $n + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('changelog_entries') && DB::table('changelog_entries')->count() === 0) {
            DB::table('changelog_entries')->insert(['version' => '4.0', 'title' => 'Master feature release', 'body' => "Admin console: KYC review, ledger & refunds, commissions, SMS credit pool, leaderboard, onboarding, bulk actions, announcements, maintenance windows, feature flags, API keys, security centre, currency & tax, theme marketplace, A/B tests, alerts, report builder, status page, documentation, changelog, e-mail previews, sandbox and data retention.\nReseller console: sites, custom domains, router tools, package tools, coupons & A/B, payment operations, refunds, SMS tools, portal design, portal analytics, analytics, custom KPIs, guest passes, referrals, RADIUS, access & security, team & roles, notifications, account & KYC, support tickets, SLA desk, alerts, report schedules and webhooks.\nPortals: guest passes, top-up, session dashboard, receipts, speed test, support, rewards, notices, dark mode and installable portal.", 'published' => true, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Starter rows are data, not structure: leave whatever owners have edited in place.
    }
};
