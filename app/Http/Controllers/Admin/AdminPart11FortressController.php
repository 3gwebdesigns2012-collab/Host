<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\DsarRequest;
use App\Models\MessagingDispatchLog;
use App\Models\MessagingProvider;
use App\Models\SecurityAuditLog;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantComplianceProfile;
use App\Models\TenantPerformanceBudget;
use App\Models\TenantSecurityPolicy;
use App\Models\TenantSeoConfig;
use App\Models\TenantSeoFile;
use App\Models\WafCustomRule;
use App\Services\SmartMessagingRouterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Admin Consoles for:
 * - Per-Tenant SEO Config, Head/Analytics Codes, robots.txt, llms.txt, .htaccess & security.txt
 * - 29 WhatsApp API + 20 Global SMS Providers & Smart Auto-Routing Simulator
 * - Part 11 Security Fortress (SHA-256 hash-chained audit logs, WAF rules, Compliance/DSAR)
 * - Part 11 Sub-1-Second Performance Budgets & RUM Telemetry
 */
class AdminPart11FortressController extends Controller
{
    // ══════════════════════════════════════════════════════════════════════════
    // 1. PER-TENANT SEO HEAD CODES + ROBOTS.TXT / LLMS.TXT / .HTACCESS EDITOR
    // ══════════════════════════════════════════════════════════════════════════

    public function seoFilesIndex(Request $request): View
    {
        $tenants = Tenant::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $tid = (int) $request->query('tenant_id', function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1);
        $activeTenant = $tenants->firstWhere('id', $tid) ?? $tenants->first();
        $tid = $activeTenant ? (int) $activeTenant->id : 1;

        $seoCfg = TenantSeoConfig::forTenant($tid);
        $files = TenantSeoFile::query()->where('tenant_id', $tid)->get()->keyBy('file_type');

        $baseUrl = $activeTenant ? rtrim($activeTenant->baseUrl(), '/') : rtrim(url('/'), '/');
        $robotsContent = $files->get('robots')?->content ?? "User-agent: *\nDisallow: /admin/\nDisallow: /portal/\nDisallow: /account/\nDisallow: /api/\n\nSitemap: {$baseUrl}/sitemap-index.xml\nSitemap: {$baseUrl}/sitemap.xml\nSitemap: {$baseUrl}/sitemap-services.xml\n";
        $llmsContent = $files->get('llms')?->content ?? "# ".($activeTenant?->name ?? 'Remitova')."\n\n> IT services company serving ".($activeTenant?->country_name ?? 'Africa').".\n\n- Canonical Base: {$baseUrl}\n- Sitemap Index: {$baseUrl}/sitemap-index.xml\n- Services: {$baseUrl}/services\n- Careers: {$baseUrl}/careers\n- Trust Center: {$baseUrl}/trust-center\n";
        $tenantHtaccess = $files->get('htaccess')?->content ?? "# Per-tenant Apache / LiteSpeed directives for {$baseUrl}\n# Keep multi-tenant routing active — never force cross-domain redirects here.\nRewriteRule ^(manifest\\.json|robots\\.txt|llms\\.txt|sitemap.*\\.xml)$ index.php [L,NC]\n";
        $securityTxt = $files->get('security_txt')?->content ?? "Contact: {$baseUrl}/trust-center\nExpires: ".now()->addYear()->toIso8601String()."\nPreferred-Languages: en, sw, fr, ar\nCanonical: {$baseUrl}/.well-known/security.txt\n";

        $rootHtaccess = is_file(base_path('.htaccess')) ? (string) File::get(base_path('.htaccess')) : '';
        $publicHtaccess = is_file(public_path('.htaccess')) ? (string) File::get(public_path('.htaccess')) : '';
        $brokenLinks = DB::table('seo_broken_links')->where('tenant_id', $tid)->orderByDesc('hits')->limit(30)->get();

        $secFlags = \App\Models\TenantSetting::query()
            ->where('tenant_id', $tid)
            ->where('group', 'security')
            ->whereIn('key', ['publish_security_txt', 'show_security_txt_on_trust_center', 'hide_email_in_security_txt'])
            ->pluck('value', 'key');
        $publishSecurityTxt = $secFlags->has('publish_security_txt') ? filter_var($secFlags->get('publish_security_txt'), FILTER_VALIDATE_BOOLEAN) : true;
        $showSecurityTxtOnTrust = $secFlags->has('show_security_txt_on_trust_center') ? filter_var($secFlags->get('show_security_txt_on_trust_center'), FILTER_VALIDATE_BOOLEAN) : false;
        $hideEmailInSecurityTxt = $secFlags->has('hide_email_in_security_txt') ? filter_var($secFlags->get('hide_email_in_security_txt'), FILTER_VALIDATE_BOOLEAN) : false;

        return view('admin.settings.seo-files', compact(
            'tenants', 'activeTenant', 'tid', 'seoCfg',
            'robotsContent', 'llmsContent', 'tenantHtaccess', 'securityTxt',
            'rootHtaccess', 'publicHtaccess', 'brokenLinks', 'files',
            'publishSecurityTxt', 'showSecurityTxtOnTrust', 'hideEmailInSecurityTxt'
        ));
    }

