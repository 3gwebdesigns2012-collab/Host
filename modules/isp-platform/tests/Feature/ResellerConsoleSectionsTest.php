<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Reseller console pages (12.05): one URL per console section, rendered from the shared console view and design. The platform console (admin.blade.php) follows the same section model, and both consoles take keys in labelled fields only. */
final class ResellerConsoleSectionsTest extends TestCase
{
    private const SECTIONS = [
        'customers' => 'Clients', 'packages' => 'Packages', 'routers' => 'Routers', 'themes' => 'Hotspot templates',
        'gateways' => 'Payments', 'billing' => 'Billing', 'reports' => 'Reports', 'sms' => 'SMS & WhatsApp',
        'sites' => 'Sites', 'domains' => 'Custom domains', 'routerops' => 'Router tools', 'packagetools' => 'Package tools', 'coupons' => 'Coupons & A/B', 'payops' => 'Payment ops', 'refunds' => 'Refunds', 'smstools' => 'SMS tools',
        'portaldesign' => 'Portal design', 'portalanalytics' => 'Portal analytics', 'analytics' => 'Analytics', 'kpis' => 'Custom KPIs', 'guestpasses' => 'Guest passes', 'referrals' => 'Referrals', 'radius' => 'RADIUS',
        'assistant' => 'Setup assistant', 'access' => 'Access & security', 'team' => 'Team & roles', 'notifications' => 'Notifications', 'account' => 'Account & KYC', 'tickets' => 'Support tickets', 'sla' => 'SLA desk', 'alerts' => 'Alerts', 'schedules' => 'Report schedules', 'webhooks' => 'Webhooks',
        // EXTENDED FEATURES:BEGIN
        'portal-experience' => 'Portal merchandising & UX switches', 'portal-qr' => 'QR-code portal entry', 'portal-currency' => 'Currency display & conversion notes', 'ai-pricing' => 'AI package price advisor', 'ai-churn' => 'AI churn prediction for clients', 'ai-copy' => 'AI SMS copy generator', 'ai-promos' => 'AI promo idea generator', 'ai-chatbot' => 'AI support chatbot for clients', 'ai-anomalies' => 'AI anomaly alerts', 'ai-bandwidth' => 'AI bandwidth forecast', 'ai-revenue' => 'AI revenue forecast', 'ai-fraud' => 'AI fraud detection per client', 'ai-translation' => 'AI translation', 'ai-digest' => 'AI weekly insights digest', 'ai-faq' => 'AI FAQ auto-generation', 'ai-images' => 'AI promo image generator', 'ai-experiments' => 'AI pricing experiments (A/B with rollback)', 'ai-voice' => 'AI voice messages', 'ai-documents' => 'AI document extraction (receipts, invoices)', 'nps' => 'Client NPS tracking', 'csat' => 'Client satisfaction dashboard', 'lifecycle' => 'Client lifecycle stages', 'winback' => 'Winback automation', 'onboarding' => 'Client onboarding sequence', 'rewards' => 'Birthday, anniversary & milestone rewards', 'feedback' => 'Client feedback loop', 'complaints' => 'Complaint management', 'vip' => 'Client VIP program', 'family' => 'Family / group plan management', 'pause-resume' => 'Pause / resume subscriptions', 'wallets' => 'Client wallets (prepaid balance)', 'gift-credit' => 'Gift credit to a friend', 'loyalty' => 'Client loyalty points', 'push' => 'Client push notifications', 'session-alerts' => 'Client session alerts', 'usage-digest' => 'Client usage insights (weekly summary)', 'device-cleanup' => 'Client device cleanup', 'anti-sharing' => 'Anti-sharing enforcement', 'prepaid-cards' => 'Prepaid card resale', 'affiliates' => 'Affiliate tracking', 'community' => 'Community building', 'device-whitelist' => 'Client device whitelisting', 'feedback-widget' => 'Session-end feedback widget', 'global-search' => 'Global search', 'bulk-ops' => 'Bulk operations', 'scheduled-actions' => 'Scheduled actions', 'workflows' => 'Workflow builder', 'alert-rules' => 'Alert rules', 'digests' => 'Reseller digests', 'report-centre' => 'Report centre', 'history' => 'History, versions & trash', 'mobile-actions' => 'Mobile quick actions', 'shortcuts' => 'Keyboard shortcuts', 'widgets' => 'Dashboard widgets', 'staff-dashboards' => 'Per-staff dashboards', 'data-import-export' => 'Imports & exports', 'templates' => 'Template library', 'notification-channels' => 'Multi-channel notifications', 'accessibility' => 'Accessibility & appearance', 'offline' => 'Offline-first console', 'emergency-stop' => 'Emergency stop', 'investor-view' => 'Investor view', 'activity-log' => 'Staff activity log', 'kpi-snapshots' => 'End-of-day takings snapshot', 'segments' => 'Client tags & segments', 'saved-views' => 'Saved views', 'agent-toolkit' => 'Agent toolkit', 'sub-resellers' => 'Sub-resellers', 'franchise-kit' => 'Franchise kit', 'multi-tenant' => 'Multiple businesses', 'consignment' => 'Consignment stock', 'commissions' => 'Commissions', 'investor-pack' => 'Investor pack', 'business-plan' => 'Business plan generator', 'financing' => 'Loan & financing support', 'compliance-tracker' => 'Compliance tracker', 'tax-reports' => 'Tax reports', 'legal-templates' => 'Legal templates', 'marketplace' => 'Equipment marketplace', 'suppliers' => 'Supplier directory', 'group-buying' => 'Group buying', 'expansion-playbook' => 'Expansion playbook', 'benchmarks' => 'Benchmarks vs peers', 'peer-learning' => 'Peer learning', 'health-score' => 'Business health score', 'certification' => 'Reseller certification', 'academy' => 'Academy', 'goals' => 'Goals & performance reviews', 'growth-engine' => 'Growth engine', 'localisation' => 'Language & region',
        // EXTENDED FEATURES:END
    ];

