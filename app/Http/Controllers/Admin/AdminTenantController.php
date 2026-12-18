<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantAiBrandSuggestion;
use App\Models\TenantAuditLog;
use App\Models\TenantBranding;
use App\Models\TenantCurrency;
use App\Models\TenantDomain;
use App\Models\TenantFeatureFlag;
use App\Models\User;
use App\Models\TenantLanguage;
use App\Models\TenantLegalPage;
use App\Models\TenantPaymentGateway;
use App\Services\CountryContentSeederService;
use App\Services\TenantAiBrandingService;
use App\Services\TenantManager;
use App\Services\TenantProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Parts 51–59: Global Super-Admin Multi-Tenancy Management, Switcher,
 * 13-Step Onboarding Wizard, AI Branding Studio, Gateways, Currencies,
 * Languages/Translations, SEO, Legal Pages & Per-Country Seeding.
 */
class AdminTenantController extends Controller
{
    public function __construct(
        protected TenantManager $tenants,
        protected TenantProvisioningService $provisioning,
        protected TenantAiBrandingService $aiBranding,
    ) {}

    protected function authorizeSuperAdmin(Request $request): void
    {
        $u = $request->user();
        if (! $u || ! $u->isGlobalSuperAdmin()) {
            abort(403, 'Only Global Super Administrators can manage multi-country tenants.');
        }
    }

