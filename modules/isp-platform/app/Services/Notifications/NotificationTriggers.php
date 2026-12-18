<?php
namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Platform notification triggers — the rules the main admin maintains (add / edit / disable / delete).
 *
 * Each trigger names the engine `kind` that detects the situation, who receives it (`audience`), the
 * channels used, the timing (`offset_minutes`, for "N hours before" triggers) and the message text with
 * {{placeholders}}. Built-in triggers are seeded by the migration; the admin may edit everything except
 * the code/kind of a built-in one, disable it, or add custom triggers for any supported kind.
 */
final class NotificationTriggers
{
    public const KINDS = [
        'reseller_subscription_expiring' => 'Package expires in N hours (reseller owner)',
        'reseller_subscription_expired' => 'Package ended — grace period started (reseller owner)',
        'reseller_suspended' => 'Account suspended after the grace period (reseller owner)',
        'platform_payment_received' => 'Package payment confirmed (reseller owner)',
        'platform_invoice_overdue' => 'Package invoice past its due date (reseller owner)',
        'router_offline' => 'Router stopped responding (reseller owner)',
        'router_back_online' => 'Router responding again (reseller owner)',
        'daily_sales_summary' => 'Daily sales summary, sent after 18:00 (reseller owner)',
        'weekly_sales_summary' => 'Weekly sales summary, sent Monday morning (reseller owner)',
        'new_customer_registered' => 'First paying customer registered (reseller owner)',
        'payment_receipt' => 'Payment receipt (customer)',
        'payment_failed' => 'Payment did not complete (customer)',
        'session_expiry_reminder' => 'Bundle expires in N minutes (customer)',
        'subscription_renewal_reminder' => 'Weekly/monthly bundle renews in 72 hours (customer)',
        'suspension_notice' => 'Bundle ended (customer)',
        'payment_abandoned' => 'Payment prompt not completed (customer)',
        'customer_welcome' => 'Welcome after the first purchase (customer)',
    ];

    public const AUDIENCES = ['reseller_owner' => 'Reseller owner (e-mail + SMS)', 'customer' => 'Customer (SMS + WhatsApp)'];
    public const CHANNELS = ['email', 'sms', 'whatsapp'];

