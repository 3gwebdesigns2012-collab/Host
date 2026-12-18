<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Platform-wide settings (brand, contact details, website copy, sign-in and lifecycle policy).
 *
 * One row per group in `platform_settings`; every read merges the stored values over the
 * defaults below, so a fresh installation works without any row and an unknown key is ignored.
 * Values are cached for the lifetime of the request/process.
 */
final class PlatformSettings
{
    /** Default website copy and contact details; everything here is editable by the main admin. */
    public const DEFAULTS = [
        'brand' => [
            'name' => 'RemitOva',
            'legal_name' => 'RemitOva Kenya',
            'tagline' => 'Internet billing for hotspots & WLAN operators',
            'footer_tagline' => 'Billing that keeps hotspots and WLAN networks paid.',
            'logo_path' => '',          // uploaded logo (relative to storage/app/public); empty = built-in mark
            'wordmark_accent' => 'Ova', // part of the wordmark drawn in the accent colour
            'console_label' => 'Platform owner console',
        ],
        'contact' => [
            'phone' => '+254 700 123 456',
            'whatsapp' => '+254 700 123 456',
            'email' => 'hello@netbill.co.ke',
            'support_email' => 'support@netbill.co.ke',
            'sales_email' => 'sales@netbill.co.ke',
            'address' => 'Nairobi, Kenya',
            'hours' => 'Mon–Sat, 8am–8pm EAT',
            'network_status' => 'Online',
            'facebook' => '', 'x' => '', 'instagram' => '', 'linkedin' => '',
            'paybill' => '', 'till' => '',
        ],
        'auth' => [
            // Account verification codes are e-mail-only unless the main admin explicitly enables SMS delivery.
            'otp_sms_enabled' => false,
            // When enabled, OTP tries active platform SMS providers in randomized order and falls back to e-mail if none accepts.
            // A known empty balance skips that provider; an unavailable balance does not block the send attempt.
            'verification_required' => true,
            // Administrators sign in with e-mail + password by default and switch on two-factor for their own
            // account (console → Administrator security). Turn this on to force every administrator through enrolment.
            'admin_2fa_required' => false,
        ],
        'payments' => [
            // Where resellers send bank transfers / cash equivalents; shown in the console next to the gateways.
            'bank_name' => '',
            'account_name' => '',
            'account_number' => '',
            'manual_payment_note' => 'Send the M-Pesa code or bank receipt to the RemitOva team on WhatsApp or e-mail; your package is activated once the payment is confirmed.',
        ],
        'lifecycle' => [
            'grace_hours' => 72,          // hours an expired reseller keeps working before automatic suspension
            'auto_suspend' => true,       // false: expired resellers are never suspended automatically
            'trial_days' => 14,
        ],
        'security' => [
            // Payment-security (196–219): gateway callback allow-list, brute-force lockout, audit hash chain, sandbox.
            'gateway_ip_allowlist' => [],          // one IP or CIDR per line; empty = accept callbacks from any IP
            'gateway_allowlist_enforce' => false,  // true: callbacks from other IPs are rejected; false: flagged only
            'brute_force_lockout' => true,
            'brute_force_attempts' => 10,
            'lockout_minutes' => 15,
            'audit_hash_chain' => false,          // true: every audit row links to the previous one (tamper evidence)
            'session_lifetime_minutes' => 60 * 12,
            'webhook_signature_required' => false,
            'sandbox_mode' => false,               // platform-wide demo mode: payments are simulated, never collected
        ],
        'localisation' => [
            'default_language' => 'en',
            'supported_languages' => ['en', 'sw'],
            'default_currency' => 'KES',
            'tax_enabled' => false,
            'tax_name' => 'VAT',
            'tax_rate_bps' => 1600,
            'timezone' => 'Africa/Nairobi',
        ],
        'status_page' => [
            'enabled' => true,
            'title' => 'Platform status',
            'note' => 'Live health of the billing platform, payment gateways and the reseller console.',
            'auto_checks' => true,
        ],
        'seo' => [
            'home_title' => 'RemitOva — Internet billing for hotspots & WLAN operators in Kenya',
            'home_description' => 'RemitOva bills hotspot and WLAN customers automatically: M-Pesa STK Push, SnapCashPay, Paystack, PayHero, Kopo Kopo and Airtel Money payments switch MikroTik access on instantly, with vouchers, SMS and WhatsApp receipts, eTIMS invoices and reports.',
            'blog_title' => 'Blog',
            'blog_description' => 'Product news, network billing advice and practical guides for hotspot and WLAN operators.',
        ],
        'external_code' => [
            'google_analytics_id' => '',
            'external_scripts' => [],
            'connect_origins' => [],
            'frame_origins' => [],
            'head_js' => '',
            'body_js' => '',
        ],
        'email_branding' => [
            'website_url' => '',
            'accent_color' => '#f1a33a',
            'footer_note' => '',
            'footer_links' => [
                ['Privacy policy', '/privacy'],
                ['Terms of service', '/terms'],
                ['Contact support', '/contact'],
            ],
            'unsubscribe_enabled' => true,
            'unsubscribe_label' => 'Unsubscribe',
        ],
        'content' => [
            'hero_eyebrow' => "KENYA'S HOTSPOT & WLAN BILLING PLATFORM",
            'hero_title' => 'Bill. Connect.',
            'hero_accent' => 'Get paid.',
            'hero_lead' => 'RemitOva is the billing engine behind your hotspot or WLAN business: customers pick a bundle on your branded portal, pay with M-Pesa, SnapCashPay, Airtel Money or card, and your MikroTik router lets them online the moment the money lands — day or night, no attendant needed.',
            'hero_checks' => [
                'M-Pesa STK Push, SnapCashPay, Paystack, PayHero, Kopo Kopo and Airtel Money collections',
                'Automatic MikroTik hotspot and PPPoE access the second a payment confirms',
                'Branded captive portal, printed vouchers and reseller packages you control',
                'SMS and WhatsApp receipts, eTIMS-ready invoices and revenue reports',
            ],
            'hero_primary_cta_label' => 'See billing packages',
            'hero_primary_cta_href' => '/packages',
            'hero_secondary_cta_label' => 'How it works',
            'hero_secondary_cta_href' => '/features',
            'hero_caption' => 'PAID IN SECONDS.|ONLINE.',   // text before | is plain, after | is bold
            // "pairs" fields are lists of strings (icon || text) — the same shape the admin API validates.
            'ribbon' => [
                ['ϟ', 'M-Pesa & SnapCashPay'],
                ['▣', 'Automatic router access'],
                ['▥', 'Live revenue reports'],
                ['♧', 'SMS & WhatsApp receipts'],
                ['✓', 'Secure & reliable'],
            ],
            'services_eyebrow' => 'ONE CONNECTED EXPERIENCE',
            'services_title' => 'Billing services for every network',
            'services_lead' => 'Everything a hotspot or WLAN operator needs to sell internet: payments, access, vouchers, receipts and reports — in one console.',
            'packages_eyebrow' => 'INTERNET BILLING PACKAGES',
            'packages_title' => 'Billing packages that grow with your network',
            'packages_lead' => 'Pay a flat monthly or annual fee per package. No revenue share, no hidden charges — switch packages whenever your network grows.',
            'billing_eyebrow' => 'BILLING & PAYMENTS',
            'billing_title' => 'Easy. Secure. Convenient.',
            'billing_lead' => 'Customers pay your Paybill, Till, SnapCashPay wallet, card or bank account from the portal; RemitOva reconciles every shilling and switches access on automatically.',
            'billing_cta_label' => 'See payment methods',
            'billing_cta_href' => '/billing',
            'billing_card_title' => 'Payments made simple',
            'billing_card_text' => 'One checkout for M-Pesa, SnapCashPay, Airtel Money, cards and bank transfers.',
            'pay_methods' => ['M-Pesa', 'SnapCashPay', 'Airtel Money', 'Card', 'Bank'],
            'why_eyebrow' => 'BUILT FOR OPERATORS',
            'why_title' => 'Why operators choose RemitOva',
            'why_lead' => 'Designed in Nairobi for cyber cafés, estates, hostels, hotels, matatu Wi-Fi and small ISPs that need payments and access to run themselves.',
            'why_cards' => [
                ['⚡', 'Zero-attendance sales', 'Customers buy, pay and get online without calling you.'],
                ['▣', 'Every shilling reconciled', 'STK, Paybill, Till and SnapCashPay payments matched to sessions.'],
                ['♧', 'Receipts that reach them', 'SMS and WhatsApp confirmations with your brand and support line.'],
                ['✓', 'Reports you can trust', 'Revenue, usage and tax-ready exports for KRA eTIMS.'],
            ],
            'faq' => [
                ['What exactly does RemitOva bill?', 'RemitOva bills your customers for internet access on your hotspot or WLAN network. You create bundles (minutes, hours, days, GB or monthly plans), customers pay on your portal, and RemitOva grants the access on your MikroTik router. RemitOva itself is paid by you through one of the billing packages above.'],
                ['Which payment methods can my customers use?', 'M-Pesa STK Push, M-Pesa Paybill and Till, SnapCashPay, Airtel Money, Visa and Mastercard, and bank transfer through aggregators such as Paystack, PayHero, Kopo Kopo and IntaSend. You enable only the ones you have credentials for.'],
                ['Do I need a MikroTik router?', 'For automatic access yes — any RouterOS v6 or v7 router with the hotspot or PPPoE service. Without a router you can still sell vouchers and record payments manually.'],
                ['What happens when a customer\'s bundle expires?', 'The router ends the session and the customer is taken back to your portal to pick another bundle. They can pay again in seconds without asking for help.'],
                ['Is there a free trial?', 'Yes. Every new account starts with a 14-day trial of the Growth package so you can connect a router and sell real bundles before paying anything.'],
                ['What happens if my own RemitOva package expires?', 'We remind you 72, 48 and 24 hours before expiry by SMS and e-mail. After expiry you keep a 72-hour grace period to pay; only then is the account suspended. Paying reactivates it instantly.'],
                ['Can I brand the portal with my own name and logo?', 'Yes. Choose one of the captive portal templates, upload your logo, set your colours, phone number and support message. Your customers never see RemitOva.'],
                ['How do I contact support?', 'Use the phone, WhatsApp or e-mail on this page, or open a ticket from your console.'],
            ],
            'cta_title' => 'Ready to bill your network?',
            'cta_lead' => 'Start your free trial or talk to us about the right billing package.',
            'cta_label' => 'Start free trial',
            'cta_href' => '/register',
        ],
    ];

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $cache = null;