    public function test_each_console_section_renders_its_own_page_from_the_shared_console_view(): void
    {
        foreach (self::SECTIONS as $slug => $title) {
            $r = $this->get('/reseller/'.$slug);
            $this->assertSame(200, $r->status(), $slug);
            $html = (string)$r->content();
            $this->assertStringContainsString('<title>'.e($title).' · RemitOva</title>', $html, $slug.' has its own title');
            $this->assertMatchesRegularExpression('/<body\b[^>]*\bdata-console-section="'.preg_quote($slug, '/').'"/', $html);
            $this->assertStringContainsString('href="/reseller/'.$slug.'" class="active" aria-current="page">', $html, 'the section bar marks the current page');
            $this->assertSame(1, preg_match_all('/aria-current="page"/', $html), 'exactly one current page in the bar');
            $this->assertGreaterThan(0, preg_match_all('/data-panel-section="[^"]*\b'.preg_quote($slug, '/').'\b[^"]*"/', $html), $slug.' shows at least one panel');
            $this->assertStringContainsString('body[data-console-section="'.$slug.'"] [data-panel-section]:not([data-panel-section~="'.$slug.'"]){display:none}', $html, 'other sections are hidden on this page');
            $this->assertStringContainsString('/assets/site.css', $html, 'section pages reuse the console stylesheet');
        }
        $this->get('/reseller/dashboard')->assertRedirect('/dashboard');
        $this->get('/reseller/settings')->assertRedirect('/security');
        $this->get('/reseller/profile')->assertRedirect('/security');
        $this->get('/reseller/nope')->assertStatus(404);
    }