    /**
     * Global Aggregate Multi-Tenant Dashboard & Directory.
     */
    public function index(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        $status = trim((string) $request->query('status', ''));
        $bloc = trim((string) $request->query('bloc', ''));
        $q = trim((string) $request->query('q', ''));
        $showTrashed = $request->boolean('trashed');

        $query = ($showTrashed ? Tenant::onlyTrashed() : Tenant::query())
            ->with(['branding', 'country', 'domains'])
            ->withCount(['domains', 'regions', 'towns', 'paymentGateways', 'languages']);

        if ($status !== '') {
            $query->where('status', $status);
        }
        if ($q !== '') {
            $query->where(fn ($sub) => $sub
                ->where('name', 'like', "%{$q}%")
                ->orWhere('slug', 'like', "%{$q}%")
                ->orWhere('country_name', 'like', "%{$q}%")
                ->orWhere('primary_domain', 'like', "%{$q}%"));
        }
        if ($bloc !== '') {
            $codes = Country::query()->where('region_bloc', strtoupper($bloc))->pluck('code');
            $query->whereIn('country_code', $codes);
        }

        $tenantsList = $query
            ->orderByDesc('is_primary')
            ->orderByDesc('is_pinned')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'maintenance' THEN 1 WHEN 'coming_soon' THEN 2 WHEN 'inactive' THEN 3 ELSE 4 END")
            ->orderBy('name')
            ->get();

        // Aggregate cross-tenant comparison metrics
        $userCounts = Schema::hasColumn('users', 'tenant_id')
            ? DB::table('users')->select('tenant_id', DB::raw('COUNT(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id')->all()
            : [];
        $orderCounts = Schema::hasTable('remitova_orders') && Schema::hasColumn('remitova_orders', 'tenant_id')
            ? DB::table('remitova_orders')->select('tenant_id', DB::raw('COUNT(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id')->all()
            : [];
        $activeOrderCounts = Schema::hasTable('remitova_orders') && Schema::hasColumn('remitova_orders', 'tenant_id')
            ? DB::table('remitova_orders')->whereIn('status', ['pending', 'processing', 'active'])->select('tenant_id', DB::raw('COUNT(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id')->all()
            : [];
        $revenueByTenant = Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'tenant_id')
            ? DB::table('transactions')->where('status', 'success')->select('tenant_id', DB::raw('SUM(amount) as s'))->groupBy('tenant_id')->pluck('s', 'tenant_id')->all()
            : [];
        $ticketCounts = Schema::hasTable('remitova_tickets') && Schema::hasColumn('remitova_tickets', 'tenant_id')
            ? DB::table('remitova_tickets')->whereIn('status', ['open', 'in_progress', 'customer_reply'])->select('tenant_id', DB::raw('COUNT(*) as c'))->groupBy('tenant_id')->pluck('c', 'tenant_id')->all()
            : [];

        // Normalize total revenue to USD using country exchange rates
        $fxRates = Country::query()->pluck('exchange_rate_to_usd', 'code')->all();
        $totalRevenueUsd = 0.0;
        foreach (Tenant::query()->get(['id', 'country_code']) as $tRow) {
            $local = (float) ($revenueByTenant[$tRow->id] ?? 0);
            $rate = max(0.0001, (float) ($fxRates[$tRow->country_code] ?? 1));
            $totalRevenueUsd += ($local / $rate);
        }

        $stats = [
            'total_tenants' => Tenant::query()->count(),
            'active_tenants' => Tenant::query()->where('status', 'active')->count(),
            'inactive_tenants' => Tenant::query()->where('status', 'inactive')->count(),
            'trashed_tenants' => Tenant::onlyTrashed()->count(),
            'total_countries' => Country::query()->count(),
            'total_users' => array_sum($userCounts),
            'total_orders' => array_sum($orderCounts),
            'total_revenue_usd' => round($totalRevenueUsd, 2),
            'open_tickets' => array_sum($ticketCounts),
        ];

        $strictUnknownDomain = filter_var(Setting::getValue('multitenancy.strict_unknown_domain', '0'), FILTER_VALIDATE_BOOLEAN);
        $recentLogs = TenantAuditLog::query()->with(['tenant:id,name,slug', 'user:id,name'])->latest('created_at')->limit(12)->get();

        return view('admin.tenants.index', compact(
            'tenantsList', 'stats', 'userCounts', 'orderCounts', 'activeOrderCounts',
            'revenueByTenant', 'ticketCounts', 'status', 'bloc', 'q', 'showTrashed',
            'strictUnknownDomain', 'recentLogs'
        ));
    }

    /**
     * Quick switcher between a specific country tenant (returning directly to that country
     * tenant's admin dashboard) or Global ("All Tenants") view.
     */
    public function switchTenant(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        // Always release any middleware-forced tenant root URL before building redirect targets
        // so returning from a non-primary tenant never redirects to a stale cross-origin host.
        \Illuminate\Support\Facades\URL::forceRootUrl(null);

        $slug = strtolower(trim((string) $request->input('tenant', $request->query('tenant', 'global'))));
        if (in_array($slug, ['global', 'all', ''], true)) {
            $this->tenants->enterGlobalView(true);
            $dest = (string) $request->input('to', $request->query('to', '')) === 'dashboard'
                ? '/admin/remitova'
                : '/admin/tenants';

            return redirect()->to($dest)->with('success', 'Switched to Global View (All Tenants).');
        }

        if ($slug === 'primary') {
            $tenant = $this->tenants->primary() ?? Tenant::query()->orderBy('id')->firstOrFail();
        } else {
            $tenant = Tenant::query()
                ->where('slug', $slug)
                ->orWhere('country_code', strtoupper($slug))
                ->firstOrFail();
        }

        $this->tenants->rememberAdminSwitch($tenant->slug);
        $this->tenants->setCurrent($tenant);
        $this->tenants->audit($tenant->id, 'tenant.switched', 'admin', 'Tenant', $tenant->slug);

        $flag = \App\Services\TenantManager::flagEmojiFor($tenant->country_code, $tenant->country?->flag_emoji);
        $label = trim("{$flag} {$tenant->name} ({$tenant->country_name} · {$tenant->primary_domain})");

        // Explicit live-domain handoff only when caller requests `open_domain=1`
        if ($request->boolean('open_domain') && ! empty($tenant->primary_domain)) {
            $reqHost = $this->tenants->normalizeDomain($request->getHost());
            $targetHost = $this->tenants->normalizeDomain($tenant->primary_domain);
            if ($targetHost !== '' && $targetHost !== $reqHost && ! $this->tenants->isLocalOrPreviewHost($reqHost)) {
                $scheme = $request->isSecure() ? 'https' : 'http';

                return redirect()->away("{$scheme}://{$targetHost}/admin/remitova");
            }
        }

        $redirectTo = trim((string) $request->input('redirect', $request->query('redirect', '')));
        if ($redirectTo !== '' && str_starts_with($redirectTo, '/admin') && ! str_starts_with($redirectTo, '//')) {
            return redirect()->to($redirectTo)->with('success', "Switched to {$label} dashboard.");
        }

        return redirect()->to('/admin/remitova')->with('success', "Switched to {$label} dashboard.");
    }

    public function saveGlobalPolicy(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        Setting::setValue('multitenancy.strict_unknown_domain', $request->boolean('strict_unknown_domain') ? '1' : '0', 'multitenancy', 'boolean');

        return back()->with('success', 'Global multi-tenancy resolution policy saved.');
    }

    /**
     * 13-Step Tenant Creation & Onboarding Wizard.
     */
    public function create(Request $request): View
    {
        $this->authorizeSuperAdmin($request);

        if (Country::query()->count() === 0) {
            app(CountryContentSeederService::class)->seedCountries();
        }

        $countries = Country::query()->orderBy('sort_order')->get();
        $existingTenants = Tenant::query()->orderByDesc('is_primary')->orderBy('name')->get(['id', 'name', 'slug', 'country_code']);
        $fonts = $this->aiBranding->suggestTypography();

        return view('admin.tenants.create', compact('countries', 'existingTenants', 'fonts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'country_code' => 'required|string|max:4',
            'name' => 'required|string|max:150',
            'slug' => 'required|string|max:80|alpha_dash|unique:tenants,slug',
            'primary_domain' => 'required|string|max:190|unique:tenants,primary_domain',
            'additional_domains' => 'nullable|string|max:1000',
            'status' => 'nullable|in:active,inactive,maintenance,coming_soon',
            'subscription_plan' => 'nullable|in:default,enterprise',
            'timezone' => 'nullable|string|max:60',
            'default_locale' => 'nullable|string|max:10',
            'default_currency' => 'nullable|string|max:8',
            'currency_name' => 'nullable|string|max:60',
            'currency_symbol' => 'nullable|string|max:16',
            'exchange_rate_to_usd' => 'nullable|numeric|min:0.0001',
            'clone_from_tenant_id' => 'nullable|integer|exists:tenants,id',
            'ssl_mode' => 'nullable|in:auto,manual',
            'mark_dns_verified' => 'nullable|boolean',
            'brand_name' => 'nullable|string|max:150',
            'tagline' => 'nullable|string|max:190',
            'primary_color' => 'nullable|string|max:20',
            'secondary_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'font_family' => 'nullable|string|max:80',
            'support_email' => 'nullable|email|max:160',
            'support_phone' => 'nullable|string|max:40',
            'whatsapp_number' => 'nullable|string|max:40',
            'sms_sender_id' => 'nullable|string|max:24',
            'gateways' => 'nullable|array',
            'languages' => 'nullable|array',
            'kyc_docs' => 'nullable|string|max:2000',
            'legal_terms' => 'nullable|string|max:20000',
            'legal_privacy' => 'nullable|string|max:20000',
            'legal_cookies' => 'nullable|string|max:10000',
            'seed_sample_data' => 'nullable|boolean',
            'admin_name' => 'nullable|string|max:120',
            'admin_email' => 'nullable|email|max:160',
        ]);

        $data['seed_sample_data'] = $request->boolean('seed_sample_data');
        $data['mark_dns_verified'] = $request->boolean('mark_dns_verified');

        $result = $this->provisioning->createFromWizard($data, $request->user());
        $tenant = $result['tenant'];

        $msg = "Tenant \"{$tenant->name}\" ({$tenant->primary_domain}) provisioned successfully!";
        if ($result['admin_user'] && $result['admin_temp_password']) {
            session()->flash('tenant_admin_creds', [
                'email' => $result['admin_user']->email,
                'password' => $result['admin_temp_password'],
                'domain' => $tenant->primary_domain,
            ]);
        }

        return redirect()->route('admin.tenants.show', $tenant)->with('success', $msg);
    }

    /**
     * Full Per-Tenant Management Hub (10 Tabs).
     */
    public function show(Request $request, Tenant $tenant): View
    {
        $this->authorizeSuperAdmin($request);

        $tenant->load([
            'branding', 'country', 'domains', 'currencies',
            'paymentGateways', 'languages', 'featureFlags', 'legalPages', 'settings',
        ]);

        if (! $tenant->branding) {
            app(CountryContentSeederService::class)->seedTenantCoreRecords($tenant);
            $tenant->refresh()->load(['branding', 'domains', 'currencies', 'paymentGateways', 'languages', 'featureFlags', 'legalPages', 'settings']);
        }

        $aiRows = $tenant->aiBrandSuggestions()->get();
        $aiLogos = $aiRows->where('suggestion_type', 'logo_svg')->values();
        $aiNames = (array) ($aiRows->firstWhere('suggestion_type', 'brand_name')?->payload_json['names'] ?? []);
        $aiTaglines = (array) ($aiRows->firstWhere('suggestion_type', 'tagline')?->payload_json['taglines'] ?? []);
        $aiPalettes = (array) ($aiRows->firstWhere('suggestion_type', 'palette')?->payload_json['palettes'] ?? []);
        $aiKit = (array) ($aiRows->firstWhere('suggestion_type', 'launch_kit')?->payload_json ?? []);

        $colorWarnings = $tenant->branding
            ? $this->aiBranding->checkColorSimilarity($tenant, (string) $tenant->branding->primary_color, (string) $tenant->branding->accent_color)
            : [];

        $counts = [
            'users' => DB::table('users')->where('tenant_id', $tenant->id)->count(),
            'organizations' => DB::table('users')->where('tenant_id', $tenant->id)->whereIn('role', User::ORGANIZATION_ROLE_ALIASES)->count(),
            'orders' => Schema::hasTable('remitova_orders') ? DB::table('remitova_orders')->where('tenant_id', $tenant->id)->count() : 0,
            'active_orders' => Schema::hasTable('remitova_orders') ? DB::table('remitova_orders')->where('tenant_id', $tenant->id)->whereIn('status', ['pending', 'processing', 'active'])->count() : 0,
            'regions' => $tenant->regions()->count(),
            'towns' => $tenant->towns()->count(),
            'blogs' => DB::table('blog_posts')->where('tenant_id', $tenant->id)->count(),
            'jobs' => DB::table('job_postings')->where('tenant_id', $tenant->id)->count(),
            'agents' => DB::table('sales_agent_profiles')->where('tenant_id', $tenant->id)->count(),
            'professionals' => DB::table('professional_profiles')->where('tenant_id', $tenant->id)->count(),
            'tickets' => Schema::hasTable('remitova_tickets') ? DB::table('remitova_tickets')->where('tenant_id', $tenant->id)->count() : 0,
            'revenue' => (float) DB::table('transactions')->where('tenant_id', $tenant->id)->where('status', 'success')->sum('amount'),
        ];

        $auditLogs = $tenant->auditLogs()->with('user:id,name')->limit(40)->get();
        $tab = (string) $request->query('tab', 'overview');
        $settingsByGroup = $tenant->settings->groupBy('group');
        $fonts = $this->aiBranding->suggestTypography();
        $countries = Country::query()->orderBy('sort_order')->get(['code', 'name', 'flag_emoji']);

        return view('admin.tenants.show', compact(
            'tenant', 'tab', 'counts', 'auditLogs', 'settingsByGroup', 'fonts', 'countries',
            'aiLogos', 'aiNames', 'aiTaglines', 'aiPalettes', 'aiKit', 'colorWarnings'
        ));
    }

    public function updateStatus(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'status' => 'required|in:active,inactive,suspended,maintenance,coming_soon',
            'subscription_plan' => 'nullable|in:default,enterprise',
        ]);

        if ($tenant->is_primary && in_array($data['status'], ['inactive', 'suspended'], true)) {
            return back()->with('error', 'The primary tenant (Kenya) cannot be suspended or deactivated.');
        }

        $old = $tenant->status;
        $tenant->update([
            'status' => $data['status'],
            'subscription_plan' => $data['subscription_plan'] ?? $tenant->subscription_plan,
        ]);
        if ($data['status'] === 'active') {
            $tenant->domains()->where('is_primary', true)->update(['status' => 'active']);
        }
        $this->tenants->audit($tenant->id, 'tenant.status_changed', 'tenant', 'Tenant', (string) $tenant->id, ['status' => $old], ['status' => $data['status']]);

        return back()->with('success', "Tenant status updated to \"{$data['status']}\".");
    }