    /** @return array<int, array<string,mixed>> */
    public static function builtIn(): array
    {
        $owner = ['email', 'sms']; $customer = ['sms', 'whatsapp'];
        $expiring = static fn (int $h): string => 'Hi {{business}}, your RemitOva {{plan}} package expires {{expires_at}} — about '.$h.' hours from now. Renew in one minute at {{pay_url}} to avoid interruption. Need help? {{support_email}}.';
        return [
            ['code' => 'reseller_subscription_expiring_72h', 'kind' => 'reseller_subscription_expiring', 'audience' => 'reseller_owner', 'name' => 'Package expires in 72 hours', 'description' => 'Warns the reseller owner three days before the package (or trial) ends.', 'channels' => $owner, 'offset_minutes' => 4320, 'subject' => 'Your RemitOva package expires in 72 hours', 'body' => $expiring(72), 'variables' => ['business', 'plan', 'expires_at', 'pay_url', 'support_email', 'grace_hours'], 'sort_order' => 1],
            ['code' => 'reseller_subscription_expiring_48h', 'kind' => 'reseller_subscription_expiring', 'audience' => 'reseller_owner', 'name' => 'Package expires in 48 hours', 'description' => 'Second reminder, two days before the package ends.', 'channels' => $owner, 'offset_minutes' => 2880, 'subject' => 'Your RemitOva package expires in 48 hours', 'body' => $expiring(48), 'variables' => ['business', 'plan', 'expires_at', 'pay_url', 'support_email', 'grace_hours'], 'sort_order' => 2],
            ['code' => 'reseller_subscription_expiring_24h', 'kind' => 'reseller_subscription_expiring', 'audience' => 'reseller_owner', 'name' => 'Package expires in 24 hours', 'description' => 'Final reminder one day before the package ends.', 'channels' => $owner, 'offset_minutes' => 1440, 'subject' => 'Your RemitOva package expires in 24 hours', 'body' => $expiring(24).' After it ends you have {{grace_hours}} hours of grace to pay before the account is suspended.', 'variables' => ['business', 'plan', 'expires_at', 'pay_url', 'support_email', 'grace_hours'], 'sort_order' => 3],
            ['code' => 'reseller_subscription_expired', 'kind' => 'reseller_subscription_expired', 'audience' => 'reseller_owner', 'name' => 'Package ended — grace period started', 'description' => 'Tells the owner the package ended and how many hours of grace remain before automatic suspension.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'RemitOva package ended — {{grace_left}} hours of grace left', 'body' => 'Hi {{business}}, your RemitOva {{plan}} package ended {{expires_at}}. You can keep working for {{grace_left}} more hours before the account is suspended. Renew now: {{pay_url}} — need help? {{support_email}}', 'variables' => ['business', 'plan', 'expires_at', 'grace_hours', 'grace_left', 'pay_url', 'support_email'], 'sort_order' => 4],
            ['code' => 'reseller_suspended', 'kind' => 'reseller_suspended', 'audience' => 'reseller_owner', 'name' => 'Account suspended', 'description' => 'Sent when the grace period ends and the platform suspends the account.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'RemitOva account suspended', 'body' => 'Hi {{business}}, your RemitOva account was suspended because the {{plan}} package was not renewed. Pay at {{pay_url}} or contact {{support_email}} to restore access.', 'variables' => ['business', 'plan', 'pay_url', 'support_email'], 'sort_order' => 5],
            ['code' => 'platform_payment_received', 'kind' => 'platform_payment_received', 'audience' => 'reseller_owner', 'name' => 'Package payment confirmed', 'description' => 'Confirms a verified M-Pesa / Paybill payment for the reseller\'s RemitOva package.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'Payment received — RemitOva {{plan}}', 'body' => 'Hi {{business}}, we received your payment of {{amount}} (ref {{reference}}). Your {{plan}} package is active until {{expires_at}}. Thank you for billing with RemitOva.', 'variables' => ['business', 'amount', 'reference', 'plan', 'expires_at'], 'sort_order' => 6],
            ['code' => 'platform_invoice_overdue', 'kind' => 'platform_invoice_overdue', 'audience' => 'reseller_owner', 'name' => 'Package invoice overdue', 'description' => 'Unpaid RemitOva invoice past its due date (once per invoice).', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'Overdue RemitOva invoice {{reference}}', 'body' => 'Hi {{business}}, RemitOva invoice {{reference}} for {{amount}} was due on {{due_at}}. Pay at {{pay_url}} to keep your account active.', 'variables' => ['business', 'reference', 'amount', 'due_at', 'pay_url'], 'sort_order' => 7],
            ['code' => 'router_offline', 'kind' => 'router_offline', 'audience' => 'reseller_owner', 'name' => 'Router offline', 'description' => 'A MikroTik stopped answering heartbeats (repeated once a day while offline).', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'Router {{router}} is offline', 'body' => 'Hi {{business}}, router {{router}} ({{host}}) stopped responding at {{since}}. Customers on that site cannot buy bundles until it is back — check its power and Internet connection.', 'variables' => ['business', 'router', 'host', 'since'], 'sort_order' => 8],
            ['code' => 'router_back_online', 'kind' => 'router_back_online', 'audience' => 'reseller_owner', 'name' => 'Router back online', 'description' => 'A router that was reported offline is responding again.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'Router {{router}} is back online', 'body' => 'Hi {{business}}, router {{router}} ({{host}}) is responding again ({{since}}). Sales can continue.', 'variables' => ['business', 'router', 'host', 'since'], 'sort_order' => 9],
            ['code' => 'daily_sales_summary', 'kind' => 'daily_sales_summary', 'audience' => 'reseller_owner', 'name' => 'Daily sales summary', 'description' => 'Payments, revenue and new customers of the day — sent after 18:00.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'RemitOva daily summary — {{date}}', 'body' => 'Hi {{business}}, on {{date}} RemitOva recorded {{payments}} payments totalling {{revenue}}, {{sessions}} bundles sold and {{customers}} new customers. Details: {{pay_url}}', 'variables' => ['business', 'date', 'payments', 'revenue', 'sessions', 'customers', 'pay_url'], 'sort_order' => 10],
            ['code' => 'weekly_sales_summary', 'kind' => 'weekly_sales_summary', 'audience' => 'reseller_owner', 'name' => 'Weekly sales summary', 'description' => 'Seven-day totals, sent on Monday morning.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'RemitOva weekly summary — {{week}}', 'body' => 'Hi {{business}}, in the last 7 days RemitOva recorded {{payments}} payments totalling {{revenue}}, {{sessions}} bundles sold and {{customers}} new customers. Details: {{pay_url}}', 'variables' => ['business', 'week', 'payments', 'revenue', 'sessions', 'customers', 'pay_url'], 'sort_order' => 11],
            ['code' => 'new_customer_registered', 'kind' => 'new_customer_registered', 'audience' => 'reseller_owner', 'name' => 'New paying customer', 'description' => 'A customer bought their first bundle on the portal.', 'channels' => $owner, 'offset_minutes' => null, 'subject' => 'New customer: {{name}}', 'body' => 'Hi {{business}}, {{name}} ({{phone}}) just bought a first bundle at {{site}}. You now have {{customers}} customers.', 'variables' => ['business', 'name', 'phone', 'site', 'customers'], 'sort_order' => 12],
            ['code' => 'payment_receipt', 'kind' => 'payment_receipt', 'audience' => 'customer', 'name' => 'Payment receipt', 'description' => 'Confirms a successful bundle payment (resellers can override the wording per event).', 'channels' => $customer, 'offset_minutes' => null, 'subject' => null, 'body' => TemplateCatalog::defaultSms('payment_receipt'), 'variables' => TemplateCatalog::variables('payment_receipt'), 'sort_order' => 13],
            ['code' => 'payment_failed', 'kind' => 'payment_failed', 'audience' => 'customer', 'name' => 'Payment failed', 'description' => 'STK push cancelled, declined or timed out — invites the customer to retry.', 'channels' => $customer, 'offset_minutes' => null, 'subject' => null, 'body' => 'Dear {{name}}, your payment of {{amount}} for {{package}} did not complete. Please try again at {{portal_url}} or pay via Paybill/Till. {{business}}', 'variables' => ['business', 'name', 'package', 'amount', 'portal_url'], 'sort_order' => 14],
            ['code' => 'session_expiring_60m', 'kind' => 'session_expiry_reminder', 'audience' => 'customer', 'name' => 'Bundle expires in 60 minutes', 'description' => 'Reminder one hour before a bundle ends.', 'channels' => $customer, 'offset_minutes' => 60, 'subject' => null, 'body' => TemplateCatalog::defaultSms('session_expiry_reminder'), 'variables' => TemplateCatalog::variables('session_expiry_reminder'), 'sort_order' => 15],
            ['code' => 'session_expiring_10m', 'kind' => 'session_expiry_reminder', 'audience' => 'customer', 'name' => 'Bundle expires in 10 minutes', 'description' => 'Final reminder ten minutes before a bundle ends.', 'channels' => $customer, 'offset_minutes' => 10, 'subject' => null, 'body' => TemplateCatalog::defaultSms('session_expiry_reminder'), 'variables' => TemplateCatalog::variables('session_expiry_reminder'), 'sort_order' => 16],
            ['code' => 'bundle_renewal_reminder_72h', 'kind' => 'subscription_renewal_reminder', 'audience' => 'customer', 'name' => 'Weekly/monthly bundle renews in 72 hours', 'description' => 'Three days before a bundle of seven days or more ends.', 'channels' => $customer, 'offset_minutes' => 4320, 'subject' => null, 'body' => TemplateCatalog::defaultSms('subscription_renewal_reminder'), 'variables' => TemplateCatalog::variables('subscription_renewal_reminder'), 'sort_order' => 17],
            ['code' => 'bundle_ended', 'kind' => 'suspension_notice', 'audience' => 'customer', 'name' => 'Bundle ended', 'description' => 'Sent when a bundle expires and the customer is back on the portal.', 'channels' => $customer, 'offset_minutes' => null, 'subject' => null, 'body' => TemplateCatalog::defaultSms('suspension_notice'), 'variables' => TemplateCatalog::variables('suspension_notice'), 'sort_order' => 18],
            ['code' => 'payment_abandoned', 'kind' => 'payment_abandoned', 'audience' => 'customer', 'name' => 'Payment prompt not completed', 'description' => 'An STK push / SnapCashPay prompt was started but not completed — nudges the customer back to the portal.', 'channels' => $customer, 'offset_minutes' => null, 'subject' => null, 'body' => 'Dear {{name}}, your {{amount}} payment for {{package}} was not completed. Pick your bundle again in seconds at {{portal_url}}. {{business}}', 'variables' => ['business', 'name', 'package', 'amount', 'portal_url'], 'sort_order' => 19],
            ['code' => 'customer_welcome', 'kind' => 'customer_welcome', 'audience' => 'customer', 'name' => 'Welcome after first purchase', 'description' => 'Thanks a first-time customer and shows where to buy the next bundle.', 'channels' => $customer, 'offset_minutes' => null, 'subject' => null, 'body' => 'Karibu {{business}}, {{name}}! Buy your next bundle in seconds at {{portal_url}} and pay with M-Pesa or SnapCashPay. Support: {{support_phone}}', 'variables' => ['business', 'name', 'portal_url', 'support_phone'], 'sort_order' => 20],
        ];
    }

    /** Insert any built-in trigger that does not exist yet (keeps admin edits). */
    public static function seed(): void
    {
        foreach (self::builtIn() as $row) {
            $exists = DB::table('notification_triggers')->where('code', $row['code'])->exists();
            if ($exists) { continue; }
            DB::table('notification_triggers')->insert([
                'code' => $row['code'], 'kind' => $row['kind'], 'audience' => $row['audience'], 'name' => $row['name'], 'description' => $row['description'],
                'channels' => json_encode($row['channels']), 'offset_minutes' => $row['offset_minutes'], 'subject' => $row['subject'], 'body' => $row['body'],
                'variables' => json_encode($row['variables']), 'enabled' => true, 'built_in' => true, 'sort_order' => $row['sort_order'], 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Enabled triggers ordered; falls back to the built-in catalogue when the table is unavailable. @return array<int, object> */
    public static function enabled(): array
    {
        try {
            return self::hydrate(DB::table('notification_triggers')->where('enabled', true)->orderBy('sort_order')->orderBy('id')->get()->all());
        } catch (Throwable) {
            return self::hydrate(array_map(static fn (array $r): object => (object)$r, self::builtIn())); // table not migrated yet
        }
    }

    /** Enabled triggers of one kind keyed by offset (null offset → 0). @return array<int, object> */
    public static function forKind(string $kind): array
    {
        $out = [];
        foreach (self::enabled() as $trigger) {
            if ($trigger->kind === $kind) { $out[(int)($trigger->offset_minutes ?? 0)] = $trigger; }
        }
        ksort($out);
        return $out;
    }

    /** The single enabled trigger of a kind (first by sort order) or null. */
    public static function first(string $kind): ?object
    {
        foreach (self::enabled() as $trigger) { if ($trigger->kind === $kind) { return $trigger; } }
        return null;
    }

    /** @param array<int, object> $rows @return array<int, object> */
    private static function hydrate(array $rows): array
    {
        return array_map(static function (object $r): object {
            $r->channels = is_array($r->channels ?? null) ? $r->channels : (json_decode((string)($r->channels ?? '[]'), true) ?: []);
            $r->variables = is_array($r->variables ?? null) ? $r->variables : (json_decode((string)($r->variables ?? '[]'), true) ?: []);
            $r->offset_minutes = isset($r->offset_minutes) && $r->offset_minutes !== null ? (int)$r->offset_minutes : null;
            $r->enabled = (bool)($r->enabled ?? true);
            return $r;
        }, $rows);
    }
}
