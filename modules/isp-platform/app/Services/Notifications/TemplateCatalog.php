<?php
namespace App\Services\Notifications;

/** Default notification templates. A reseller row in `notification_templates` overrides an event; bodies use {{placeholders}}. */
final class TemplateCatalog
{
    public const EVENTS = [
        'payment_receipt' => [
            'label' => 'Payment receipt',
            'description' => 'Sent once per succeeded payment (STK push, Paybill/Till match, voucher redemption, manual settlement).',
            'variables' => ['business', 'name', 'package', 'amount', 'reference', 'expires_at', 'portal_url'],
            'sms' => 'Hi {{name}}, karibu {{business}}! Payment of KES {{amount}} received for {{package}}. Active until {{expires_at}}. Ref {{reference}}.',
        ],
        'voucher_issued' => [
            'label' => 'Voucher delivered by SMS',
            'description' => 'Sent when an agent issues a voucher directly to a customer number.',
            'variables' => ['business', 'code', 'package', 'validity', 'expires_at', 'support_phone', 'portal_url'],
            'sms' => '{{business}} WiFi voucher {{code}} ({{package}}, {{validity}}). Enter it at the captive portal to connect. Help: {{support_phone}}',
        ],
        'session_expiry_reminder' => [
            'label' => 'Session expiring soon',
            'description' => 'Sent 60 and 10 minutes before a paid session ends.',
            'variables' => ['business', 'name', 'package', 'minutes', 'expires_at', 'portal_url'],
            'sms' => 'Hi {{name}}, your {{business}} {{package}} bundle ends in {{minutes}} min ({{expires_at}}). Top up now: {{portal_url}}',
        ],
        'suspension_notice' => [
            'label' => 'Bundle expired / suspended',
            'description' => 'Sent when a client bundle expires without a follow-up purchase.',
            'variables' => ['business', 'name', 'package', 'portal_url', 'support_phone'],
            'sms' => '{{name}}, your {{business}} {{package}} bundle has expired and the connection is paused. Buy another bundle at {{portal_url}} or call {{support_phone}}.',
        ],
        'subscription_renewal_reminder' => [
            'label' => 'Monthly plan renewal reminder',
            'description' => 'Sent three days before a bundle of seven days or more (monthly / PPPoE plans) ends.',
            'variables' => ['business', 'name', 'package', 'expires_at', 'portal_url'],
            'sms' => 'Hi {{name}}, your {{business}} {{package}} plan ends on {{expires_at}}. Renew now to stay connected: {{portal_url}}',
        ],
        'welcome' => [
            'label' => 'Welcome / login details',
            'description' => 'Sent to a client when a team member shares hotspot login details.',
            'variables' => ['business', 'name', 'username', 'password', 'package', 'expires_at', 'portal_url'],
            'sms' => 'Karibu {{business}}, {{name}}! Hotspot login — user: {{username}} password: {{password}} ({{package}}, until {{expires_at}}). Portal: {{portal_url}}',
        ],
        'loyalty_bonus' => [
            'label' => 'Loyalty bonus minutes',
            'description' => 'Sent when a customer earns bonus minutes for buying the same package again (loyalty rule on the package).',
            'variables' => ['business', 'name', 'package', 'bonus_minutes', 'expires_at'],
            'sms' => 'Asante {{name}}! {{bonus_minutes}} bonus minutes added to your {{business}} {{package}} bundle for staying with us. New expiry: {{expires_at}}',
        ],
        'referral_bonus' => [
            'label' => 'Referral bonus minutes',
            'description' => 'Sent to a customer when someone they referred makes a first purchase with their code.',
            'variables' => ['business', 'name', 'bonus_minutes', 'expires_at'],
            'sms' => 'Asante {{name}}! Someone joined {{business}} with your code - {{bonus_minutes}} bonus minutes added. New expiry: {{expires_at}}',
        ],
        'referral_welcome' => [
            'label' => 'Referral welcome minutes',
            'description' => 'Sent to a new customer who was referred, when the reseller credits a welcome bonus.',
            'variables' => ['business', 'name', 'bonus_minutes', 'expires_at'],
            'sms' => 'Karibu {{business}}, {{name}}! {{bonus_minutes}} welcome minutes added for joining with a friend code. New expiry: {{expires_at}}',
        ],
    ];

    /** @return string[] */
    public static function events(): array { return array_keys(self::EVENTS); }

    public static function label(string $event): string { return self::EVENTS[$event]['label'] ?? $event; }

    /** @return string[] */
    public static function variables(string $event): array { return self::EVENTS[$event]['variables'] ?? []; }

    public static function defaultSms(string $event): string { return self::EVENTS[$event]['sms'] ?? ''; }

    public static function defaultWhatsapp(string $event): string { return self::EVENTS[$event]['sms'] ?? ''; }

    /** Replaces {{key}} placeholders; unknown placeholders are removed so no braces leak to customers. */
    public static function render(string $body, array $vars): string
    {
        return trim((string)preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', static function (array $m) use ($vars): string {
            $value = $vars[$m[1]] ?? '';
            if (is_array($value)) { $value = implode(', ', $value); }
            if (is_bool($value)) { $value = $value ? 'yes' : 'no'; }
            return (string)$value;
        }, $body));
    }

    /** Placeholders used by a body. */
    public static function placeholders(string $body): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $body, $m);
        return array_values(array_unique($m[1]));
    }
}