    public function test_the_overview_links_to_every_section_and_every_panel_belongs_to_a_section(): void
    {
        $html = (string)$this->get('/dashboard')->assertStatus(200)->getContent();
        $this->assertStringContainsString('<title>Dashboard · RemitOva</title>', $html);
        $this->assertMatchesRegularExpression('/<body\b[^>]*\bdata-console-section="dashboard"/', $html, 'the overview shows the summary panels only');
        $this->assertStringContainsString('href="/dashboard" class="active" aria-current="page">Overview</a>', $html);
        $this->assertStringContainsString('body[data-console-section="dashboard"] [data-panel-section]:not([data-panel-section~="dashboard"]){display:none}', $html);
        $this->assertStringNotContainsString('<div class="quick-nav">', $html, 'the overview no longer repeats the section navigation (13.03)');
        foreach (['ovRevenueChart', 'ovSessionsChart', 'ovTopPackages', 'ovBySite', 'ovHealthTiles', 'ovRouterHealth', 'ovServices'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, 'the overview carries the '.$id.' analytics/health panel');
        }
        $this->assertStringContainsString('href="#hotspotTemplatesPanel"', $html, 'the sales-point form points at the portal theme picker');

        preg_match_all('/data-panel-section="([a-z0-9 -]+)"/', $html, $m); // section slugs are lower-case words with hyphens (activity-log, ai-churn); multi-section panels list them space-separated
        $used = [];
        foreach ($m[1] as $list) { foreach (preg_split('/ +/', trim($list)) as $slug) { $used[] = $slug; } }
        $used = array_values(array_unique($used));
        sort($used);
        $expected = array_keys(self::SECTIONS);
        $expected[] = 'dashboard';
        sort($expected);
        $this->assertSame($expected, $used, 'every section has panels and every panel has a known section');
        $this->assertGreaterThanOrEqual(17, count($m[1]), 'every console panel is assigned to a section');
        foreach (array_keys(self::SECTIONS) as $slug) {
            $this->assertStringContainsString('<a href="/reseller/'.$slug.'"', $html);
        }
    }

    public function test_both_consoles_take_keys_in_labelled_fields_never_json(): void
    {
        $reseller = (string)$this->get('/dashboard')->assertStatus(200)->getContent();
        $admin = (string)$this->get('/admin')->assertStatus(200)->getContent();
        foreach (['reseller console' => $reseller, 'platform console' => $admin] as $name => $html) {
            $this->assertStringNotContainsString("JSON.parse(f.get('credentials'))", $html, $name.' has no JSON credentials textarea');
            $this->assertStringNotContainsString('Credentials JSON', $html, $name);
            $this->assertStringNotContainsString('parts separated by ||', $html, $name.' has no || mini-syntax');
            $this->assertStringContainsString('function renderKeyFields(', $html, $name.' renders one labelled input per key');
            $this->assertStringContainsString('function readKeyFields(', $html, $name);
        }
        $this->assertStringContainsString('id="methodCredentialFields"', $reseller);
        $this->assertStringContainsString('id="smsCredentialFields"', $reseller);
        $this->assertStringContainsString('name="router_user"', $reseller, 'router logins are two plain fields');
        $this->assertStringContainsString('id="platformPayMethods"', $reseller, 'the RemitOva package panel lists every gateway');
        foreach (['function applyPlatformMethod(', 'function loadPlatformSubscription(', 'id="platformBankDetails"', 'id="platformClaimForm"', 'id="platformEmailField"', 'redirect_url', 'paid-via-paybill', 'platform_payment'] as $needle) {
            $this->assertStringContainsString($needle, $reseller, 'RemitOva package payment: '.$needle);
        }
        foreach (['id="gatewaysPanel"', 'id="gatewayCards"', 'id="smsCredentialFields"', 'id="invoicePaidDialog"', 'id="activateDialog"', 'data-admin-action="activate"', '/api/admin/platform/gateways', '/activate', 'function renderRepeater(', 'function bindRepeaters('] as $needle) {
            $this->assertStringContainsString($needle, $admin, 'platform console has '.$needle);
        }
        $this->assertStringNotContainsString('id="platformCredentialsForm"', $admin, 'the M-Pesa-only form is gone');
    }

