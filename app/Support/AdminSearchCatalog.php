<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

use App\Http\Middleware\SupportStaffAccessMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Exhaustive, group-aware deep search catalog for the Admin Console.
 * Traces every top-level module, dedicated settings console, inline `settings?group=` tab,
 * tenant `show?tab=` tab, individual card section, toggle, API key name, and synonym back
 * to its exact sidebar group, page, tab, and anchor/highlight target.
 */
class AdminSearchCatalog
{
    /** @var array<string, string> */
    public const INLINE_SETTING_GROUPS = [
        'general' => 'General & Brand',
        'fee_schedules' => 'IT Service Rate References',
        'commission_rates' => 'Commission Rates',
        'feature_toggles' => 'Feature Toggles',
        'document_requirements' => 'Document & KYC Rules',
        'notification_templates' => 'Notification Preferences',
        'api_credentials' => 'API Credentials Vault',
        'smtp' => 'Email SMTP',
        'sms' => 'SMS Gateways',
        'social_login' => 'Social Logins',
        'ai_providers' => 'AI Providers (26+ Core / 143 Models)',
        'payments' => 'Payments (M-Pesa / SnapCashPay / IntaSend / Paystack)',
        'seo' => 'SEO & Tracking',
        'security' => 'Security & KDPA',
        'integrations' => 'Maps & Integrations',
    ];

    public static function inlineGroupLabel(string $groupKey): string
    {
        return self::INLINE_SETTING_GROUPS[$groupKey] ?? ucwords(str_replace(['_', '-'], ' ', $groupKey));
    }