    public function togglePin(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $tenant->update(['is_pinned' => ! $tenant->is_pinned]);

        return back()->with('success', $tenant->is_pinned ? "Pinned {$tenant->name} to favorites." : "Unpinned {$tenant->name}.");
    }

    public function clone(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'slug' => 'required|string|max:80|alpha_dash|unique:tenants,slug',
            'primary_domain' => 'required|string|max:190|unique:tenants,primary_domain',
            'country_code' => 'nullable|string|max:4',
        ]);

        $cloned = $this->provisioning->cloneTenant(
            $tenant,
            $data['name'],
            $data['slug'],
            $data['primary_domain'],
            $data['country_code'] ?? null,
            $request->user()
        );

        return redirect()->route('admin.tenants.show', $cloned)->with('success', "Cloned \"{$tenant->name}\" → \"{$cloned->name}\"!");
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        if ($tenant->is_primary) {
            return back()->with('error', 'The primary Kenya tenant cannot be deleted.');
        }
        $name = $tenant->name;
        $tenant->update(['status' => 'inactive']);
        $tenant->delete(); // Soft delete with 30-day recovery window
        $this->tenants->clearDomainCache();
        $this->tenants->audit($tenant->id, 'tenant.soft_deleted', 'tenant', 'Tenant', (string) $tenant->id);

        return redirect()->route('admin.tenants.index')->with('success', "Tenant \"{$name}\" moved to Trash (30-day recovery enabled).");
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $tenant = Tenant::onlyTrashed()->findOrFail($id);
        $tenant->restore();
        $this->tenants->clearDomainCache();
        $this->tenants->audit($tenant->id, 'tenant.restored', 'tenant', 'Tenant', (string) $tenant->id);

        return redirect()->route('admin.tenants.show', $tenant)->with('success', "Tenant \"{$tenant->name}\" restored successfully!");
    }

    public function exportJson(Request $request, Tenant $tenant): Response
    {
        $this->authorizeSuperAdmin($request);
        $snapshot = $this->provisioning->exportTenantSnapshot($tenant);
        $this->tenants->audit($tenant->id, 'tenant.exported_json', 'compliance', 'Tenant', (string) $tenant->id);

        return response(json_encode($snapshot, JSON_PRETTY_PRINT), 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="tenant-'.$tenant->slug.'-'.date('Ymd').'.json"',
        ]);
    }

    // --- Domains & SSL ---

    public function addDomain(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate(['domain' => 'required|string|max:190']);
        $norm = $this->tenants->normalizeDomain($data['domain']);
        if ($norm === '' || TenantDomain::query()->where('domain', $norm)->exists()) {
            return back()->with('error', "Domain \"{$norm}\" is empty or already assigned to a tenant.");
        }
        TenantDomain::query()->create([
            'tenant_id' => $tenant->id,
            'domain' => $norm,
            'is_primary' => false,
            'dns_target' => \App\Support\RemitovaBrandCatalog::PRIMARY_DOMAIN,
            'status' => 'pending',
        ]);
        $extra = array_values(array_unique(array_merge((array) ($tenant->additional_domains_json ?? []), [$norm])));
        $tenant->update(['additional_domains_json' => $extra]);
        $this->tenants->audit($tenant->id, 'domain.added', 'domains', 'TenantDomain', $norm);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'domains'])->with('success', "Added domain {$norm}. Point DNS TXT record to verify.");
    }

    public function verifyDomain(Request $request, Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($domain->tenant_id !== $tenant->id, 404);
        $res = $this->provisioning->verifyDomainDns($domain, $request->boolean('force'));

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'domains'])
            ->with($res['verified'] ? 'success' : 'error', $res['message']);
    }

    public function updateDomainSsl(Request $request, Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($domain->tenant_id !== $tenant->id, 404);
        $ssl = $request->validate(['ssl_status' => 'required|in:pending,issued,failed'])['ssl_status'];
        $domain->update([
            'ssl_status' => $ssl,
            'ssl_expires_at' => $ssl === 'issued' ? now()->addDays(90) : null,
        ]);
        $this->tenants->audit($tenant->id, 'domain.ssl_updated', 'domains', 'TenantDomain', $domain->domain, null, ['ssl_status' => $ssl]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'domains'])->with('success', "SSL status for {$domain->domain} set to {$ssl}.");
    }

    public function deleteDomain(Request $request, Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        abort_if($domain->tenant_id !== $tenant->id, 404);
        if ($domain->is_primary) {
            return back()->with('error', 'Cannot delete the primary domain of a tenant.');
        }
        $dName = $domain->domain;
        $domain->delete();
        $extra = array_values(array_filter((array) ($tenant->additional_domains_json ?? []), fn ($x) => $x !== $dName));
        $tenant->update(['additional_domains_json' => $extra]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'domains'])->with('success', "Removed domain {$dName}.");
    }

    // --- Branding & AI Branding Studio ---

    public function saveBranding(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'brand_name' => 'required|string|max:150',
            'tagline' => 'nullable|string|max:190',
            'primary_color' => 'nullable|string|max:20',
            'secondary_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'flag_gradient_css' => 'nullable|string|max:350',
            'font_family' => 'nullable|string|max:80',
            'theme_key' => 'nullable|string|max:40',
            'header_style' => 'nullable|string|max:30',
            'footer_style' => 'nullable|string|max:30',
            'hero_style' => 'nullable|string|max:30',
            'hero_headline' => 'nullable|string|max:220',
            'hero_subtitle' => 'nullable|string|max:1000',
            'brand_voice' => 'nullable|string|max:190',
            'email_sender_name' => 'nullable|string|max:120',
            'email_sender_address' => 'nullable|email|max:160',
            'email_header_html' => 'nullable|string|max:10000',
            'email_footer_html' => 'nullable|string|max:10000',
            'email_signature_html' => 'nullable|string|max:5000',
            'sms_sender_id' => 'nullable|string|max:24',
            'whatsapp_number' => 'nullable|string|max:40',
            'support_phone' => 'nullable|string|max:40',
            'support_email' => 'nullable|email|max:160',
            'physical_address' => 'nullable|string|max:255',
            'postal_address' => 'nullable|string|max:190',
            'legal_entity_name' => 'nullable|string|max:180',
            'registration_number' => 'nullable|string|max:80',
            'tax_pin' => 'nullable|string|max:80',
            'social_links' => 'nullable|array',
            'logo_file' => 'nullable|image|max:3072',
            'logo_dark_file' => 'nullable|image|max:3072',
            'favicon_file' => 'nullable|file|mimes:png,ico,svg,webp|max:1024',
            'og_image_file' => 'nullable|image|max:4096',
            'clear_custom_svg' => 'nullable|boolean',
        ]);

        $branding = $tenant->branding()->firstOrCreate(['tenant_id' => $tenant->id], ['brand_name' => $tenant->name]);
        $branding->pushVersionSnapshot($request->user()?->id);

        $uploadDir = public_path('uploads/tenants/'.$tenant->slug);
        foreach ([
            'logo_file' => 'logo_path',
            'logo_dark_file' => 'logo_dark_path',
            'favicon_file' => 'favicon_path',
            'og_image_file' => 'og_image_path',
        ] as $input => $col) {
            if ($request->hasFile($input)) {
                if (! is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }
                $file = $request->file($input);
                $fname = $col.'-'.time().'.'.$file->getClientOriginalExtension();
                $file->move($uploadDir, $fname);
                $branding->{$col} = '/uploads/tenants/'.$tenant->slug.'/'.$fname;
            }
        }

        if ($request->boolean('clear_custom_svg')) {
            $branding->logo_svg_custom = null;
        }

        $branding->fill(collect($data)->except(['logo_file', 'logo_dark_file', 'favicon_file', 'og_image_file', 'social_links', 'clear_custom_svg'])->toArray());
        if (isset($data['social_links']) && is_array($data['social_links'])) {
            $branding->social_links_json = array_filter(array_map('trim', $data['social_links']));
        }
        $branding->save();

        // Keep global Settings synchronized when editing the primary tenant's legal identity/registration
        if ($tenant->is_primary) {
            if (! empty($branding->brand_name)) {
                \App\Models\Setting::setValue('brand.trade_name', (string) $branding->brand_name, 'brand', 'string');
                \App\Models\Setting::setValue('general.site_name', (string) $branding->brand_name, 'general', 'string');
            }
            if (! empty($branding->legal_entity_name)) {
                \App\Models\Setting::setValue('brand.company_legal_name', (string) $branding->legal_entity_name, 'brand', 'string');
            }
            if (array_key_exists('registration_number', $data)) {
                $regVal = trim((string) ($data['registration_number'] ?? ''));
                \App\Models\Setting::setValue('brand.registration_number', $regVal, 'brand', 'string');
                \App\Models\Setting::setValue('pdf_branding.reg_no', $regVal, 'pdf_branding', 'string');
            }
            if (array_key_exists('tax_pin', $data)) {
                $pinVal = trim((string) ($data['tax_pin'] ?? ''));
                \App\Models\Setting::setValue('brand.kra_pin', $pinVal, 'brand', 'string');
                \App\Models\Setting::setValue('pdf_branding.kra_pin', $pinVal, 'pdf_branding', 'string');
            }
        }

        if ($request->has('offices_lines')) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $request->input('offices_lines', '')) ?: [];
            $parsed = [];
            foreach ($lines as $idx => $ln) {
                $ln = trim($ln);
                if ($ln === '') {
                    continue;
                }
                $parts = array_map('trim', explode('|', $ln));
                $parsed[] = [
                    'city' => $parts[0] ?? '',
                    'label' => $idx === 0 ? 'Head Office' : 'Regional Office',
                    'address' => $parts[1] ?? '',
                    'phone' => $parts[2] ?? '',
                    'email' => $parts[3] ?? '',
                    'hours' => $parts[4] ?? '',
                    'maps_url' => $parts[5] ?? '',
                    'is_hq' => $idx === 0,
                ];
            }
            $cleanTenantOffices = \App\Support\BrandingConfig::sanitizeOffices($parsed);
            \App\Models\TenantSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'group' => 'contact', 'key' => 'offices_json'],
                [
                    'value' => $cleanTenantOffices !== []
                        ? json_encode($cleanTenantOffices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : '',
                    'type' => 'json',
                    'inherit_from_primary' => $cleanTenantOffices === [],
                    'updated_by' => $request->user()?->id,
                ]
            );
        }

        $this->tenants->audit($tenant->id, 'branding.updated', 'branding', 'TenantBranding', (string) $branding->id, null, [
            'brand_name' => $branding->brand_name,
            'primary_color' => $branding->primary_color,
            'accent_color' => $branding->accent_color,
        ]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'branding'])->with('success', "Saved branding for {$tenant->name} (version snapshot recorded).");
    }

    public function revertBranding(Request $request, Tenant $tenant, int $index): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $branding = $tenant->branding;
        $history = (array) ($branding?->version_history_json ?? []);
        if (! $branding || ! isset($history[$index])) {
            return back()->with('error', 'Branding snapshot not found.');
        }
        $snap = $history[$index];
        $branding->update(collect($snap)->only([
            'brand_name', 'tagline', 'primary_color', 'secondary_color', 'accent_color',
            'font_family', 'theme_key', 'header_style', 'footer_style', 'hero_style', 'logo_path', 'logo_dark_path',
        ])->toArray());
        $this->tenants->audit($tenant->id, 'branding.reverted', 'branding', 'TenantBranding', (string) $branding->id);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'branding'])->with('success', 'Branding reverted to selected snapshot.');
    }

    public function generateAiBrand(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $style = (string) $request->input('style', 'modern');
        $this->aiBranding->generateAndStoreForTenant($tenant, $request->user()?->id, $style);
        $this->tenants->audit($tenant->id, 'branding.ai_generated', 'ai', 'Tenant', (string) $tenant->id, null, ['style' => $style]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'ai-branding'])
            ->with('success', 'Generated 20 brand names, 10 taglines, 5 color palettes, 10 SVG logo concepts & full launch kit!');
    }

    public function applyAiBrand(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $branding = $tenant->branding()->firstOrCreate(['tenant_id' => $tenant->id], ['brand_name' => $tenant->name]);
        $branding->pushVersionSnapshot($request->user()?->id);

        if ($request->filled('brand_name')) {
            $branding->brand_name = trim((string) $request->input('brand_name'));
        }
        if ($request->filled('tagline')) {
            $branding->tagline = trim((string) $request->input('tagline'));
        }
        if ($request->filled('primary_color')) {
            $branding->primary_color = trim((string) $request->input('primary_color'));
        }
        if ($request->filled('secondary_color')) {
            $branding->secondary_color = trim((string) $request->input('secondary_color'));
        }
        if ($request->filled('accent_color')) {
            $branding->accent_color = trim((string) $request->input('accent_color'));
        }
        if ($request->filled('hero_headline')) {
            $branding->hero_headline = trim((string) $request->input('hero_headline'));
        }
        if ($request->filled('hero_subtitle')) {
            $branding->hero_subtitle = trim((string) $request->input('hero_subtitle'));
        }
        if ($request->filled('logo_suggestion_id')) {
            $sug = TenantAiBrandSuggestion::query()
                ->where('tenant_id', $tenant->id)
                ->where('suggestion_type', 'logo_svg')
                ->find((int) $request->input('logo_suggestion_id'));
            if ($sug && ! empty($sug->svg_preview)) {
                TenantAiBrandSuggestion::query()->where('tenant_id', $tenant->id)->where('suggestion_type', 'logo_svg')->update(['is_selected' => false]);
                $sug->update(['is_selected' => true]);
                $branding->logo_svg_custom = $sug->svg_preview;
            }
        }
        $branding->save();
        $this->tenants->audit($tenant->id, 'branding.ai_applied', 'ai', 'TenantBranding', (string) $branding->id);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'ai-branding'])->with('success', 'Applied AI brand selection to live tenant branding!');
    }

    public function brandGuidelines(Request $request, Tenant $tenant): Response
    {
        $this->authorizeSuperAdmin($request);

        return response($this->aiBranding->renderGuidelinesHtml($tenant), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function downloadBrandZip(Request $request, Tenant $tenant): BinaryFileResponse
    {
        $this->authorizeSuperAdmin($request);
        $path = $this->aiBranding->buildBrandAssetsZip($tenant);

        return response()->download($path, $tenant->slug.'-brand-assets.zip');
    }

    // --- Currencies ---

    public function saveCurrency(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'currency_code' => 'required|string|max:8',
            'currency_name' => 'required|string|max:60',
            'symbol' => 'required|string|max:16',
            'exchange_rate_to_usd' => 'required|numeric|min:0.0001',
            'exchange_rate_source' => 'nullable|in:manual,openexchangerates,exchangerate-api,currencylayer',
            'decimal_places' => 'nullable|integer|min:0|max:2',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'is_rate_overridden' => 'nullable|boolean',
        ]);

        $code = strtoupper(trim($data['currency_code']));
        if ($request->boolean('is_default')) {
            TenantCurrency::query()->where('tenant_id', $tenant->id)->update(['is_default' => false]);
            $tenant->update(['default_currency' => $code]);
        }

        TenantCurrency::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'currency_code' => $code],
            [
                'currency_name' => $data['currency_name'],
                'symbol' => $data['symbol'],
                'exchange_rate_to_usd' => $data['exchange_rate_to_usd'],
                'exchange_rate_source' => $data['exchange_rate_source'] ?? 'manual',
                'decimal_places' => (int) ($data['decimal_places'] ?? 0),
                'is_default' => $request->boolean('is_default'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'is_rate_overridden' => $request->boolean('is_rate_overridden'),
                'last_synced_at' => now(),
                'updated_by' => $request->user()?->id,
            ]
        );
        $this->tenants->audit($tenant->id, 'currency.saved', 'currency', 'TenantCurrency', $code, null, ['rate' => $data['exchange_rate_to_usd']]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'currencies'])->with('success', "Saved currency {$code} (1 USD = {$data['exchange_rate_to_usd']} {$code}).");
    }

    // --- Payment Gateways (Encrypted Credentials per Tenant) ---

    public function saveGateway(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'gateway_slug' => 'required|string|max:60',
            'display_name' => 'nullable|string|max:100',
            'provider' => 'nullable|string|max:80',
            'priority' => 'nullable|integer|min:1|max:999',
            'fee_percent' => 'nullable|numeric|min:0|max:25',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:1',
            'public_key' => 'nullable|string|max:500',
            'secret_key' => 'nullable|string|max:500',
            'merchant_id' => 'nullable|string|max:200',
            'is_active' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
            'is_test_mode' => 'nullable|boolean',
        ]);

        $slug = Str::slug($data['gateway_slug'], '_');
        $meta = CountryContentSeederService::gatewayMeta($slug, $tenant->default_currency);

        if ($request->boolean('is_default')) {
            TenantPaymentGateway::query()->where('tenant_id', $tenant->id)->update(['is_default' => false]);
        }

        $gw = TenantPaymentGateway::query()->firstOrNew(['tenant_id' => $tenant->id, 'gateway_slug' => $slug]);
        $gw->display_name = ($data['display_name'] ?? '') ?: ($gw->display_name ?: $meta['name']);
        $gw->provider = ($data['provider'] ?? '') ?: ($gw->provider ?: $meta['provider']);
        $gw->priority = (int) ($data['priority'] ?? ($gw->priority ?: 10));
        $gw->fee_percent = (float) ($data['fee_percent'] ?? ($gw->fee_percent ?: 1.5));
        $gw->min_amount = (float) ($data['min_amount'] ?? ($gw->min_amount ?: 10));
        $gw->max_amount = (float) ($data['max_amount'] ?? ($gw->max_amount ?: 50000000));
        $gw->is_active = $request->boolean('is_active');
        $gw->is_default = $request->boolean('is_default');
        $gw->is_test_mode = $request->boolean('is_test_mode');
        $gw->supported_currencies_json = $gw->supported_currencies_json ?: $meta['currencies'];
        if (empty($gw->webhook_secret)) {
            $gw->webhook_secret = 'whsec_'.Str::lower(Str::random(24));
        }

        // Merge & encrypt any newly provided credentials without logging plaintext
        $newCreds = array_filter([
            'public_key' => trim((string) ($data['public_key'] ?? '')),
            'secret_key' => trim((string) ($data['secret_key'] ?? '')),
            'merchant_id' => trim((string) ($data['merchant_id'] ?? '')),
        ], fn ($v) => $v !== '');
        if ($newCreds !== []) {
            $existing = $gw->getDecryptedCredentials();
            $gw->setEncryptedCredentials(array_merge($existing, $newCreds));
        }
        $gw->last_checked_at = now();
        $gw->updated_by = $request->user()?->id;
        $gw->save();

        $this->tenants->audit($tenant->id, 'gateway.saved', 'payments', 'TenantPaymentGateway', $slug, null, [
            'is_active' => $gw->is_active,
            'is_default' => $gw->is_default,
            'is_test_mode' => $gw->is_test_mode,
            'credentials_updated' => $newCreds !== [],
        ]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'payments'])->with('success', "Saved payment gateway {$gw->display_name} (credentials encrypted at rest).");
    }

    // --- Languages & Translations ---

    public function saveLanguage(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'language_code' => 'required|string|max:12',
            'language_name' => 'required|string|max:60',
            'native_name' => 'nullable|string|max:60',
            'is_rtl' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'translations_json' => 'nullable|string|max:60000',
        ]);

        $code = strtolower(trim($data['language_code']));
        $translations = [];
        if (! empty($data['translations_json'])) {
            $parsed = json_decode($data['translations_json'], true);
            if (is_array($parsed)) {
                $translations = $parsed;
            }
        } else {
            $translations = CountryContentSeederService::starterTranslations($code, $tenant->country_name, $tenant->branding?->brand_name ?: $tenant->name);
        }

        $totalKeys = max(1, count(CountryContentSeederService::starterTranslations('en', $tenant->country_name, $tenant->name)));
        $filled = count(array_filter($translations, fn ($v) => is_string($v) && trim($v) !== ''));
        $pct = min(100, (int) round(($filled / $totalKeys) * 100));

        if ($request->boolean('is_default')) {
            TenantLanguage::query()->where('tenant_id', $tenant->id)->update(['is_default' => false]);
            $tenant->update(['default_locale' => $code]);
        }

        TenantLanguage::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'language_code' => $code],
            [
                'language_name' => $data['language_name'],
                'native_name' => ($data['native_name'] ?? '') ?: $data['language_name'],
                'is_rtl' => $request->boolean('is_rtl'),
                'is_default' => $request->boolean('is_default'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'translation_completion_percent' => $pct,
                'translations_json' => json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            ]
        );
        $this->tenants->audit($tenant->id, 'language.saved', 'languages', 'TenantLanguage', $code, null, ['completion_percent' => $pct]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'languages'])->with('success', "Saved language {$data['language_name']} ({$pct}% translated).");
    }

    public function exportXliff(Request $request, Tenant $tenant, TenantLanguage $language): Response
    {
        $this->authorizeSuperAdmin($request);
        abort_if($language->tenant_id !== $tenant->id, 404);
        $en = CountryContentSeederService::starterTranslations('en', $tenant->country_name, $tenant->name);
        $target = $language->translationsArray();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">'
            .'<file source-language="en" target-language="'.e($language->language_code).'" datatype="plaintext" original="'.e($tenant->slug).'"><body>';
        foreach (array_unique(array_merge(array_keys($en), array_keys($target))) as $k) {
            $xml .= '<trans-unit id="'.e($k).'"><source>'.e((string) ($en[$k] ?? $k)).'</source><target>'.e((string) ($target[$k] ?? '')).'</target></trans-unit>';
        }
        $xml .= '</body></file></xliff>';

        return response($xml, 200, [
            'Content-Type' => 'application/xliff+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$tenant->slug.'-'.$language->language_code.'.xliff"',
        ]);
    }

    // --- Grouped Settings, SEO & Feature Flags ---

    public function saveSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $group = Str::slug((string) $request->input('group', 'general'), '_');
        $items = (array) $request->input('settings', []);
        $lockedKeys = (array) $request->input('locked', []);
        $inheritKeys = (array) $request->input('inherit', []);

        $prevTenantMetaTitle = $group === 'seo'
            ? trim((string) (\App\Models\TenantSetting::query()->where('tenant_id', $tenant->id)->where('group', 'seo')->where('key', 'meta_title')->value('value') ?? ''))
            : '';
        $prevTenantMetaDesc = $group === 'seo'
            ? trim((string) (\App\Models\TenantSetting::query()->where('tenant_id', $tenant->id)->where('group', 'seo')->where('key', 'meta_description')->value('value') ?? ''))
            : '';

        foreach ($items as $key => $val) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $key) ?? '';
            if ($cleanKey === '') {
                continue;
            }
            $this->tenants->setSetting(
                $tenant->id,
                $group,
                $cleanKey,
                is_array($val) ? json_encode($val) : (string) ($val ?? ''),
                is_array($val) ? 'json' : 'string',
                $request->user()?->id,
                in_array($cleanKey, $lockedKeys, true),
                in_array($cleanKey, $inheritKeys, true),
            );
        }

        if ($group === 'seo') {
            $newT = array_key_exists('meta_title', $items) ? trim((string) ($items['meta_title'] ?? '')) : '';
            $newD = array_key_exists('meta_description', $items) ? trim((string) ($items['meta_description'] ?? '')) : '';
            \App\Support\SeoMetaResolver::syncSavedMeta(
                ($newT !== '' && ($newT !== $prevTenantMetaTitle || ! \App\Support\SeoMetaResolver::isFactoryDefaultTitle($newT))) ? $newT : null,
                ($newD !== '' && ($newD !== $prevTenantMetaDesc || ! \App\Support\SeoMetaResolver::isFactoryDefaultDescription($newD))) ? $newD : null,
                (int) $tenant->id,
                true,
                $request->user()?->id
            );
        }

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'seo'])->with('success', "Saved \"{$group}\" settings for {$tenant->name}.");
    }

    public function saveFeatureFlags(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $enabled = array_map('strval', (array) $request->input('enabled', []));
        $locked = array_map('strval', (array) $request->input('locked', []));

        foreach ($tenant->featureFlags()->get() as $flag) {
            $flag->update([
                'is_enabled' => in_array($flag->flag_key, $enabled, true),
                'is_locked' => in_array($flag->flag_key, $locked, true),
                'updated_by' => $request->user()?->id,
            ]);
        }
        $this->tenants->audit($tenant->id, 'flags.updated', 'flags', 'Tenant', (string) $tenant->id, null, ['enabled_count' => count($enabled)]);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'seo'])->with('success', "Updated feature flags for {$tenant->name}.");
    }

    // --- Legal Pages ---

    public function saveLegalPage(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $data = $request->validate([
            'slug' => 'required|in:terms,privacy,cookies,disclaimer,refund,aml',
            'title' => 'required|string|max:160',
            'law_reference' => 'nullable|string|max:160',
            'version' => 'nullable|string|max:20',
            'content_html' => 'required|string|max:60000',
            'is_published' => 'nullable|boolean',
        ]);

        TenantLegalPage::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => $data['slug']],
            [
                'title' => $data['title'],
                'law_reference' => $data['law_reference'] ?? null,
                'version' => ($data['version'] ?? '') ?: '1.0',
                'content_html' => $data['content_html'],
                'is_published' => $request->has('is_published') ? $request->boolean('is_published') : true,
                'published_at' => now(),
                'updated_by' => $request->user()?->id,
            ]
        );
        $this->tenants->audit($tenant->id, 'legal.saved', 'legal', 'TenantLegalPage', $data['slug']);

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'legal'])->with('success', "Saved legal page \"{$data['title']}\".");
    }

    // --- Per-Country Content Seeding Trigger ---

    public function seedContent(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $full = $request->boolean('full_volume');
        $counts = $this->provisioning->seedSampleContentForTenant($tenant, $full);

        $summary = collect($counts)->map(fn ($v, $k) => "{$k}: +{$v}")->implode(', ');

        return redirect()->route('admin.tenants.show', [$tenant, 'tab' => 'seeding'])
            ->with('success', "Seeded {$tenant->country_name} data ({$summary}).");
    }
}