    public function test_the_platform_console_has_one_section_per_menu_tab(): void
    {
        $html = (string)$this->get('/admin')->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('/<body\b[^>]*\bdata-console-section="overview"/', $html);
        preg_match_all('/data-section="([a-z-]+)"/', $html, $m);
        $expected = ['overview', 'resellers', 'plans', 'payments', 'kyc', 'ledger', 'commissions', 'sms-credits', 'messaging', 'monitoring', 'routers', 'audit', 'jobs', 'webhooks', 'storage', 'leaderboard', 'onboarding', 'bulk', 'announcements', 'maintenance', 'operations', 'settings', 'mail-settings', 'ai-providers', 'assistant-settings', 'social-login', 'feature-flags', 'api-keys', 'security', 'currency', 'themes-market', 'ab-tests', 'alerts', 'reports', 'status-page', 'kb', 'site-pages', 'changelog', 'email-previews', 'sandbox', 'pruning',
            // Extended admin set (sections G–V), one page per group
            'reseller-onboarding', 'reseller-lifecycle', 'reseller-network', 'licensing', 'billing-ops', 'reseller-controls', 'partners',
            'payment-ops', 'support-desk', 'support-quality', 'compliance', 'reliability', 'access-control',
            'growth-comms', 'enablement', 'bi', 'integrations', 'workflow', 'regional', 'ai',
            // Extended feature pages (sections AK–AM), in drawer order; synced from resources/views/admin.blade.php by scripts/extended_features/generate.py
            // EXTENDED FEATURES:BEGIN
            'ai-copilot', 'ai-anomalies', 'ai-forensics', 'ai-pricing', 'ai-churn', 'ai-briefings', 'ai-support-copilot', 'ai-triage', 'ai-copy', 'ai-translation', 'ai-documents', 'ai-summaries',
            'ai-fraud-scoring', 'ai-narration', 'ai-leakage', 'ai-models', 'ai-feedback', 'ai-onboarding-risk', 'ai-payment-failures', 'ai-capacity', 'multi-region', 'data-residency', 'compliance-packs', 'regional-payments',
            'regional-sms', 'regional-pricing', 'regional-legal', 'regional-support', 'regional-outages', 'regional-currency', 'partner-directory', 'tax-remittance', 'abuse-blocklists', 'regional-flags', 'legal-hold', 'experimentation',
            'flag-rollouts', 'changelog-automation', 'in-app-messaging', 'product-analytics', 'journey-analytics', 'admin-macros', 'approval-designer', 'incident-management', 'postmortems', 'change-freeze', 'compliance-calendar', 'contract-renewals',
            'backup-automation', 'data-lifecycle', 'bulk-imports', 'bulk-exports', 'admin-push', 'approval-inbox', 'upsell-engine', 'health-scoring', 'platform-forecasting', 'board-reporting', 'developer-platform', 'admin-branding',
            'consolidation', 'compliance-evidence', 'franchise-program', 'addon-marketplace', 'daily-digest', 'okr', 'team-performance', 'compliance-reports', 'sla-credits', 'reseller-loyalty', 'realtime-pnl', 'competitive-intelligence',
            'bi-connector', 'dbt-models', 'query-builder', 'admin-mobile', 'multi-currency-settlement', 'admin-sso', 'session-recording', 'radius-federation', 'reseller-sso', 'scim', 'webauthn', 'dsr-portal',
            'privacy-center', 'trust-center', 'vulnerability-disclosure', 'threat-intel', 'ai-safety',
            // EXTENDED FEATURES:END
        ];
        $this->assertSame($expected, $m[1], 'the drawer lists every page');
        foreach ($m[1] as $section) {
            $this->assertStringContainsString('body[data-console-section="'.$section.'"] [data-panel-section]:not([data-panel-section~="'.$section.'"]){display:none}', $html, $section.' hides the other tabs');
            $this->assertGreaterThan(0, preg_match_all('/data-panel-section="[^"]*\b'.$section.'\b[^"]*"/', $html), $section.' has panels');
        }
        $this->assertStringContainsString('function applySection(', $html, 'the hash routes to a section');
        $this->assertStringContainsString('<section class="panel" style="margin-top:18px" id="settingsPanel" data-panel-section="settings">', $html);
        $this->assertStringNotContainsString('type="password"', $html, 'the console itself is not a login page');
        $login = (string)$this->get('/admin/login')->assertStatus(200)->getContent();
        $this->assertStringContainsString('type="password"', $login, 'the platform console keeps its own login page');
        $this->assertStringNotContainsString('name="password"', $html, 'the console shell has no sign-in form');
        $this->assertStringContainsString('/api/admin/login', $login, 'the platform login posts to its own endpoint');
    }
}