    public function saveSeoConfig(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'ga4_id' => 'nullable|string|max:64',
            'gtm_id' => 'nullable|string|max:64',
            'meta_pixel_id' => 'nullable|string|max:64',
            'google_verification' => 'nullable|string|max:140',
            'bing_verification' => 'nullable|string|max:140',
            'yandex_verification' => 'nullable|string|max:140',
            'indexnow_key' => 'nullable|string|max:96',
            'geo_region' => 'nullable|string|max:16',
            'geo_placename' => 'nullable|string|max:80',
            'geo_icbm' => 'nullable|string|max:48',
            'default_meta_title' => 'nullable|string|max:190',
            'default_meta_description' => 'nullable|string|max:320',
            'crawl_delay' => 'nullable|integer|min:0|max:30',
            'custom_head_code' => 'nullable|string|max:65535',
            'custom_body_start_code' => 'nullable|string|max:65535',
            'custom_body_end_code' => 'nullable|string|max:65535',
        ]);

        $tid = (int) $data['tenant_id'];
        $cfg = TenantSeoConfig::forTenant($tid);
        $prevMetaTitle = trim((string) ($cfg->default_meta_title ?? ''));
        $prevMetaDesc = trim((string) ($cfg->default_meta_description ?? ''));
        $old = $cfg->only(['ga4_id', 'gtm_id', 'meta_pixel_id', 'google_verification', 'block_ai_scrapers']);

        $cfg->fill(array_merge($data, [
            'block_ai_scrapers' => $request->boolean('block_ai_scrapers'),
            'noindex_filtered_pages' => $request->boolean('noindex_filtered_pages'),
            'noindex_search_results' => $request->boolean('noindex_search_results'),
            'noindex_sort_pages' => $request->boolean('noindex_sort_pages'),
            'enable_hreflang' => $request->boolean('enable_hreflang'),
            'enable_schema_jsonld' => $request->boolean('enable_schema_jsonld'),
            'sitemap_auto_ping' => $request->boolean('sitemap_auto_ping'),
            'crawl_delay' => (int) ($data['crawl_delay'] ?? 1),
            'updated_by' => auth()->id(),
        ]))->save();

        $newMetaTitle = trim((string) ($data['default_meta_title'] ?? ''));
        $newMetaDesc = trim((string) ($data['default_meta_description'] ?? ''));
        \App\Support\SeoMetaResolver::syncSavedMeta(
            ($newMetaTitle !== '' && ($newMetaTitle !== $prevMetaTitle || ! \App\Support\SeoMetaResolver::isFactoryDefaultTitle($newMetaTitle))) ? $newMetaTitle : null,
            ($newMetaDesc !== '' && ($newMetaDesc !== $prevMetaDesc || ! \App\Support\SeoMetaResolver::isFactoryDefaultDescription($newMetaDesc))) ? $newMetaDesc : null,
            $tid,
            true,
            auth()->id()
        );

        foreach ([
            'publish_security_txt' => $request->boolean('publish_security_txt') ? '1' : '0',
            'show_security_txt_on_trust_center' => $request->boolean('show_security_txt_on_trust_center') ? '1' : '0',
            'hide_email_in_security_txt' => $request->boolean('hide_email_in_security_txt') ? '1' : '0',
        ] as $sKey => $sVal) {
            \App\Models\TenantSetting::query()->updateOrCreate(
                ['tenant_id' => $tid, 'group' => 'security', 'key' => $sKey],
                ['value' => $sVal, 'type' => 'boolean', 'inherit_from_primary' => false, 'updated_by' => auth()->id()]
            );
        }

        Cache::forget("tenant:{$tid}:seo_cfg_v1");
        AdminAuditLog::recordChange('tenant_seo', "tenant_{$tid}_head_config", $old, $cfg->only(['ga4_id', 'gtm_id', 'meta_pixel_id', 'google_verification', 'block_ai_scrapers']));
        SecurityAuditLog::record('seo.config.updated', 'info', 'tenant', (string) $tid);

        return redirect()->route('admin.settings.seo-files', ['tenant_id' => $tid])
            ->with('success', 'Per-tenant SEO, Analytics & custom head/body code settings saved.');
    }

    public function saveTenantSeoFile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'file_type' => 'required|string|in:robots,llms,htaccess,security_txt',
            'content' => 'required|string|max:262144',
            'reset_default' => 'nullable|boolean',
        ]);

        $tid = (int) $data['tenant_id'];
        $existing = TenantSeoFile::query()->where('tenant_id', $tid)->where('file_type', $data['file_type'])->first();
        $history = (array) ($existing?->history_json ?? []);
        if ($existing) {
            array_unshift($history, ['at' => now()->toIso8601String(), 'by' => auth()->id(), 'sha1' => sha1($existing->content), 'preview' => mb_substr($existing->content, 0, 200)]);
            $history = array_slice($history, 0, 8);
        }

        TenantSeoFile::query()->updateOrCreate(
            ['tenant_id' => $tid, 'file_type' => $data['file_type']],
            [
                'content' => $data['content'],
                'is_custom' => ! $request->boolean('reset_default'),
                'history_json' => $history,
                'updated_by' => auth()->id(),
            ]
        );

        AdminAuditLog::recordChange('tenant_seo_files', "{$tid}:{$data['file_type']}", ['exists' => (bool) $existing], ['bytes' => strlen($data['content'])]);
        SecurityAuditLog::record('seo.file.updated', 'warning', 'tenant_seo_file', "{$tid}:{$data['file_type']}");

        return redirect()->route('admin.settings.seo-files', ['tenant_id' => $tid])
            ->with('success', strtoupper($data['file_type']).' saved for tenant #'.$tid.'.');
    }

    public function saveServerHtaccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target' => 'required|string|in:root,public',
            'content' => 'required|string|max:131072',
            'tenant_id' => 'nullable|integer',
        ]);

        $path = $data['target'] === 'public' ? public_path('.htaccess') : base_path('.htaccess');
        $backupDir = storage_path('app/private/admin-file-backups');
        if (! is_dir($backupDir)) {
            File::makeDirectory($backupDir, 0750, true);
        }
        if (is_file($path)) {
            File::put($backupDir.'/'.date('Ymd_His')."_htaccess_{$data['target']}.bak", (string) File::get($path));
        }
        File::put($path, $data['content']);

        SecurityAuditLog::record('server.htaccess.updated', 'critical', 'htaccess', $data['target']);
        AdminAuditLog::recordChange('server_htaccess', $data['target'], null, ['bytes' => strlen($data['content'])]);

        return redirect()->route('admin.settings.seo-files', ['tenant_id' => $data['tenant_id'] ?? 1])
            ->with('success', ($data['target'] === 'public' ? 'public/.htaccess' : 'Root .htaccess').' saved (automatic backup stored).');
    }

    public function pingIndexNow(Request $request): RedirectResponse
    {
        $tid = (int) $request->input('tenant_id', 1);
        $tenant = Tenant::query()->find($tid);
        $cfg = TenantSeoConfig::forTenant($tid);
        if (! $tenant || empty($cfg->indexnow_key)) {
            return back()->with('error', 'Configure an IndexNow API key for this tenant first.');
        }

        $url = rtrim($tenant->baseUrl(), '/').'/sitemap-index.xml';
        try {
            Http::timeout(6)->post('https://api.indexnow.org/indexnow', [
                'host' => $tenant->primary_domain,
                'key' => $cfg->indexnow_key,
                'urlList' => [rtrim($tenant->baseUrl(), '/'), $url],
            ]);
        } catch (Throwable) {
        }
        $cfg->update(['last_indexnow_ping_at' => now()]);

        return back()->with('success', "IndexNow ping queued for {$tenant->primary_domain}.");
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 2. 29 WHATSAPP API + 20 GLOBAL SMS PROVIDERS + SMART AUTO-ROUTER
    // ══════════════════════════════════════════════════════════════════════════

    public function messagingIndex(Request $request, SmartMessagingRouterService $router): View
    {
        $channel = $request->query('channel') === 'sms' ? 'sms' : ($request->query('channel') === 'all' ? 'all' : 'whatsapp');
        $q = trim((string) $request->query('q', ''));

        $providers = MessagingProvider::query()
            ->when($channel !== 'all', fn ($qr) => $qr->where('channel', $channel))
            ->when($q !== '', fn ($qr) => $qr->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('region_focus', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%")))
            ->orderByDesc('is_active')
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        $counts = [
            'whatsapp' => MessagingProvider::query()->where('channel', 'whatsapp')->count(),
            'whatsapp_active' => MessagingProvider::query()->where('channel', 'whatsapp')->where('is_active', true)->count(),
            'sms' => MessagingProvider::query()->where('channel', 'sms')->count(),
            'sms_active' => MessagingProvider::query()->where('channel', 'sms')->where('is_active', true)->count(),
        ];

        $simPhone = trim((string) $request->query('sim_phone', ''));
        $simChannel = $request->query('sim_channel', 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        $simResult = $simPhone !== '' ? $router->evaluateRouting($simChannel, $simPhone) : null;

        $logs = MessagingDispatchLog::query()->latest('id')->limit(30)->get();
        $smartRouterEnabled = (bool) Setting::getValue('sms.smart_router_enabled', true);

        return view('admin.settings.messaging-providers', compact(
            'providers', 'channel', 'q', 'counts', 'simPhone', 'simChannel', 'simResult', 'logs', 'smartRouterEnabled'
        ));
    }

    public function messagingUpdate(Request $request, MessagingProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'api_base_url' => 'nullable|string|max:255',
            'auth_type' => 'nullable|string|in:bearer,basic,header,query,oauth,custom',
            'api_key' => 'nullable|string|max:500',
            'api_secret' => 'nullable|string|max:500',
            'account_sid' => 'nullable|string|max:140',
            'sender_id' => 'nullable|string|max:80',
            'priority' => 'required|integer|min:1|max:999',
            'credit_balance' => 'required|numeric|min:0',
            'cost_per_message' => 'required|numeric|min:0',
            'balance_currency' => 'required|string|max:8',
            'min_balance_threshold' => 'nullable|numeric|min:0',
            'supported_countries' => 'nullable|string|max:400',
            'supported_telcos' => 'nullable|string|max:400',
        ]);

        $parseList = static function (?string $raw): array {
            $items = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $raw)))));

            return $items !== [] ? $items : ['*'];
        };

        $provider->fill([
            'api_base_url' => $data['api_base_url'] ?? $provider->api_base_url,
            'auth_type' => $data['auth_type'] ?? $provider->auth_type,
            'account_sid' => $data['account_sid'] ?? null,
            'sender_id' => $data['sender_id'] ?? null,
            'priority' => (int) $data['priority'],
            'credit_balance' => (float) $data['credit_balance'],
            'cost_per_message' => (float) $data['cost_per_message'],
            'balance_currency' => strtoupper($data['balance_currency']),
            'min_balance_threshold' => (float) ($data['min_balance_threshold'] ?? 0),
            'is_active' => $request->boolean('is_active'),
            'supports_international' => $request->boolean('supports_international'),
            'supports_otp' => $request->boolean('supports_otp'),
            'supports_media' => $request->boolean('supports_media'),
            'supported_countries_json' => array_map('strtoupper', $parseList($data['supported_countries'] ?? '*')),
            'supported_telcos_json' => array_map('strtolower', $parseList($data['supported_telcos'] ?? '*')),
            'last_balance_check_at' => now(),
        ]);

        if (! empty($data['api_key'])) {
            $provider->setPlainApiKey($data['api_key']);
        }
        if (! empty($data['api_secret'])) {
            $provider->setPlainApiSecret($data['api_secret']);
        }
        $provider->save();

        AdminAuditLog::recordChange('messaging_providers', $provider->slug, null, [
            'is_active' => $provider->is_active,
            'credit_balance' => $provider->credit_balance,
            'priority' => $provider->priority,
        ], 'updated', true);

        return back()->with('success', "{$provider->name} updated (Balance: {$provider->credit_balance} {$provider->balance_currency}, Priority #{$provider->priority}).");
    }

    public function messagingToggleGlobal(Request $request): RedirectResponse
    {
        Setting::setValue('sms.smart_router_enabled', $request->boolean('smart_router_enabled') ? '1' : '0', 'sms', 'boolean');

        return back()->with('success', 'Smart global auto-routing preference updated.');
    }

    public function messagingSendTest(Request $request, SmartMessagingRouterService $router): RedirectResponse
    {
        $data = $request->validate([
            'channel' => 'required|string|in:whatsapp,sms',
            'phone' => 'required|string|max:40',
            'message' => 'required|string|max:500',
            'dry_run' => 'nullable|boolean',
        ]);

        $log = $router->send($data['channel'], $data['phone'], $data['message'], 'admin_test', $request->boolean('dry_run'));

        return back()->with(
            in_array($log->status, ['sent', 'simulated'], true) ? 'success' : 'error',
            "Status: {$log->status} | Country: {$log->detected_country} | Telco: {$log->detected_telco} | {$log->routing_reason}"
        );
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 3. PART 11 — SECURITY FORTRESS, IMMUTABLE SHA-256 LOGS, WAF & COMPLIANCE
    // ══════════════════════════════════════════════════════════════════════════

    public function securityFortressIndex(Request $request): View
    {
        $tenants = Tenant::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $tid = (int) $request->query('tenant_id', function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1);
        $policy = TenantSecurityPolicy::forTenant($tid);
        $compliance = TenantComplianceProfile::query()->firstOrCreate(['tenant_id' => $tid]);
        $wafRules = WafCustomRule::query()
            ->where(static fn ($q) => $q->where('tenant_id', $tid)->orWhereNull('tenant_id'))
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get();
        $auditLogs = SecurityAuditLog::query()->orderByDesc('id')->limit(50)->get();
        $chainStatus = SecurityAuditLog::verifyChain(500);
        $dsarRequests = DsarRequest::query()->with('user:id,name,email')->where(static fn ($q) => $q->where('tenant_id', $tid)->orWhereNull('tenant_id'))->latest('id')->limit(30)->get();

        return view('admin.settings.security-fortress', compact(
            'tenants', 'tid', 'policy', 'compliance', 'wafRules', 'auditLogs', 'chainStatus', 'dsarRequests'
        ));
    }

    public function saveSecurityPolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'password_hash_driver' => 'required|string|in:bcrypt,argon2id',
            'bcrypt_cost' => 'required|integer|min:10|max:15',
            'session_lifetime_minutes' => 'required|integer|min:15|max:1440',
            'session_samesite' => 'required|string|in:lax,strict,none',
            'max_concurrent_sessions' => 'required|integer|min:1|max:20',
            'login_throttle_per_min' => 'required|integer|min:1|max:60',
            'register_throttle_per_min' => 'required|integer|min:1|max:60',
            'otp_throttle_per_min' => 'required|integer|min:1|max:30',
            'api_throttle_per_min' => 'required|integer|min:10|max:1000',
            'search_throttle_per_min' => 'required|integer|min:5|max:500',
            'payment_throttle_per_min' => 'required|integer|min:1|max:60',
            'lockout_max_attempts' => 'required|integer|min:3|max:50',
            'lockout_cooldown_minutes' => 'required|integer|min:1|max:240',
            'csp_mode' => 'required|string|in:off,report_only,enforce',
            'audit_retention_years' => 'required|integer|min:1|max:15',
            'admin_ip_allowlist' => 'nullable|string|max:1000',
            'blocked_countries' => 'nullable|string|max:500',
            'security_contact_email' => 'nullable|email|max:160',
        ]);

        $tid = (int) $data['tenant_id'];
        $policy = TenantSecurityPolicy::forTenant($tid);
        $old = $policy->only(['bcrypt_cost', 'enforce_admin_2fa', 'waf_enabled', 'csp_mode']);

        $csvArr = static fn (?string $s): array => array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $s)))));

        $policy->fill(array_merge($data, [
            'password_pepper_enabled' => $request->boolean('password_pepper_enabled'),
            'hibp_breach_check' => $request->boolean('hibp_breach_check'),
            'enforce_admin_2fa' => $request->boolean('enforce_admin_2fa'),
            'require_2fa_sensitive_actions' => $request->boolean('require_2fa_sensitive_actions'),
            'session_encrypt' => $request->boolean('session_encrypt'),
            'session_bind_ip_ua' => $request->boolean('session_bind_ip_ua'),
            'block_tor_exit_nodes' => $request->boolean('block_tor_exit_nodes'),
            'flag_vpn_proxy_admin' => $request->boolean('flag_vpn_proxy_admin'),
            'notify_new_device_login' => $request->boolean('notify_new_device_login'),
            'strip_image_exif' => $request->boolean('strip_image_exif'),
            'sanitize_pdf_svg_uploads' => $request->boolean('sanitize_pdf_svg_uploads'),
            'escape_csv_formulas' => $request->boolean('escape_csv_formulas'),
            'ssrf_url_guard' => $request->boolean('ssrf_url_guard'),
            'hsts_preload' => $request->boolean('hsts_preload'),
            'pii_column_encryption' => $request->boolean('pii_column_encryption'),
            'waf_enabled' => $request->boolean('waf_enabled'),
            'kyc_strict_mode' => $request->boolean('kyc_strict_mode'),
            'admin_ip_allowlist_json' => $csvArr($data['admin_ip_allowlist'] ?? ''),
            'blocked_countries_json' => array_map('strtoupper', $csvArr($data['blocked_countries'] ?? '')),
            'updated_by' => auth()->id(),
        ]))->save();

        SecurityAuditLog::record('security.policy.updated', 'warning', 'tenant', (string) $tid, $old, $policy->only(['bcrypt_cost', 'enforce_admin_2fa', 'waf_enabled', 'csp_mode']));
        AdminAuditLog::recordChange('security_fortress', "tenant_{$tid}", $old, $policy->only(['bcrypt_cost', 'enforce_admin_2fa', 'waf_enabled', 'csp_mode']));

        return redirect()->route('admin.settings.security-fortress', ['tenant_id' => $tid])
            ->with('success', 'Per-tenant security & rate-limit policy saved and chained to immutable audit log.');
    }

    public function saveWafRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'nullable|integer',
            'code' => 'required|string|max:48',
            'name' => 'required|string|max:120',
            'category' => 'required|string|in:owasp,sqli,xss,lfi,bot,ratelimit,custom',
            'target_field' => 'required|string|in:any,query,body,header,user_agent,uri',
            'pattern' => 'required|string|max:350',
            'action' => 'required|string|in:block,log,challenge',
            'severity' => 'required|string|in:info,warning,high,critical',
        ]);

        WafCustomRule::query()->updateOrCreate(
            ['tenant_id' => $data['tenant_id'] ?: null, 'code' => strtoupper(trim($data['code']))],
            array_merge($data, ['is_active' => $request->boolean('is_active', true)])
        );

        SecurityAuditLog::record('waf.rule.saved', 'warning', 'waf_rule', strtoupper($data['code']));

        return back()->with('success', 'WAF rule saved.');
    }

    public function exportSecurityLogs(): StreamedResponse
    {
        $rows = SecurityAuditLog::query()->orderByDesc('id')->limit(2000)->get();

        return response()->streamDownload(static function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out) {
                fputcsv($out, ['ID', 'Tenant', 'Event', 'Severity', 'Actor', 'IP', 'Target', 'PrevHash', 'EntryHash', 'CreatedAt']);
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id,
                        $r->tenant_id,
                        SecurityAuditLog::csvSafe($r->event),
                        $r->severity,
                        $r->actor_id ?? '',
                        SecurityAuditLog::csvSafe($r->ip_address),
                        SecurityAuditLog::csvSafe(($r->target_type ?? '').':'.($r->target_id ?? '')),
                        $r->prev_hash,
                        $r->entry_hash,
                        optional($r->created_at)->toIso8601String(),
                    ]);
                }
                fclose($out);
            }
        }, 'security-audit-log-'.date('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 4. PART 11 — SUB-1-SECOND PERFORMANCE BUDGETS & RUM DASHBOARD
    // ══════════════════════════════════════════════════════════════════════════

    public function performanceIndex(Request $request): View
    {
        $tenants = Tenant::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $tid = (int) $request->query('tenant_id', function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1);
        $budget = TenantPerformanceBudget::forTenant($tid);

        $rumStats = DB::table('performance_rum_samples')
            ->where('tenant_id', $tid)
            ->selectRaw('COUNT(*) as samples, ROUND(AVG(ttfb_ms)) as avg_ttfb, ROUND(AVG(fcp_ms)) as avg_fcp, ROUND(AVG(lcp_ms)) as avg_lcp, ROUND(AVG(cls_score), 3) as avg_cls, ROUND(AVG(inp_ms)) as avg_inp')
            ->first();

        $recentSamples = DB::table('performance_rum_samples')
            ->where('tenant_id', $tid)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('admin.settings.performance-budgets', compact('tenants', 'tid', 'budget', 'rumStats', 'recentSamples'));
    }

    public function savePerformanceBudget(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'target_ttfb_ms' => 'required|integer|min:50|max:2000',
            'target_fcp_ms' => 'required|integer|min:200|max:5000',
            'target_lcp_ms' => 'required|integer|min:300|max:6000',
            'target_cls' => 'required|numeric|min:0|max:1',
            'target_inp_ms' => 'required|integer|min:20|max:1000',
            'target_tbt_ms' => 'required|integer|min:20|max:1000',
            'target_mobile_lighthouse' => 'required|integer|min:50|max:100',
            'target_desktop_lighthouse' => 'required|integer|min:50|max:100',
            'max_total_kb' => 'required|integer|min:100|max:5000',
            'max_html_kb' => 'required|integer|min:10|max:500',
            'max_css_kb' => 'required|integer|min:5|max:500',
            'max_js_kb' => 'required|integer|min:10|max:1000',
            'max_hero_image_kb' => 'required|integer|min:20|max:1000',
            'max_requests' => 'required|integer|min:5|max:200',
            'max_db_queries' => 'required|integer|min:5|max:200',
            'public_cache_ttl_seconds' => 'required|integer|min:0|max:86400',
            'cdn_provider' => 'required|string|in:cloudflare,bunny,fastly,cloudfront,none',
        ]);

        $tid = (int) $data['tenant_id'];
        $budget = TenantPerformanceBudget::forTenant($tid);
        $budget->fill(array_merge($data, [
            'enable_rum_collection' => $request->boolean('enable_rum_collection'),
            'enable_lazy_images' => $request->boolean('enable_lazy_images'),
            'enable_early_hints' => $request->boolean('enable_early_hints'),
            'enable_speculation_rules' => $request->boolean('enable_speculation_rules'),
            'updated_by' => auth()->id(),
        ]))->save();

        AdminAuditLog::recordChange('performance_budgets', "tenant_{$tid}", null, $budget->only(['target_ttfb_ms', 'target_lcp_ms', 'cdn_provider']));

        return redirect()->route('admin.settings.performance-budgets', ['tenant_id' => $tid])
            ->with('success', 'Per-tenant sub-1-second performance budgets updated.');
    }
}
