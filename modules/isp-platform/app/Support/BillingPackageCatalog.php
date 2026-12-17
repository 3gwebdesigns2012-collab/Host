<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Internet billing packages sold by RemitOva to operators (rows of `platform_plans`).
 *
 * The defaults below back-fill existing installations (migration) and seed fresh ones (seeder); the
 * main admin can then add, edit, hide or delete packages from the console, and the public website
 * renders exactly what is enabled and flagged `show_on_website`.
 */
final class BillingPackageCatalog
{
    /** @return array<int,array<string,mixed>> */
    public static function defaults(): array
    {
        $monthly = [
            ['code' => 'starter', 'slug' => 'starter', 'name' => 'Starter', 'icon' => '⌂', 'headline' => 'One hotspot or a small WLAN', 'summary' => 'Everything a single site needs to sell internet without an attendant: branded portal, M-Pesa and SnapCashPay collections, vouchers and receipts.',
             'price_minor' => 199900, 'limits' => ['clients' => 500, 'sales_points' => 2, 'routers' => 5, 'sms_monthly' => 2000, 'custom_domain' => false], 'featured' => false, 'sort_order' => 1,
             'features' => ['Up to 5 MikroTik routers, 2 sales points, 500 customers', 'Branded captive portal (50+ templates)', 'M-Pesa STK Push, Paybill & Till, SnapCashPay, Airtel Money, cards', 'Vouchers and counter sales', 'SMS & WhatsApp receipts (2,000 SMS/month)', 'Revenue and usage reports, CSV export']],
            ['code' => 'growth', 'slug' => 'growth', 'name' => 'Growth', 'icon' => '▥', 'headline' => 'Estates, hostels, hotels and multi-site operators', 'summary' => 'For operators running several sites: more routers, team access with roles, eTIMS-ready invoicing, reconciliation and scheduled notifications.',
             'price_minor' => 499900, 'limits' => ['clients' => 5000, 'sales_points' => 10, 'routers' => 25, 'sms_monthly' => 20000, 'custom_domain' => true], 'featured' => true, 'sort_order' => 2,
             'features' => ['Up to 25 routers, 10 sales points, 5,000 customers', 'Everything in Starter', 'Team members with manager / operator / viewer roles', 'Invoices, reminders and KRA eTIMS submission', 'Paybill, Till and SnapCashPay statement reconciliation', 'Scheduled SMS / WhatsApp campaigns (20,000 SMS/month)', 'Referral and loyalty bonus programmes']],
            ['code' => 'enterprise', 'slug' => 'enterprise', 'name' => 'Enterprise', 'icon' => '█', 'headline' => 'City-wide hotspot networks and small ISPs', 'summary' => 'PPPoE and RADIUS billing for ISPs, hundreds of routers, API access, custom portal development and priority support.',
             'price_minor' => 1499900, 'limits' => ['clients' => 100000, 'sales_points' => 100, 'routers' => 500, 'sms_monthly' => 100000, 'custom_domain' => true], 'featured' => false, 'sort_order' => 3,
             'features' => ['Up to 500 routers, 100 sales points, 100,000 customers', 'Everything in Growth', 'PPPoE / RADIUS billing with CoA disconnects', 'REST API, webhooks and SnapCashPay payout integrations', 'Router configuration snapshots and rollouts', 'Custom captive portal on request', 'Priority support on WhatsApp and e-mail']],
        ];
        $all = $monthly;
        foreach ($monthly as $plan) {
            $annual = $plan; $annual['code'] .= '_annual'; $annual['slug'] .= '-annual'; $annual['billing_period'] = 'annual'; $annual['price_minor'] *= 10; $annual['featured'] = false; $annual['sort_order'] = $plan['sort_order'] + 10;
            $annual['name'] = $plan['name'].' Annual'; $annual['headline'] = $plan['headline'].' — two months free';
            $all[] = $annual;
        }
        foreach ($all as &$plan) { $plan += ['currency' => 'KES', 'billing_period' => 'monthly', 'enabled' => true, 'show_on_website' => true]; unset($plan); }
        return $all;
    }

    /** Idempotent: inserts missing packages and refreshes marketing copy on existing ones (price/limits are left to the admin). */
    public static function seed(bool $refreshCopy = false): void
    {
        foreach (self::defaults() as $plan) {
            $existing = DB::table('platform_plans')->where('code', $plan['code'])->first();
            $row = [
                'slug' => $plan['slug'], 'icon' => $plan['icon'], 'headline' => $plan['headline'], 'summary' => $plan['summary'],
                'features' => json_encode($plan['features']), 'featured' => $plan['featured'], 'show_on_website' => $plan['show_on_website'], 'sort_order' => $plan['sort_order'], 'updated_at' => now(),
            ];
            if ($existing === null) {
                $row += ['code' => $plan['code'], 'name' => $plan['name'], 'price_minor' => $plan['price_minor'], 'currency' => $plan['currency'], 'billing_period' => $plan['billing_period'], 'limits' => json_encode($plan['limits']), 'enabled' => true, 'created_at' => now()];
                DB::table('platform_plans')->insert($row);
            } elseif ($refreshCopy) {
                DB::table('platform_plans')->where('id', $existing->id)->update($row);
            }
        }
    }

    /** Packages shown on the public website: enabled, flagged for the site, ordered. @return array<int,object> */
    public static function forWebsite(): array
    {
        try {
            $rows = DB::table('platform_plans')->where('enabled', true)->where('show_on_website', true)->orderBy('sort_order')->orderBy('price_minor')->get();
        } catch (Throwable) { return []; }
        return $rows->map(static fn (object $row): object => self::present($row))->values()->all();
    }

    public static function find(string $slug): ?object
    {
        $row = null;
        try { $row = DB::table('platform_plans')->where('slug', $slug)->orWhere('code', $slug)->first(); } catch (Throwable) { return null; }
        return $row && $row->enabled ? self::present($row) : null;
    }

    /** Adds decoded limits/features and display helpers. */
    public static function present(object $plan): object
    {
        $plan->limits = is_array($plan->limits ?? null) ? $plan->limits : (json_decode((string)($plan->limits ?? 'null'), true) ?: []);
        $plan->features = is_array($plan->features ?? null) ? $plan->features : array_values(array_filter(array_map('strval', json_decode((string)($plan->features ?? 'null'), true) ?: [])));
        $plan->period_label = $plan->billing_period === 'annual' ? 'year' : 'month';
        $plan->price_label = self::money((int)$plan->price_minor, (string)$plan->currency);
        return $plan;
    }

    public static function money(int $minor, string $currency = 'KES'): string
    {
        return ($currency === 'KES' ? 'KES ' : $currency.' ').number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);
    }
}
