<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent core seeder for database-backed Settings (General, SMTP, SMS, Social Logins,
 * AI Providers, Payments, SEO, Security, Integrations), editable CMS Pages, Roles & Permissions,
 * Sample Careers, Coupons, and Starter SMS Audit Logs (for 3-per-page pagination preview).
 *
 * Safe to run automatically on EVERY subsequent deployment (`insertOrIgnore` never overwrites admin edits!).
 */
class SettingsAndCmsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        // 1. Default Database Settings (insertOrIgnore preserves admin edits on re-deploy!)
        $settings = [
            // General
            ['general', 'general.site_name', env('APP_NAME', 'Remitova'), 'string', false, true, 'Site Name', 'Public brand name displayed in navbar, footer & emails'],
            ['general', 'general.tagline', 'Innovate. Develop. Dominate.', 'string', false, true, 'Tagline', 'Brand tagline beneath logo'],
            ['general', 'general.app_url', env('APP_URL', 'https://remitova.co.ke'), 'string', false, true, 'Website URL / Domain', 'Primary canonical domain URL'],
            ['general', 'general.phone', env('REMITOVA_SUPPORT_PHONE', ''), 'string', false, true, 'Support Phone', 'Displayed in top bar & footer'],
            ['general', 'general.email', 'hello@remitova.com', 'string', false, true, 'Support Email', 'Public contact email address'],
            ['brand', 'brand.trade_name', 'Remitova', 'string', false, true, 'Trade / Brand Name', 'Website display brand name (e.g. Remitova)'],
            ['brand', 'brand.tagline', 'Innovate. Develop. Dominate.', 'string', false, true, 'Brand Tagline', 'Public tagline shown in brand areas'],
            ['brand', 'brand.about_short', 'Remitova brings Digital Services, infrastructure and business operations together for organizations.', 'text', false, true, 'Short Company Description', 'Public company description used in shared site components'],
            ['brand', 'brand.company_legal_name', 'Remitova Technologies Limited', 'string', false, true, 'Trading / Legal Company Name', 'Displayed automatically in website footer, emails & PDFs'],
            ['brand', 'brand.registration_number', '', 'string', false, true, 'Company Registration Number', 'Official BRS / CR12 registration number displayed in website footer'],
            ['brand', 'brand.logo_path', '/images/logos/remitova-logo.png', 'string', false, true, 'Light Background Logo Path', 'Default header/document logo'],
            ['brand', 'brand.logo_dark_path', '/images/logos/remitova-logo-dark.png', 'string', false, true, 'Dark Background Logo Path', 'Default footer/sidebar logo'],
            ['brand', 'brand.favicon_path', '/images/logos/remitova-favicon.svg', 'string', false, true, 'Favicon Path', 'Browser tab & PWA icon'],
            ['general', 'general.whatsapp', env('REMITOVA_WHATSAPP', ''), 'string', false, true, 'WhatsApp Number', 'International digits without + sign'],
            ['general', 'general.address', env('REMITOVA_ADDRESS', 'Nairobi, Kenya'), 'string', false, true, 'Head Office Address', 'Registered or office address shown on public company pages'],
            ['general', 'general.timezone', 'Africa/Nairobi', 'string', false, false, 'Timezone', 'Default application timezone'],
            ['general', 'general.default_currency', 'USD', 'string', false, true, 'Default Currency', 'USD is the base price currency; local display currency is selected by tenant/geography.'],
            ['general', 'general.usd_rate', (string) env('KENYA_USD_EXCHANGE_RATE', ''), 'string', false, true, 'KES per 1 USD', 'Conversion rate for currency switcher'],
            ['general', 'general.announcement_banner', '', 'string', false, true, 'Top Announcement Banner', 'Optional site-wide promo banner (leave blank to hide)'],
            ['general', 'general.maintenance_mode', '0', 'boolean', false, false, 'Maintenance Mode Notice', 'Toggle banner or planned maintenance notice'],
            ['general', 'press.empty_state', 'Announcements will appear here when published.', 'text', false, true, 'Press Empty State Copy', 'Displayed when there are no press releases'],
            ['general', 'press.contact_label', 'For media enquiries, contact', 'string', false, true, 'Press Contact Label', 'Displayed before the configured support email'],

            // Email SMTP
            ['smtp', 'smtp.mailer', env('MAIL_MAILER', 'smtp'), 'string', false, false, 'Mail Driver', 'smtp, log, postmark, ses'],
            ['smtp', 'smtp.host', env('MAIL_HOST', 'smtp.hostinger.com'), 'string', false, false, 'SMTP Host', 'e.g. smtp.hostinger.com'],
            ['smtp', 'smtp.port', (string) env('MAIL_PORT', '465'), 'integer', false, false, 'SMTP Port', '465 (SSL) or 587 (TLS)'],
            ['smtp', 'smtp.username', env('MAIL_USERNAME', ''), 'string', false, false, 'SMTP Username', 'Full Hostinger mailbox email'],
            ['smtp', 'smtp.password', env('MAIL_PASSWORD', ''), 'secret', true, false, 'SMTP Password', 'Stored encrypted in database'],
            ['smtp', 'smtp.encryption', env('MAIL_ENCRYPTION', 'ssl'), 'string', false, false, 'Encryption', 'ssl, tls, or none'],
            ['smtp', 'smtp.from_address', env('MAIL_FROM_ADDRESS', 'hello@remitova.com'), 'string', false, false, 'From Email', 'Sender email address'],
            ['smtp', 'smtp.from_name', env('APP_NAME', 'Remitova'), 'string', false, false, 'From Name', 'Sender display name'],

            // SMS Providers (Vertext + Africa's Talking + Twilio fallback)
            ['sms', 'sms.active_provider', env('SMS_ACTIVE_PROVIDER', 'vertext'), 'string', false, false, 'Active SMS Provider', 'vertext or africastalking — active for both single & bulk SMS (OTP always uses single endpoint)'],
            ['sms', 'sms.vertext_api_key', env('VERTEXT_API_KEY', ''), 'secret', true, false, 'Vertext X-API-Key', 'Used for /v1/sms/send, /v1/sms/bulk, and /v1/sms/balance'],
            ['sms', 'sms.vertext_base_url', env('VERTEXT_BASE_URL', 'https://api.vertext.co.ke/v1'), 'string', false, false, 'Vertext API Base URL', 'Default: https://api.vertext.co.ke/v1'],
            ['sms', 'sms.at_username', env('AFRICASTALKING_USERNAME', 'sandbox'), 'string', false, false, "Africa's Talking Username", 'sandbox or your production username'],
            ['sms', 'sms.at_api_key', env('AFRICASTALKING_API_KEY', ''), 'secret', true, false, "Africa's Talking API Key", 'Stored encrypted in database'],
            ['sms', 'sms.at_sender_id', env('AFRICASTALKING_SENDER_ID', ''), 'string', false, false, "Africa's Talking Sender ID", 'Optional approved alphanumeric sender ID'],
            ['sms', 'sms.twilio_fallback_enabled', '0', 'boolean', false, false, 'Enable Twilio Fallback', 'Automatically try Twilio if primary SMS fails'],
            ['sms', 'sms.twilio_sid', env('TWILIO_SID', ''), 'string', false, false, 'Twilio Account SID', 'Optional fallback SMS SID'],
            ['sms', 'sms.twilio_token', env('TWILIO_TOKEN', ''), 'secret', true, false, 'Twilio Auth Token', 'Stored encrypted in database'],
            ['sms', 'sms.twilio_from', env('TWILIO_FROM', ''), 'string', false, false, 'Twilio From Number', 'E.164 Twilio sender phone'],

            // Social Logins (Admin edits all!)
            ['social_login', 'social.google_enabled', '0', 'boolean', false, true, 'Enable Google Login', 'Show Sign in with Google button'],
            ['social_login', 'social.google_client_id', env('GOOGLE_CLIENT_ID', ''), 'string', false, false, 'Google Client ID', 'From Google Cloud Console'],
            ['social_login', 'social.google_client_secret', env('GOOGLE_CLIENT_SECRET', ''), 'secret', true, false, 'Google Client Secret', 'Stored encrypted'],
            ['social_login', 'social.google_redirect_uri', '{url}/auth/google/callback', 'string', false, false, 'Google Callback URL', 'Register in Google Console ({url} resolves dynamically to the active domain)'],

            ['social_login', 'social.facebook_enabled', '0', 'boolean', false, true, 'Enable Facebook Login', 'Show Sign in with Facebook button'],
            ['social_login', 'social.facebook_client_id', env('FACEBOOK_CLIENT_ID', ''), 'string', false, false, 'Facebook App ID', 'From Meta for Developers'],
            ['social_login', 'social.facebook_client_secret', env('FACEBOOK_CLIENT_SECRET', ''), 'secret', true, false, 'Facebook App Secret', 'Stored encrypted'],
            ['social_login', 'social.facebook_redirect_uri', '{url}/auth/facebook/callback', 'string', false, false, 'Facebook Callback URL', 'Register in Meta App settings ({url} resolves dynamically to the active domain)'],

            ['social_login', 'social.apple_enabled', '0', 'boolean', false, true, 'Enable Apple Sign-In', 'Show Sign in with Apple button'],
            ['social_login', 'social.apple_client_id', env('APPLE_CLIENT_ID', ''), 'string', false, false, 'Apple Services ID', 'From Apple Developer Portal'],
            ['social_login', 'social.apple_client_secret', env('APPLE_CLIENT_SECRET', ''), 'secret', true, false, 'Apple Client Secret / Key', 'Stored encrypted'],
            ['social_login', 'social.apple_redirect_uri', '{url}/auth/apple/callback', 'string', false, false, 'Apple Callback URL', 'Register in Apple Developer Portal ({url} resolves dynamically to the active domain)'],

            // AI Providers (Admin sets all!)
            ['ai_providers', 'ai.active_provider', env('AI_ACTIVE_PROVIDER', 'openai'), 'string', false, false, 'Active AI Text Provider', 'openai, anthropic, or gemini'],
            ['ai_providers', 'ai.openai_enabled', '1', 'boolean', false, false, 'Enable OpenAI', 'GPT-4o / GPT-4o-mini for approved content and assistant features'],
            ['ai_providers', 'ai.openai_api_key', env('OPENAI_API_KEY', ''), 'secret', true, false, 'OpenAI API Key', 'Stored encrypted'],
            ['ai_providers', 'ai.openai_model', env('OPENAI_MODEL', 'gpt-4o-mini'), 'string', false, false, 'OpenAI Model', 'e.g. gpt-4o or gpt-4o-mini'],
            ['ai_providers', 'ai.anthropic_enabled', '0', 'boolean', false, false, 'Enable Anthropic Claude', 'Claude models for editorial & summarization'],
            ['ai_providers', 'ai.anthropic_api_key', env('ANTHROPIC_API_KEY', ''), 'secret', true, false, 'Anthropic API Key', 'Stored encrypted'],
            ['ai_providers', 'ai.anthropic_model', env('ANTHROPIC_MODEL', 'claude-3-5-sonnet-latest'), 'string', false, false, 'Anthropic Model', 'e.g. claude-3-5-sonnet-latest'],
            ['ai_providers', 'ai.gemini_enabled', '0', 'boolean', false, false, 'Enable Google Gemini', 'Gemini Flash / Pro'],
            ['ai_providers', 'ai.gemini_api_key', env('GEMINI_API_KEY', ''), 'secret', true, false, 'Google Gemini API Key', 'Stored encrypted'],
            ['ai_providers', 'ai.gemini_model', env('GEMINI_MODEL', 'gemini-2.0-flash'), 'string', false, false, 'Gemini Model', 'e.g. gemini-2.0-flash'],
            ['ai_providers', 'ai.replicate_enabled', '0', 'boolean', false, false, 'Enable Replicate (Image AI)', 'Background removal, upscaling & denoise'],
            ['ai_providers', 'ai.replicate_api_key', env('REPLICATE_API_KEY', ''), 'secret', true, false, 'Replicate API Token', 'Stored encrypted'],
            ['ai_providers', 'ai.google_vision_enabled', '0', 'boolean', false, false, 'Enable Google Vision API', 'Document OCR and image safety checks'],
            ['ai_providers', 'ai.google_vision_api_key', env('GOOGLE_VISION_API_KEY', ''), 'secret', true, false, 'Google Vision API Key', 'Stored encrypted'],

            // Payments
            ['payments', 'payments.mpesa_env', env('MPESA_ENV', 'sandbox'), 'string', false, false, 'M-Pesa Environment', 'sandbox or production'],
            ['payments', 'payments.mpesa_shortcode', env('MPESA_SHORTCODE', '174379'), 'string', false, false, 'M-Pesa Paybill / Shortcode', 'Daraja Business Shortcode'],
            ['payments', 'payments.mpesa_consumer_key', env('MPESA_CONSUMER_KEY', ''), 'secret', true, false, 'M-Pesa Consumer Key', 'Daraja app consumer key'],
            ['payments', 'payments.mpesa_consumer_secret', env('MPESA_CONSUMER_SECRET', ''), 'secret', true, false, 'M-Pesa Consumer Secret', 'Daraja app consumer secret'],
            ['payments', 'payments.mpesa_passkey', env('MPESA_PASSKEY', ''), 'secret', true, false, 'M-Pesa Lipa na M-Pesa Passkey', 'Daraja STK passkey'],
            ['payments', 'payments.stripe_key', env('STRIPE_KEY', ''), 'string', false, false, 'Stripe Publishable Key', 'pk_live_... or pk_test_...'],
            ['payments', 'payments.stripe_secret', env('STRIPE_SECRET', ''), 'secret', true, false, 'Stripe Secret Key', 'sk_live_... or sk_test_...'],
            ['payments', 'payments.paypal_mode', env('PAYPAL_MODE', 'sandbox'), 'string', false, false, 'PayPal Mode', 'sandbox or live'],
            ['payments', 'payments.paypal_client_id', env('PAYPAL_CLIENT_ID', ''), 'string', false, false, 'PayPal Client ID', 'REST app client ID'],
            ['payments', 'payments.paypal_secret', env('PAYPAL_SECRET', ''), 'secret', true, false, 'PayPal Secret', 'Stored encrypted'],
            ['payments', 'payments.vat_rate', '16', 'integer', false, true, 'Kenya VAT (%)', 'Standard 16% VAT applied to invoices'],

            // SEO & Analytics
            ['seo', 'seo.default_title', 'Remitova — Digital Services, Hosting & Domains', 'string', false, true, 'Default Meta Title', 'Fallback SEO title (≤60 chars recommended)'],
            ['seo', 'seo.default_description', 'Digital services, hosting, domain management and business operations from Remitova.', 'text', false, true, 'Default Meta Description', 'Fallback meta description (≤155 chars)'],
            ['seo', 'seo.ga4_id', '', 'string', false, true, 'Google Analytics 4 ID', 'e.g. G-XXXXXXXXXX'],
            ['seo', 'seo.gtm_id', '', 'string', false, true, 'Google Tag Manager ID', 'e.g. GTM-XXXXXXX'],
            ['seo', 'seo.fb_pixel_id', '', 'string', false, true, 'Facebook Pixel ID', 'Meta Pixel tracking ID'],
            ['seo', 'seo.google_verification', '', 'string', false, true, 'Google Search Console Code', 'HTML verification meta tag content'],
            ['seo', 'seo.bing_verification', '', 'string', false, true, 'Bing Webmaster Code', 'msvalidate.01 content'],
            ['seo', 'seo.indexnow_key', '', 'string', false, false, 'IndexNow API Key', 'Instant Bing/Yandex URL indexing'],
            ['seo', 'seo.robots_txt', "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /account/\nDisallow: /portal/\nDisallow: /install\nDisallow: /verify-account\nDisallow: /checkout/callback/\nDisallow: /emails/unsubscribe/\nDisallow: /api/\nDisallow: /storage/\nDisallow: /vendor/\nCrawl-delay: 2\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: anthropic-ai\nDisallow: /\n\nUser-agent: Bytespider\nDisallow: /\n\nSitemap: {url}/sitemap.xml\n", 'text', false, false, 'Editable robots.txt', 'Served dynamically at /robots.txt ({url} expands to active domain)'],

            // Security & KDPA
            ['security', 'security.otp_expiry_minutes', '15', 'integer', false, false, 'OTP Expiry (Minutes)', 'Validity window for unified 6-digit account OTP'],
            ['security', 'security.require_account_verification', '1', 'boolean', false, false, 'Require 6-Digit Account Verification', 'Users must verify via email or SMS OTP after registering'],
            ['security', 'security.admin_ip_whitelist', '', 'text', false, false, 'Admin IP Whitelist', 'Optional comma-separated IPs (leave blank to allow any)'],
            ['security', 'security.turnstile_site_key', '', 'string', false, true, 'Cloudflare Turnstile / CAPTCHA Site Key', 'Optional bot protection'],
            ['security', 'security.turnstile_secret_key', '', 'secret', true, false, 'Turnstile Secret Key', 'Stored encrypted'],
            ['security', 'security.cookie_banner_text', 'We use essential & analytics cookies in accordance with the Kenya Data Protection Act (KDPA 2019).', 'text', false, true, 'Cookie Banner Notice', 'Shown to first-time visitors'],

            // Third-party Integrations
            ['integrations', 'integrations.google_maps_key', env('GOOGLE_MAPS_API_KEY', ''), 'string', false, true, 'Google Maps JS API Key', 'Powers configured office and service maps'],
            ['integrations', 'integrations.mailchimp_api_key', env('MAILCHIMP_API_KEY', ''), 'secret', true, false, 'Mailchimp API Key', 'Newsletter sync'],
            ['integrations', 'integrations.mailchimp_list_id', env('MAILCHIMP_LIST_ID', ''), 'string', false, false, 'Mailchimp Audience ID', 'Target list ID'],
            ['integrations', 'integrations.sendgrid_api_key', env('SENDGRID_API_KEY', ''), 'secret', true, false, 'SendGrid API Key', 'Newsletter / transactional sync'],
            ['integrations', 'integrations.sentry_dsn', env('SENTRY_LARAVEL_DSN', ''), 'string', false, false, 'Sentry DSN', 'Production error monitoring'],
            ['integrations', 'integrations.livechat_widget', '', 'text', false, false, 'Live Chat Script (Tawk.to / Crisp)', 'Optional chat widget ID'],
        ];

        $settingRows = [];
        foreach ($settings as [$group, $key, $val, $type, $enc, $pub, $label, $desc]) {
            $settingRows[] = [
                'group' => $group,
                'key' => $key,
                'value' => $val,
                'type' => $type,
                'is_encrypted' => $enc,
                'is_public' => $pub,
                'label' => $label,
                'description' => $desc,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('settings')->insertOrIgnore($settingRows);
        Setting::clearCache();
        // KES remains the Kenyan tenant's display currency; the global catalog base is USD.
        DB::table('settings')->where('key', 'general.default_currency')->where('value', 'KES')->update([
            'value' => 'USD', 'description' => 'USD is the base price currency; local display currency is selected by tenant/geography.', 'updated_at' => $now,
        ]);

        // 2. Default CMS Pages (every major page editable via TinyMCE + SEO meta tags!)
        $pages = [
            ['home', 'Remitova Home', 'home', '/', 'Digital services, infrastructure and business operations—connected.', '<p>Remitova brings digital services, infrastructure and business operations into one expert-led workspace.</p>', 'Remitova — Innovate. Develop. Dominate.', 'Digital services, infrastructure and business operations in one connected platform.', true],
            ['about-us', 'About Remitova', 'about-us', '/about', 'A connected digital services and operations partner.', '<p>Remitova helps organizations plan, build, secure and grow digital products and operations with clear scope and expert delivery.</p>', 'About Remitova', 'Learn about Remitova and our digital services, infrastructure and operations expertise.', true],
            ['our-story', 'Our Story', 'our-story', '/about/our-story', 'Practical technology, delivered with clarity.', '<p>We bring experienced specialists and useful digital tools together to help organizations move from ideas to reliable outcomes.</p>', 'Our Story | Remitova', 'Discover the approach behind Remitova.', true],
            ['team', 'Leadership & Team', 'team', '/about/team', 'A multidisciplinary team for your digital journey.', '<p>Our team brings together software, infrastructure, security, design and business operations expertise.</p>', 'Our Team | Remitova', 'Meet the people and expertise behind Remitova.', true],
            ['mission-vision', 'Mission, Vision & Core Values', 'mission-vision', '/about/mission-vision', 'Make technology work clearly, securely and sustainably.', '<h3>Our Mission</h3><p>To make expert digital services and reliable infrastructure accessible to ambitious organizations.</p><h3>Our Vision</h3><p>A connected digital economy where every organization can build, operate and grow with confidence.</p>', 'Mission & Vision | Remitova', 'Read Remitova’s mission, vision and values.', true],
            ['contact-us', 'Contact Remitova', 'contact-us', '/contact', 'Talk to the right team about your next step.', '<p>Contact Remitova to discuss digital services, infrastructure, support or a project brief. Our team will help you identify the right next step.</p>', 'Contact Remitova', 'Contact the Remitova team for service, project and support enquiries.', true],
            ['privacy-policy', 'Privacy Policy', 'privacy-policy', '/privacy-policy', 'How Remitova protects personal information.', '<p>Remitova handles personal information responsibly and applies appropriate safeguards. Contact our privacy team to request access, correction or deletion where applicable.</p><h3>Information and security</h3><p>Account details, service requests and technical security records are used only for legitimate platform and service operations.</p>', 'Privacy Policy | Remitova', 'Read the Remitova privacy policy and learn how to exercise your data rights.', true],
            ['terms-of-service', 'Terms of Service', 'terms-of-service', '/terms-of-service', 'Terms for using Remitova services and platform features.', '<p>Service scope, timing, availability and final pricing are confirmed in a written proposal or order. Domain search results are indicative and do not reserve or register a domain.</p>', 'Terms of Service | Remitova', 'Terms governing use of Remitova services and platform features.', true],
            ['cookie-policy', 'Cookie Policy', 'cookie-policy', '/cookie-policy', 'How Remitova uses essential and optional cookies.', '<p>Essential cookies support authentication, security and core platform features. Optional analytics or preference cookies are enabled according to administrator configuration and applicable consent requirements.</p>', 'Cookie Policy | Remitova', 'Learn how Remitova uses cookies and related technologies.', true],
            ['security', 'Security & Responsible Disclosure', 'security', '/security', 'Security is part of reliable digital operations.', '<p>Report suspected security issues through our support channel. Please include clear reproduction steps and avoid accessing, changing or disclosing data that does not belong to you.</p>', 'Security | Remitova', 'Learn about Remitova security practices and responsible disclosure.', true],
        ];

        $pageRows = [];
        foreach ($pages as $idx => [$key, $title, $slug, $route, $sub, $content, $mTitle, $mDesc, $isSys]) {
            $pageRows[] = [
                'page_key' => $key,
                'title' => $title,
                'slug' => $slug,
                'route_path' => $route,
                'subtitle' => $sub,
                'hero_image' => '/images/remitova-og.jpg',
                'content' => $content,
                'meta_title' => $mTitle,
                'meta_description' => $mDesc,
                'robots' => 'index, follow',
                'is_published' => true,
                'is_system' => $isSys,
                'show_in_header' => false,
                'show_in_footer' => false,
                'sort_order' => $idx + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('cms_pages')->insertOrIgnore($pageRows);

        // 3. Roles & Permissions
        $roles = [
            ['admin', 'Super Admin', 'Full unrestricted control over clients, services, billing, support and platform settings'],
            ['moderator', 'Moderator', 'Review platform content, customer reports and operational activity'],
            ['support', 'Support Agent', 'Respond to customer requests and support tickets'],
            ['analyst', 'Analyst', 'Read-only access to revenue, conversion funnel & traffic reports'],
            ['dealer', 'Business Client', 'Manage organization profile, service requests and team access'],
            ['agent', 'Client Team Member', 'Manage assigned organization activity and customer requests'],
            ['user', 'Customer', 'Manage profile, service requests, orders and support'],
        ];
        foreach ($roles as [$slug, $name, $desc]) {
            DB::table('roles')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'description' => $desc, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $perms = [
            ['users.manage', 'Users', 'Manage customer accounts and access'],
            ['catalog.manage', 'Catalog', 'Manage services, packages and the published service catalog'],
            ['cms.manage', 'CMS & SEO', 'Create and manage pages and SEO metadata'],
            ['sms.send', 'SMS Center', 'Send single/bulk SMS, view legal logs, check balance & export CSV'],
            ['settings.manage', 'Settings', 'Edit SMTP, SMS keys, Social Logins, AI Providers & payment gateways'],
            ['finance.view', 'Financials', 'View transactions, invoices and financial reports'],
            ['security.manage', 'Security', 'Review access controls, reports and audit logs'],
        ];
        foreach ($perms as [$slug, $group, $name]) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'group' => $group, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Sample career listings, coupons and fabricated SMS logs are intentionally not seeded.

        $this->command?->info('SettingsAndCmsSeeder: default settings, CMS pages, roles and permissions synced.');
    }
}