    /** Merged values of one group (stored over defaults). @return array<string,mixed> */
    public static function get(string $group): array
    {
        $all = self::all();
        return $all[$group] ?? [];
    }

    /** All groups merged with defaults. @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        if (self::$cache !== null) { return self::$cache; }
        $rows = [];
        try { $rows = DB::table('platform_settings')->get(['group', 'value']); } catch (Throwable) { $rows = []; }
        $stored = [];
        foreach ($rows as $row) { $decoded = json_decode((string)$row->value, true); if (is_array($decoded)) { $stored[(string)$row->group] = $decoded; } }
        $merged = self::DEFAULTS;
        foreach ($merged as $group => $defaults) {
            foreach (array_intersect_key($stored[$group] ?? [], $defaults) as $key => $value) {
                if (is_array($defaults[$key])) {
                    $merged[$group][$key] = is_array($value) ? $value : $defaults[$key];
                } else {
                    $merged[$group][$key] = is_scalar($value) ? $value : $defaults[$key];
                }
            }
        }
        return self::$cache = $merged;
    }

    /** One value of a group. */
    public static function value(string $group, string $key, mixed $default = null): mixed
    {
        $values = self::get($group);
        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    /** Whether every administrator must enrol two-factor authentication before the console opens. */
    public static function admin2faRequired(): bool
    {
        return (bool)self::value('auth', 'admin_2fa_required', false);
    }

    /** Whether an administrator account may use the console: enrolled, or two-factor is not mandatory on this platform. */
    public static function admin2faSatisfied(?bool $enabled): bool
    {
        return (bool)$enabled || !self::admin2faRequired();
    }

    /** Whether account verification codes may be sent by SMS. */
    public static function otpSmsEnabled(): bool
    {
        return (bool)self::value('auth', 'otp_sms_enabled', false);
    }

    /** Whether account verification codes are required at sign-up/sign-in. */
    public static function verificationRequired(): bool
    {
        return (bool)self::value('auth', 'verification_required', true);
    }

    /** Grace period (hours) an expired reseller keeps working before automatic suspension. */
    public static function graceHours(): int
    {
        return max(0, min(24 * 30, (int)self::value('lifecycle', 'grace_hours', 72)));
    }

    public static function autoSuspend(): bool
    {
        return (bool)self::value('lifecycle', 'auto_suspend', true);
    }

    /** Trial length granted to new resellers. */
    public static function trialDays(): int
    {
        return max(0, min(90, (int)self::value('lifecycle', 'trial_days', 14)));
    }

    /**
     * Persist a group. Only keys that exist in the defaults are accepted; unknown keys are dropped so a
     * stale client cannot smuggle arbitrary data in. Returns the merged group.
     * @return array<string,mixed>
     */
    public static function put(string $group, array $values, ?int $actorId = null): array
    {
        abort_unless(array_key_exists($group, self::DEFAULTS), 404, 'Unknown settings group.');
        $current = self::get($group);
        $next = [];
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $current)) { continue; }
            $next[$key] = is_array($current[$key]) && !is_array($value) ? $current[$key] : $value;
        }
        $merged = array_merge($current, $next);
        foreach (self::DEFAULTS[$group] as $key => $default) {
            if (is_array($default) && isset($merged[$key]) && !is_array($merged[$key])) { $merged[$key] = $default; }
            if (!is_array($default) && isset($merged[$key]) && !is_scalar($merged[$key])) { $merged[$key] = $default; }
        }
        DB::table('platform_settings')->updateOrInsert(['group' => $group], ['value' => json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'updated_by' => $actorId, 'updated_at' => now(), 'created_at' => now()]);
        self::$cache = null;
        return self::get($group);
    }

    /** Drop the per-process cache (tests, long-running workers). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * Field schema for the admin settings form: label, input type and hint per key.
     * @return array<string,array<string,array<string,string>>>
     */
    public static function schema(): array
    {
        $text = static fn(string $label, string $hint = ''): array => ['type' => 'text', 'label' => $label, 'hint' => $hint];
        $area = static fn(string $label, string $hint = ''): array => ['type' => 'textarea', 'label' => $label, 'hint' => $hint];
        $lines = static fn(string $label, string $hint = ''): array => ['type' => 'lines', 'label' => $label, 'hint' => $hint];
        $pairs = static fn(string $label, string $hint = ''): array => ['type' => 'pairs', 'label' => $label, 'hint' => $hint];
        $bool = static fn(string $label, string $hint = ''): array => ['type' => 'boolean', 'label' => $label, 'hint' => $hint];
        $number = static fn(string $label, string $hint = ''): array => ['type' => 'number', 'label' => $label, 'hint' => $hint];
        return [
            'brand' => [
                'name' => $text('Brand name', 'Shown in the header, footer, titles and receipts.'),
                'legal_name' => $text('Legal / registered name'),
                'tagline' => $text('Tagline', 'One line under the wordmark.'),
                'footer_tagline' => $text('Footer summary'),
                'wordmark_accent' => $text('Wordmark accent', 'Part of the name drawn in the accent colour, e.g. Ova.'),
                'console_label' => $text('Admin console label'),
                'logo_path' => ['type' => 'logo', 'label' => 'Logo', 'hint' => 'PNG, JPG, SVG or WebP up to 2 MB. Empty = built-in mark.'],
            ],
            'contact' => [
                'phone' => $text('Phone', 'Shown in the top bar, footer and contact page.'),
                'whatsapp' => $text('WhatsApp number'),
                'email' => $text('General e-mail'),
                'support_email' => $text('Support e-mail'),
                'sales_email' => $text('Sales e-mail'),
                'address' => $text('Office / location'),
                'hours' => $text('Support hours'),
                'network_status' => $text('Network status label'),
                'facebook' => $text('Facebook URL'), 'x' => $text('X (Twitter) URL'), 'instagram' => $text('Instagram URL'), 'linkedin' => $text('LinkedIn URL'),
                'paybill' => $text('M-Pesa Paybill number', 'Shown on the billing page.'), 'till' => $text('M-Pesa Till / Buy Goods number'),
            ],
            'auth' => [
                'otp_sms_enabled' => $bool('Send account verification codes by SMS', 'Off by default: codes are sent by e-mail only. When enabled, active platform SMS senders are tried first and e-mail is used if no SMS provider accepts the handoff.'),
                'verification_required' => $bool('Require account verification codes', 'ON by default. Codes are sent by e-mail unless SMS delivery is enabled above.'),
                'admin_2fa_required' => $bool('Require administrator two-factor authentication', 'Off by default: administrators sign in with e-mail and password and can switch on two-factor for their own account under Security. When on, every administrator must enrol an authenticator app at the next sign-in before the console opens.'),
            ],
            'payments' => [
                'bank_name' => $text('Bank name', 'Where resellers pay by bank transfer; shown in their console.'),
                'account_name' => $text('Bank account name'),
                'account_number' => $text('Bank account number'),
                'manual_payment_note' => $area('Manual payment instructions', 'Shown next to the bank details when a reseller chooses bank transfer or cash.'),
            ],
            'lifecycle' => [
                'grace_hours' => $number('Grace period after package expiry (hours)', 'Minimum 72 recommended. Resellers keep working this long after expiry before automatic suspension.'),
                'auto_suspend' => $bool('Suspend automatically when the grace period ends'),
                'trial_days' => $number('Trial length for new resellers (days)'),
            ],
            'security' => [
                'gateway_ip_allowlist' => $lines('Gateway callback IP allow-list', 'One IP address or CIDR per line (e.g. 41.90.0.0/16). Empty accepts callbacks from any IP.'),
                'gateway_allowlist_enforce' => $bool('Reject callbacks from other IPs', 'Off: out-of-list callbacks are recorded and flagged but still processed when their signature verifies.'),
                'brute_force_lockout' => $bool('Lock accounts after repeated failed sign-ins', 'Applies to the reseller sign-in and the administrator sign-in.'),
                'brute_force_attempts' => $number('Failed attempts before lockout'),
                'lockout_minutes' => $number('Lockout length (minutes)'),
                'audit_hash_chain' => $bool('Hash-chain the activity log', 'Each new audit row stores the hash of the previous one so deleted or edited rows are detectable.'),
                'session_lifetime_minutes' => $number('Console session lifetime (minutes)', 'Sign-in tokens older than this must be renewed.'),
                'webhook_signature_required' => $bool('Reject unsigned payment webhooks', 'Only turn on once every gateway sends verifiable signatures.'),
                'sandbox_mode' => $bool('Platform sandbox mode', 'Demonstration mode: checkouts are simulated and recorded as sandbox transactions; nothing is collected.'),
            ],
            'localisation' => [
                'default_language' => $text('Default language', 'BCP-47 tag used when a visitor sends no language preference.'),
                'supported_languages' => $lines('Supported languages', 'One BCP-47 tag per line, e.g. en, sw.'),
                'default_currency' => $text('Default currency', 'ISO 4217 code, e.g. KES.'),
                'tax_enabled' => $bool('Charge tax on bundles'),
                'tax_name' => $text('Tax name shown on receipts'),
                'tax_rate_bps' => $number('Tax rate (basis points)', '1600 = 16%.'),
                'timezone' => $text('Reporting timezone'),
            ],
            'status_page' => [
                'enabled' => $bool('Publish the public status page'),
                'title' => $text('Status page title'),
                'note' => $area('Status page introduction'),
                'auto_checks' => $bool('Run live health checks on the status page'),
            ],
            'seo' => [
                'home_title' => $text('Home page title'),
                'home_description' => $area('Home page description (search engines)'),
                'blog_title' => $text('Blog index title'),
                'blog_description' => $area('Blog index description (search engines)'),
            ],
            'external_code' => [
                'google_analytics_id' => $text('Google Analytics 4 measurement ID', 'Optional GA4 measurement ID, for example G-ABC1234567. The script is generated automatically.'),
                'external_scripts' => $lines('External script URLs', 'One HTTPS JavaScript URL per line. For chat widgets, add their vendor bootstrap URL here.'),
                'connect_origins' => $lines('CSP connect origins', 'Optional HTTPS origins for analytics beacons, chat APIs or WebSockets. Use one origin per line, e.g. https://api.example.com.'),
                'frame_origins' => $lines('CSP frame origins', 'Optional HTTPS origins that a trusted chat script embeds. Use one origin per line.'),
                'head_js' => $area('Trusted JavaScript for the public-site head', 'JavaScript only, without <script> tags. It runs on public pages with a CSP nonce; do not paste code you do not trust.'),
                'body_js' => $area('Trusted JavaScript before the public-site footer', 'JavaScript only, without <script> tags. It runs on public pages with a CSP nonce; do not paste code you do not trust.'),
            ],
            'email_branding' => [
                'website_url' => $text('Website URL shown in email', 'Absolute public URL, for example https://example.com. Leave empty to use the application URL.'),
                'accent_color' => $text('Email accent colour', 'Six-digit hex colour, for example #f1a33a.'),
                'footer_note' => $text('Email footer note', 'Optional short contact or legal line; otherwise the shared brand footer tagline is used.'),
                'footer_links' => $pairs('Footer links', 'One entry per line as: label || URL'),
                'unsubscribe_enabled' => $bool('Show secure unsubscribe link', 'The link contains an encrypted recipient token, not the recipient email address.'),
                'unsubscribe_label' => $text('Unsubscribe link label'),
            ],
            'content' => [
                'hero_eyebrow' => $text('Hero eyebrow'), 'hero_title' => $text('Hero title (first line)'), 'hero_accent' => $text('Hero accent (second line)'),
                'hero_lead' => $area('Hero lead paragraph'),
                'hero_checks' => $lines('Hero checklist', 'One item per line (up to 4).'),
                'hero_primary_cta_label' => $text('Primary button label'), 'hero_primary_cta_href' => $text('Primary button link'),
                'hero_secondary_cta_label' => $text('Secondary button label'), 'hero_secondary_cta_href' => $text('Secondary button link'),
                'hero_caption' => $text('Hero caption', 'Use | to mark where the bold part starts.'),
                'ribbon' => $pairs('Benefit ribbon', 'One item per line as: icon || text'),
                'services_eyebrow' => $text('Services eyebrow'), 'services_title' => $text('Services heading'), 'services_lead' => $area('Services lead'),
                'packages_eyebrow' => $text('Packages eyebrow'), 'packages_title' => $text('Packages heading'), 'packages_lead' => $area('Packages lead'),
                'billing_eyebrow' => $text('Billing band eyebrow'), 'billing_title' => $text('Billing band heading'), 'billing_lead' => $area('Billing band text'),
                'billing_cta_label' => $text('Billing button label'), 'billing_cta_href' => $text('Billing button link'),
                'billing_card_title' => $text('Payment card title'), 'billing_card_text' => $area('Payment card text'),
                'pay_methods' => $lines('Payment method chips', 'One per line.'),
                'why_eyebrow' => $text('Why section eyebrow'), 'why_title' => $text('Why section heading'), 'why_lead' => $area('Why section lead'),
                'why_cards' => $pairs('Why section cards', 'One card per line as: icon || title || body'),
                'faq' => $pairs('Frequently asked questions', 'One per line as: question || answer'),
                'cta_title' => $text('CTA heading'), 'cta_lead' => $area('CTA text'), 'cta_label' => $text('CTA button label'), 'cta_href' => $text('CTA button link'),
            ],
        ];
    }
}