    /**
     * Full static catalog of Admin pages, settings hubs, inline tabs, tenant tabs & granular sub-sections.
     *
     * Tuple keys:
     * - title: display title
     * - sidebar_group: exact Admin sidebar group heading
     * - path: full breadcrumb trail ("Group › Page › Tab / Section")
     * - route: Laravel named route
     * - params: query/route params
     * - anchor: optional `#element-id`
     * - hl: optional heading/text to highlight & auto-scroll when no static anchor exists
     * - badge: concise chip ("Settings Tab", "Section", "Inline Group", "Tenant Tab", "Module")
     * - icon: emoji
     * - super_only: bool (requires isGlobalSuperAdmin)
     * - keywords: rich space/comma synonyms, field names, abbreviations
     *
     * @return array<int, array<string, mixed>>
     */
    public static function entries(?int $activeTenantId = null): array
    {
        $tid = $activeTenantId && $activeTenantId > 0 ? $activeTenantId : 1;

        $e = static fn (
            string $title,
            string $sidebarGroup,
            string $path,
            string $route,
            string $keywords,
            string $icon = '⚙️',
            string $badge = 'Settings',
            array $params = [],
            string $anchor = '',
            string $hl = '',
            bool $superOnly = false,
        ): array => [
            'title' => $title,
            'sidebar_group' => $sidebarGroup,
            'path' => $path,
            'route' => $route,
            'params' => $params,
            'anchor' => $anchor,
            'hl' => $hl,
            'badge' => $badge,
            'icon' => $icon,
            'super_only' => $superOnly,
            'keywords' => $keywords,
        ];

        $entries = [
            // =====================================================================
            // 0. MULTI-COUNTRY TENANTS
            // =====================================================================
            $e('All Tenants & Global Stats', '0. Multi-Country Tenants', '0. Multi-Country Tenants › All Tenants & Global Stats', 'admin.tenants.index',
                'tenants countries multi-country domains flags switch country switcher africa global stats directory', '🌍', 'Module', [], '', '', true),
            $e('Launch New Country Tenant (13-Step Wizard)', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Launch Country (13-Step)', 'admin.tenants.create',
                'launch country create tenant new domain provision wizard onboarding flag currency timezone', '🚀', 'Module', [], '', '', true),
            $e('Tenant Overview & Status / Plan Control', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Overview tab', 'admin.tenants.show',
                'tenant overview status active maintenance coming soon suspended plan country dashboard', '📊', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'overview'], '', '', true),
            $e('Tenant Domains, Aliases & SSL Certificates', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Domains & SSL tab', 'admin.tenants.show',
                'tenant domain primary domain alias dns txt verification ssl certificate custom host cname', '🌐', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'domains'], '', '', true),
            $e('Tenant Branding, Colors, Logo & Flag Gradient', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Branding tab', 'admin.tenants.show',
                'tenant branding colors primary color accent color flag gradient css logo favicon typography', '🎨', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'branding'], '', '', true),
            $e('Tenant AI Brand Studio (Logos & Taglines)', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › AI Brand Studio tab', 'admin.tenants.show',
                'ai brand studio svg logo generator tagline palette launch kit country branding', '✨', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'ai-branding'], '', '', true),
            $e('Tenant Currencies & Local FX', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Currencies tab', 'admin.tenants.show',
                'tenant currency kes ugx tzs rwf ngn zar usd exchange rate fx default currency', '💱', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'currencies'], '', '', true),
            $e('Tenant Local Payment Gateways', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Gateways tab', 'admin.tenants.show',
                'tenant payment gateways mtn momo airtel money mpesa paystack flutterwave encrypted creds webhook secret', '💳', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'payments'], '', '', true),
            $e('Tenant Languages & Locales', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Languages tab', 'admin.tenants.show',
                'tenant languages locale en sw fr ar pt translation default locale hreflang', '🗣️', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'languages'], '', '', true),
            $e('Tenant SEO & Per-Tenant Feature Flags', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › SEO & Flags tab', 'admin.tenants.show',
                'tenant seo feature flags lock toggle enable disable module per country', '🔎', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'seo'], '', '', true),
            $e('Tenant Legal Pages (Privacy / Terms / Data Law)', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Legal Pages tab', 'admin.tenants.show',
                'tenant legal privacy terms cookies refund data protection law kdpa ndpr popia', '⚖️', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'legal'], '', '', true),
            $e('Tenant Sample Data Seeding & Audit Logs', '0. Multi-Country Tenants', '0. Multi-Country Tenants › Manage Active Tenant › Seed & Audit tab', 'admin.tenants.show',
                'tenant seed sample data audit log regions towns counties export gdpr zip guidelines', '🌱', 'Tenant Tab', ['tenant' => $tid, 'tab' => 'seeding'], '', '', true),

            // =====================================================================
            // 1. OVERVIEW & USERS
            // =====================================================================
            $e('Admin Dashboard & Charts', '1. Overview & Users', '1. Overview & Users › Dashboard & Charts', 'admin.dashboard',
                'dashboard home overview kpi charts analytics summary metrics revenue', '📊', 'Module'),
            $e('Online Users (Live Presence)', '1. Overview & Users', '1. Overview & Users › Online Users', 'admin.users.online',
                'online users live active visitors presence currently browsing', '🟢', 'Module'),
            $e('All Users & Profiles', '1. Overview & Users', '1. Overview & Users › All Users & Profiles', 'admin.users.index',
                'users customer accounts business clients members suspend impersonate reset password', '👥', 'Module'),
            $e('Create Users (Single / Bulk CSV)', '1. Overview & Users', '1. Overview & Users › Create Users (Single / Bulk)', 'admin.users.create-hub',
                'create user add user bulk csv customer accounts onboarding partner support staff', '➕', 'Module'),
            $e('User Creation Settings & Account Types', '1. Overview & Users', '1. Overview & Users › User Creation & Types', 'admin.settings.user-creation',
                'user creation settings types registry default role auto verify password policy registration', '⚙️', 'Settings Tab'),
            $e('Welcome Email Templates & Defaults', '1. Overview & Users', '1. Overview & Users › User Creation & Types › Welcome Email Templates', 'admin.settings.user-creation',
                'welcome email template onboarding email credentials mail subject greeting new user', '✉️', 'Section', [], '', 'Welcome Email Templates'),
            $e('Extensible User Types & Permissions Matrix', '1. Overview & Users', '1. Overview & Users › User Creation & Types › User Types & Permissions Matrix', 'admin.settings.user-creation',
                'user types custom role permissions matrix add user type portal access', '🗂️', 'Section', [], '', 'Extensible User Types'),
            $e('My Admin Profile & Photo', '1. Overview & Users', '1. Overview & Users › My Admin Profile & Photo', 'admin.profile',
                'my profile avatar photo change password admin account email phone 2fa', '👤', 'Module'),

            // =====================================================================
            // 2. REMITOVA SERVICE OPERATIONS
            // =====================================================================
            $e('Remitova Service Catalog & Packages', '2. Remitova Service Operations', '2. Remitova Service Operations › Service Catalog', 'admin.remitova.catalog',
                'services catalog packages hosting cloud software development cybersecurity support prices usd kes domains domain pricing registration extensions', '🧩', 'Module'),
            $e('Remitova Orders, Billing & Support Operations', '2. Remitova Service Operations', '2. Remitova Service Operations › Orders & Billing', 'admin.remitova.operations',
                'service orders project briefs invoices transactions tickets domains hosting provisioning', '🧾', 'Module'),

            // =====================================================================
            // 3. TECHNOLOGY PARTNERS
            // =====================================================================
            $e('Technology Partner Profiles, Trust Badges & KYC Rules', '3. Technology Partners', '3. Technology Partners › Profiles & Badges', 'admin.settings.professionals',
                'technology partners profiles service expertise trust badges kyc requirements referrals', '🧰', 'Settings Tab'),

            // =====================================================================
            // 4. BI, FINANCE & CRM
            // =====================================================================
            $e('Reports & Conversion Funnel', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Reports & Funnel', 'admin.reports.index',
                'reports funnel conversion analytics export csv', '📈', 'Module'),
            $e('Subscriptions & Transactions', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Subscriptions', 'admin.subscriptions.index',
                'subscriptions renewals invoices active plans payments history', '💳', 'Module'),
            $e('MPesa Payment Gateway Settings', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Payment Gateways', 'admin.settings.payments',
                'mpesa payment gateway settings daraja b2c snapcashpay intasend paystack flutterwave card mode credentials keys', '💳', 'Settings Tab'),
            $e('Transactions Ledger', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Transactions', 'admin.transactions.index',
                'transactions ledger payments receipts mpesa ref failed pending paid', '🧾', 'Module'),
            $e('General Payouts', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Payouts', 'admin.payouts.index',
                'payouts withdrawals disbursements settlements', '💸', 'Module'),
            $e('Sales Agents Directory (Private)', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Sales Agents (Private)', 'admin.sales-agents.index',
                'sales agents referrals affiliates agents approve kyc coupon referral code', '💼', 'Module'),
            $e('Sales Agent Automatic & Mass Payouts Queue', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Mass M-Pesa Payouts', 'admin.sales-agents.payouts',
                'mass payouts agent withdrawals send snapcashpay send mpesa b2c dispatch check status retry batch refund', '📲', 'Module'),
            $e('Sales Agent 16-Event Commission Matrix & Rules', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Agent Settings & Matrix', 'admin.settings.sales-agents',
                'commission matrix 16 event bronze silver gold platinum attribution fraud guard referral coupon discount', '🧮', 'Settings Tab'),
            $e('Agent Verification Gate & Auto-Payout Settings', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Agent Verification & Payouts', 'admin.settings.agents',
                'auto payout auto_payout_enabled threshold withholding tax wht 5% vat withdrawal fee minimum withdrawal payout cycle', '📅', 'Settings Tab'),
            $e('Refundable Agent Verification Deposit Gate', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Agent Verification & Payouts › 1. Verification Deposit Gate', 'admin.settings.agents',
                'refundable deposit verification gate agent signup fee activation deposit unlock', '🔐', 'Section', [], '', 'Refundable Verification Deposit'),
            $e('Payout Cycle, Limits, Fees, WHT & Auto-Payout Toggle', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Agent Verification & Payouts › 2. Payout Cycle & Auto-Payout', 'admin.settings.agents',
                'payout cycle limits fees taxes wht withholding tax vat auto payout instant snapcashpay b2c readiness threshold', '⚡', 'Section', [], '', 'Payout Cycle'),
            $e('Agent Wallets & Immutable Ledger', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Agent Wallets & Ledger', 'admin.settings.wallets',
                'agent wallets balance ledger credit debit refund manual adjustment audit', '💳', 'Settings Tab'),
            $e('AI Video Studio & Broadcast Templates', '4. BI, Finance & CRM', '4. BI, Finance & CRM › AI Video Studio & Templates', 'admin.video-studio.index',
                'video studio templates green screen backdrop presenter watermark lower third flag stripes', '🎬', 'Module'),
            $e('Affiliates & Payouts', '4. BI, Finance & CRM', '4. BI, Finance & CRM › Affiliates & Payouts', 'admin.ops.affiliates',
                'affiliates referral links partner payouts tracking', '🤝', 'Module'),

            // =====================================================================
            // 5. TRUST, SUPPORT & COMPLIANCE
            // =====================================================================
            $e('Support Tickets & SLA', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Support Tickets & SLA', 'admin.ops.support',
                'support tickets helpdesk inbox disputes sla reply', '🎧', 'Module'),
            $e('Security Fortress, WAF Rules & VPN Guard', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Security Fortress & WAF', 'admin.settings.security-fortress',
                'security fortress waf firewall rate limit ip block vpn proxy headers csp lockout logs', '🏰', 'Settings Tab'),
            $e('Per-Tenant SEO, Analytics IDs & Verification Meta', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Per-Tenant SEO & Files › 1. Isolated Head Settings', 'admin.settings.seo-files',
                'per tenant seo ga4 gtm meta pixel google verification bing yandex indexnow geo region icbm hreflang jsonld noindex crawl delay', '🌐', 'Settings Tab', [], '', 'Isolated Per-Tenant'),
            $e('robots.txt, llms.txt & security.txt Editor (Per Tenant)', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Per-Tenant SEO & Files › File Editors', 'admin.settings.seo-files',
                'robots.txt llms.txt security.txt rfc 9116 ai crawler gptbot sitemap xml hide email trust center', '🤖', 'Section', [], '', 'robots.txt'),
            $e('.htaccess Live Server File Editor (Root & Public)', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Per-Tenant SEO & Files › .htaccess Editor', 'admin.settings.seo-files',
                'htaccess apache litespeed rewrite rules redirect server config root public backup', '⚙️', 'Section', [], '', 'Live Server Root'),
            $e('WhatsApp (29) & SMS (20) Messaging Providers', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › 29 WA + 20 SMS Providers', 'admin.settings.messaging-providers',
                'whatsapp sms messaging providers twilio africas talking vertext meta cloud api infobip vonage ultramsg wasender termii', '💬', 'Settings Tab'),
            $e('Performance Budgets, Core Web Vitals & RUM', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Sub-1s Perf & RUM', 'admin.settings.performance-budgets',
                'performance budgets core web vitals lcp cls inp ttfb rum speed cache payload sub-1s', '⚡', 'Settings Tab'),
            $e('Website File Manager', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Website File Manager', 'admin.system.files',
                'file manager browse edit files storage public uploads ftp', '🗂️', 'Module'),
            $e('Database Explorer', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Database Explorer', 'admin.system.database',
                'database explorer tables sql mariadb phpmyadmin rows inspect', '🗄️', 'Module'),
            $e('Fraud Ops, Scam Scanner & Anti-Fraud Queue', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Fraud Ops & Scam Scanner', 'admin.ops.fraud',
                'fraud scam scanner flagged users blacklist suspicious accounts alerts', '🚨', 'Module'),
            $e('KDPA / GDPR Compliance & DSAR Exports', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › KDPA / GDPR & DSAR', 'admin.ops.compliance',
                'kdpa gdpr compliance dsar privacy deletion export consent', '📜', 'Module'),
            $e('Verified Document Registry & QR Checks', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Verified Document Registry', 'admin.documents.registry',
                'verified documents qr code receipts certificates authenticity registry', '🔐', 'Module'),
            $e('Security Policy, 2FA & Universal CAPTCHA Center', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Security, 2FA & CAPTCHA', 'admin.settings.security',
                'security policy password policy two factor 2fa totp authenticator otp login attempts', '🛡️', 'Settings Tab'),
            $e('CAPTCHA Providers (Google reCAPTCHA, Turnstile, hCaptcha)', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Security, 2FA & CAPTCHA › CAPTCHA Provider API Keys', 'admin.settings.security',
                'captcha recaptcha google recaptcha v2 v3 cloudflare turnstile hcaptcha friendly captcha math slider bot protection site key secret key', '🔑', 'Section', [], '', 'CAPTCHA Provider API Keys'),
            $e('Verification Gate Policy (Open Signup, Gated Posting)', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Verification Gate Rules', 'admin.settings.verification',
                'verification gate kyc posting rules email verification phone otp require kyc', '✅', 'Settings Tab'),
            $e('Roles & RBAC Permissions', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Roles & RBAC', 'admin.roles.index',
                'roles rbac permissions super admin support staff moderator access control', '🔑', 'Module'),
            $e('Activity Audit Logs & Settings Audit Log', '5. Trust, Support & Compliance', '5. Trust, Support & Compliance › Settings Audit Log', 'admin.audit-log.index',
                'audit log history who changed setting trail admin activity ip log', '🛡️', 'Module'),

            // =====================================================================
            // 6. COMMS, CMS & GROWTH
            // =====================================================================
            $e('SMS Center (Vertext / Africa\'s Talking)', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › SMS Center', 'admin.sms.index',
                'sms center vertext africas talking sender id send sms credits logs', '📱', 'Module'),
            $e('Bulk Email & Bulk SMS Campaigns', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Bulk Email & Bulk SMS', 'admin.communications.bulk',
                'bulk email bulk sms broadcast newsletter campaign send emails to customers and business clients', '📣', 'Module'),
            $e('Email Open Tracking Analytics', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Email Open Tracking', 'admin.communications.email-tracking',
                'email open tracking pixel read receipts delivery analytics', '👁', 'Module'),
            $e('Event Notification Triggers (Email / SMS / WhatsApp)', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Event Notification Triggers', 'admin.settings.triggers',
                'event notification triggers webhooks automation alerts email sms whatsapp push', '⚡', 'Settings Tab'),
            $e('Notification Templates & Alert Rules', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Notification Templates', 'admin.settings.notifications',
                'notification templates push alerts message wording variables', '🔔', 'Settings Tab'),
            $e('Unified Emails, Branding, Header & OTP Templates', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Emails, Branding & OTP', 'admin.settings.emails',
                'email branding header footer otp verification template smtp test email mail sender from address', '✉️', 'Settings Tab'),
            $e('Advertising Slots, Banners & AdSense', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Ads & Custom Code', 'admin.settings.advertising',
                'advertising ads banner slots adsense house promo click tracking impressions ctr campaign', '📢', 'Settings Tab'),
            $e('CMS Pages & Meta Tags', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › CMS Pages & Meta', 'admin.pages.index',
                'cms pages static pages about privacy terms cookies refund edit content', '📄', 'Module'),
            $e('Careers, Job Postings & Applications Queue', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Careers & Job Postings', 'admin.careers.index',
                'careers jobs vacancies postings applications recruitment hr', '📌', 'Module'),
            $e('Careers, Onboarding & AI Sorting', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Careers & AI Settings', 'admin.settings.careers',
                'careers application workflow free hiring ai resume parsing sorting privacy candidate onboarding', '⚙️', 'Settings Tab'),
            $e('Blog Articles, FAQs & Testimonials', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Blog Articles', 'admin.blog.index',
                'blog articles news guides posts content', '✍️', 'Module'),
            $e('FAQs (100+)', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › FAQs (100+)', 'admin.faqs.index',
                'faqs frequently asked questions answers help', '❓', 'Module'),
            $e('Testimonials & Reviews', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › Testimonials', 'admin.testimonials.index',
                'testimonials customer reviews ratings quotes', '⭐', 'Module'),
            $e('SEO Manager & 301 Redirects', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › SEO & 301 Redirects', 'admin.seo.index',
                'seo 301 redirects 302 url rewrite broken links 404', '🔍', 'Module'),
            $e('Global SEO, OpenGraph (OG) & robots.txt', '6. Comms, CMS & Growth', '6. Comms, CMS & Growth › SEO, OG & robots.txt', 'admin.settings.seo',
                'global seo opengraph og image twitter card social share meta title description keywords robots', '🌐', 'Settings Tab'),

            // =====================================================================
            // 7. BRANDING, MENUS & SETTINGS (INCLUDING DEDICATED CUSTOM CODE!)
            // =====================================================================
            $e('Custom Code — Header (<head>), Body & Footer (</body>)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer)', 'admin.settings.custom-code',
                'custom code header footer head body script html css style meta tag inject embed snippet analytics tracking pixel tag manager gtag ga4 gtm adsense chat widget tawk crisp intercom hotjar clarity verification code paste code', '🧩', 'Settings Tab'),
            $e('Custom Header Code — Inside <head>…</head>', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer) › 1. Header Code (<head>)', 'admin.settings.custom-code',
                'header code head code inside head before </head> meta verification google search console bing pinterest gtag ga4 gtm meta pixel tiktok pixel adsense custom css style font json-ld head script paste header', '📌', 'Section', [], 'header-code'),
            $e('Custom Body Opening Code — Right After <body>', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer) › 2. Body Opening Code', 'admin.settings.custom-code',
                'body start code after body opening body gtm noscript iframe announcement bar consent banner', '🔼', 'Section', [], 'body-start-code'),
            $e('Custom Footer Code — Before </body>', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer) › 3. Footer Code (</body>)', 'admin.settings.custom-code',
                'footer code footer script bottom script before </body> body end javascript js live chat tawk crisp intercom whatsapp widget clarity hotjar paste footer', '📎', 'Section', [], 'footer-code'),
            $e('Named & Page-Scoped Code Snippets (History & Toggle)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer) › 4. Page-Scoped Snippets', 'admin.settings.custom-code',
                'code snippets page scoped homepage services checkout blog revision history enable disable delete snippet', '🗂️', 'Section', [], 'snippets'),
            $e('Custom Code Master Toggle & Portal Injection', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Custom Code (Head & Footer) › Injection Controls', 'admin.settings.custom-code',
                'enable custom code pause scripts disable scripts safe mode no_custom_code inject client portal and workspace', '🛡️', 'Section', [], 'injection-controls'),
            $e('Header & Drawer Navigation Menus', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Header & Drawer Menus', 'admin.menus.index',
                'navigation menus header links navbar drawer sidebar reorder menu items badge icon link visibility', '🧭', 'Module'),
            $e('Brand Identity, Logo, Contacts & 4×2 Footer', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer', 'admin.settings.brand',
                'brand identity trade name site name logo favicon tagline slogan theme colors about', '🏢', 'Settings Tab'),
            $e('Corporate Legal Identity, Registration & Tax Details', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer › 1. Corporate Identity', 'admin.settings.brand',
                'company legal name registration number tax identification tax pin copyright Remitova', '🏛️', 'Section', [], '', 'Corporate & Legal Identity'),
            $e('Official Phone Numbers, Emails & Office Locations', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer › 2. Phones, Emails & Offices', 'admin.settings.brand',
                'phone number whatsapp email contact address offices branches regional map locations hours', '📍', 'Section', [], '', 'Official Phone Numbers'),
            $e('Social Media Platform Links (Footer Bar)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer › 3. Social Media Platforms', 'admin.settings.brand',
                'social media facebook instagram twitter x youtube tiktok linkedin whatsapp channel follow us links', '📣', 'Section', [], '', 'Social Media Platforms'),
            $e('Editable 4-Column × 2-Row Website Footer Links & Text', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer › 4. Editable 4×2 Footer', 'admin.settings.brand',
                'footer columns footer links footer text copyright row 2 col2 col3 col4 bottom links', '📐', 'Section', [], '', 'Editable 4-Column'),
            $e('Client Contact & Service Safety Notice', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Brand, Contacts & 4×2 Footer › 5. Anti-Fraud Disclaimer', 'admin.settings.brand',
                'service scope payment security notice client and project safety notice', '⚠️', 'Section', [], '', 'Anti-Fraud Disclaimer'),
            $e('All DB Settings (Unified Control Hub)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings', 'admin.settings.index',
                'all settings unified control hub configuration preferences db settings key value', '⚙️', 'Settings Tab'),

            // Inline tabs inside All DB Settings (`/admin/settings?group=...`)
            $e('General & Brand (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › General & Brand tab', 'admin.settings.index',
                'general settings site title tagline timezone locale maintenance currency default', '⚙️', 'Inline Group', ['group' => 'general']),
            $e('Email SMTP Configuration (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Email SMTP tab', 'admin.settings.index',
                'smtp mail host port username password encryption tls ssl mail_mailer from address test email', '📧', 'Inline Group', ['group' => 'smtp']),
            $e('SMS Gateways (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › SMS Gateways tab', 'admin.settings.index',
                'sms settings gateway api key sender id shortcode africas talking vertext', '💬', 'Inline Group', ['group' => 'sms']),
            $e('SEO & Tracking (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › SEO & Tracking tab', 'admin.settings.index',
                'seo tracking ga4 google analytics verification meta description title inline', '🔍', 'Inline Group', ['group' => 'seo']),
            $e('Social Logins / OAuth (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Social Logins tab', 'admin.settings.index',
                'social login oauth google login facebook apple client id client secret callback sso', '👤', 'Inline Group', ['group' => 'social_login']),
            $e('Maps & External Integrations (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Maps & Integrations tab', 'admin.settings.index',
                'google maps places mapbox integrations api key geocoding location', '🗺️', 'Inline Group', ['group' => 'integrations']),
            $e('Commission Rates (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Commission Rates tab', 'admin.settings.index',
                'commission rates percentage platform fee affiliate referral partner cut', '📊', 'Inline Group', ['group' => 'commission_rates']),
            $e('Security & KDPA (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Security & KDPA tab', 'admin.settings.index',
                'security kdpa session timeout password retention data protection privacy', '🔒', 'Inline Group', ['group' => 'security']),
            $e('Document & KYC Rules (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Document & KYC Rules tab', 'admin.settings.index',
                'document rules kyc company registration technical certifications identity verification required uploads', '🪪', 'Inline Group', ['group' => 'document_requirements']),
            $e('Feature Toggles (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Feature Toggles tab', 'admin.settings.index',
                'feature toggles switches enable disable modules maintenance mode', '🚦', 'Inline Group', ['group' => 'feature_toggles']),
            $e('Notification Preferences (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › Notification Preferences tab', 'admin.settings.index',
                'notification preferences email alerts sms alerts admin alerts recipient email', '🔔', 'Inline Group', ['group' => 'notification_templates']),
            $e('API Credentials Vault (DB Settings Tab)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › All DB Settings › API Credentials Vault tab', 'admin.settings.index',
                'api credentials vault tokens secrets keys encrypted storage', '🗝️', 'Inline Group', ['group' => 'api_credentials']),
            $e('PDF Branding, Letterhead & Digital Signature', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › PDF Branding & Signature', 'admin.settings.documents',
                'pdf branding invoice receipt contract letterhead stamp signature watermark footer', '📄', 'Settings Tab'),
            $e('Currencies & Exchange (FX) Rates', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Currencies & FX Rates', 'admin.settings.currencies',
                'currencies fx exchange rate kes usd gbp jpy eur aed ugx tzs symbol converter', '💱', 'Settings Tab'),
            $e('Feature Flags & Maintenance Mode', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Feature Flags & Maintenance', 'admin.settings.features',
                'maintenance mode coming soon down circuit breaker emergency switch feature flags', '🚦', 'Settings Tab'),
            $e('Self-Hosted TinyMCE Rich Text Editor', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Self-Hosted TinyMCE', 'admin.settings.editor',
                'tinymce wysiwyg rich text editor toolbar image upload blog cms editor', '📝', 'Settings Tab'),
            $e('Social Logins Console (Google / Facebook / Apple)', '7. Branding, Menus & Settings', '7. Branding, Menus & Settings › Social Logins', 'admin.settings.social',
                'social logins google oauth facebook apple github linkedin redirect uri', '👤', 'Settings Tab'),

            // =====================================================================
            // 8. AI, API, TAXONOMIES & CRON
            // =====================================================================
            $e('Cron Jobs & Hosting Scheduler Commands', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › Cron Jobs (Hosting Code)', 'admin.cron.index',
                'cron jobs schedule hostinger cpanel artisan schedule run queue worker automation token', '⏱️', 'Module'),
            $e('32 AI Agents & Automated Journeys', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › 32 AI Agents & Journeys', 'admin.bi.ai-automation',
                'ai agents automation journeys chatbot sales follow up nurture prompts', '🤖', 'Module'),
            $e('AI Providers Hub (OpenAI, Gemini, Claude, DeepSeek, Groq)', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › AI Providers (26+ / 143)', 'admin.settings.ai.hub',
                'ai providers openai gpt chatgpt gemini google claude anthropic deepseek groq mistral openrouter llama xai grok api key model priority budget cost guardrails', '🧠', 'Settings Tab'),
            $e('AI Image Enhancement, Watermark & Media Protection', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › AI Image Enhancement', 'admin.settings.images',
                'image enhancement watermark right click protect images resize webp compression cloudinary remove bg', '✨', 'Settings Tab'),
            $e('Database & Site Backups', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › Backups', 'admin.backups.index',
                'backups restore sql dump export download snapshot storage', '💾', 'Module'),
            $e('System Health, Table Audit & Seeder Sync', '8. AI, API, Taxonomies & Cron', '8. AI, API, Taxonomies & Cron › System Health & Sync', 'admin.system-health.index',
                'system health php version mariadb table audit migrate clear cache optimize seed sync diagnostics', '🩺', 'Module'),

            // =====================================================================
            // 9. ULTIMATE SUITE (PART 7)
            // =====================================================================
            $e('Feature Flags & Emergency Kill Switches', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › Feature Flags & Kill Switch', 'admin.part7.flags',
                'feature flags kill switch circuit breaker read only pause payments pause ai pause provisioning rollout percent', '🚩', 'Settings Tab'),
            $e('Search Synonyms & Zero-Results Analytics', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › Synonyms & Zero-Results', 'admin.part7.search',
                'synonyms search discovery zero results top queries swahili sheng aliases', '🔎', 'Settings Tab'),
            $e('155+ Integrations Hub', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › 155+ Integrations Hub', 'admin.part7.integrations',
                '155 integrations connectors erp accounting crm webhook apps', '🔌', 'Settings Tab'),
            $e('143 AI Models Router', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › 143 AI Models Router', 'admin.part7.ai-models',
                '143 ai models router fallback latency token cost routing', '🧠', 'Settings Tab'),
            $e('Remitova API Scopes & OAuth Tokens', '9. Ultimate Suite (Part 7)', '9. Remitova API Scope Management', 'admin.part7.api-scopes',
                'api scopes permissions oauth bearer tokens rate limits', '🔑', 'Settings Tab'),
            $e('Mobile App, PWA & Deep Links', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › Mobile App & Deep Links', 'admin.part7.mobile',
                'mobile app pwa android ios deep links push notifications fcm manifest', '📱', 'Settings Tab'),
            $e('Active Sessions & Queue Monitor', '9. Ultimate Suite (Part 7)', '9. Ultimate Suite (Part 7) › Active Sessions & Queues', 'admin.part7.sessions',
                'active sessions revoke logout devices queues failed jobs horizon', '🛡️', 'Module'),
        ];

        return array_values(array_filter($entries, static fn (array $entry): bool => Route::has((string) $entry['route'])));
    }

    /**
     * Build the authorized, URL-resolved list of all catalog items for the current admin user.
     *
     * @return array<int, array<string, string>>
     */
    public static function authorizedItems(?User $user, ?int $activeTenantId = null): array
    {
        $isSupport = (bool) ($user && method_exists($user, 'isSupportStaff') && $user->isSupportStaff());
        $isGlobalSuper = (bool) ($user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin());

        $out = [];
        foreach (self::entries($activeTenantId) as $item) {
            if (! empty($item['super_only']) && ! $isGlobalSuper) {
                continue;
            }
            $routeName = (string) $item['route'];
            if (! Route::has($routeName)) {
                continue;
            }
            if ($isSupport && ! SupportStaffAccessMiddleware::isRouteAllowedForSupport($routeName)) {
                continue;
            }

            $params = (array) ($item['params'] ?? []);
            if (! empty($item['hl'])) {
                $params['hl'] = (string) $item['hl'];
            }
            try {
                // Use relative path (`absolute: false`) so switched tenant admin sessions stay same-origin
                $url = route($routeName, $params, false);
            } catch (\Throwable) {
                continue;
            }
            if (! empty($item['anchor'])) {
                $url .= '#'.ltrim((string) $item['anchor'], '#');
            }

            $out[] = [
                'title' => (string) $item['title'],
                'sidebar_group' => (string) $item['sidebar_group'],
                'path' => (string) $item['path'],
                'badge' => (string) $item['badge'],
                'icon' => (string) $item['icon'],
                'url' => $url,
                'keywords' => (string) $item['keywords'],
            ];
        }

        return $out;
    }

    /**
     * Weighted token + phrase search across all authorized admin pages, settings tabs, sections & synonyms.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(string $query, ?User $user, ?int $activeTenantId = null, int $limit = 16): array
    {
        $q = strtolower(trim(preg_replace('/\s+/', ' ', $query) ?? ''));
        if ($q === '' || strlen($q) < 2) {
            return [];
        }

        // Normalize common punctuation variants (`<head>` -> `head`, `robots.txt` -> `robots txt`)
        $qNorm = trim(preg_replace('/[^a-z0-9\s._-]+/', ' ', $q) ?? '');
        $tokens = array_values(array_unique(array_filter(
            preg_split('/[\s,\/›>]+/', $qNorm) ?: [],
            static fn ($t) => strlen($t) >= 2
        )));

        if ($tokens === []) {
            $tokens = [$q];
        }

        $scored = [];
        foreach (self::authorizedItems($user, $activeTenantId) as $item) {
            $titleL = strtolower($item['title']);
            $pathL = strtolower($item['path']);
            $kwL = strtolower($item['keywords']);
            $badgeL = strtolower($item['badge']);
            $haystack = $titleL.' '.$pathL.' '.$kwL.' '.$badgeL;

            $score = 0;

            // Exact phrase boosts
            if ($titleL === $q || ($qNorm !== '' && $titleL === $qNorm)) {
                $score += 200;
            } elseif (str_starts_with($titleL, $q) || ($qNorm !== '' && str_starts_with($titleL, $qNorm))) {
                $score += 130;
            } elseif (str_contains($titleL, $q) || ($qNorm !== '' && str_contains($titleL, $qNorm))) {
                $score += 95;
            } elseif (str_contains($pathL, $q) || ($qNorm !== '' && str_contains($pathL, $qNorm))) {
                $score += 65;
            } elseif (str_contains($kwL, $q) || ($qNorm !== '' && str_contains($kwL, $qNorm))) {
                $score += 55;
            }

            // Token scoring (for multi-word queries like "footer code", "mpesa b2c", "google verification")
            $matchedTokens = 0;
            foreach ($tokens as $tok) {
                $tokHit = false;
                if (preg_match('/\b'.preg_quote($tok, '/').'\b/', $titleL) === 1) {
                    $score += 42;
                    $tokHit = true;
                } elseif (str_contains($titleL, $tok)) {
                    $score += 28;
                    $tokHit = true;
                } elseif (str_contains($pathL, $tok)) {
                    $score += 20;
                    $tokHit = true;
                } elseif (preg_match('/\b'.preg_quote($tok, '/').'\b/', $kwL) === 1) {
                    $score += 24;
                    $tokHit = true;
                } elseif (str_contains($kwL, $tok)) {
                    $score += 14;
                    $tokHit = true;
                }

                if ($tokHit) {
                    $matchedTokens++;
                }
            }

            // Require ALL tokens to match when querying 2+ words (prevents noisy partial hits)
            if (count($tokens) >= 2 && $matchedTokens < count($tokens)) {
                // Only keep if at least >= 2 tokens matched AND strong majority hit
                if ($matchedTokens < (int) ceil(count($tokens) * 0.75) || $score < 40) {
                    continue;
                }
                $score = (int) round($score * 0.45);
            }

            if ($score <= 0 || ($matchedTokens === 0 && ! str_contains($haystack, $q))) {
                continue;
            }

            // Bonus for matching EVERY word
            if ($matchedTokens === count($tokens) && count($tokens) >= 2) {
                $score += 35;
            }

            $scored[] = [
                'group' => in_array($item['badge'], ['Module'], true) ? 'Admin Modules' : 'Settings & Tabs',
                'kind' => 'setting',
                'badge' => $item['badge'],
                'sidebar_group' => $item['sidebar_group'],
                'breadcrumb' => $item['path'],
                'icon' => $item['icon'],
                'title' => $item['title'],
                'subtitle' => $item['path'],
                'url' => $item['url'],
                'score' => $score,
            ];
        }

        usort($scored, static fn ($a, $b) => ($b['score'] <=> $a['score']) ?: strcmp($a['title'], $b['title']));

        return array_slice($scored, 0, $limit);
    }
}
