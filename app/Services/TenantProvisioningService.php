<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Country;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantCurrency;
use App\Models\TenantDomain;
use App\Models\TenantFeatureFlag;
use App\Models\TenantLanguage;
use App\Models\TenantLegalPage;
use App\Models\TenantPaymentGateway;
use App\Models\TenantSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Part 53: Tenant Creation Wizard, Cloning, DNS Verification, Data Export, Soft-Delete & Recovery.
 */
class TenantProvisioningService
{
    public function __construct(
        protected TenantManager $tenants,
        protected CountryContentSeederService $seeder,
        protected TenantAiBrandingService $aiBranding,
    ) {}

    /**
     * Create and fully provision a new tenant from the 13-step Super-Admin wizard.
     *
     * @param  array<string, mixed>  $data
     * @return array{tenant:Tenant,admin_user:?User,admin_temp_password:?string,seeded:array<string,int>}
     */
    public function createFromWizard(array $data, ?User $creator = null): array
    {
        $countryCode = strtoupper(trim((string) ($data['country_code'] ?? 'UG')));
        $country = Country::query()->where('code', $countryCode)->first();
        $countryName = $country?->name ?: trim((string) ($data['country_name'] ?? $countryCode));

        $primaryDomain = $this->tenants->normalizeDomain((string) ($data['primary_domain'] ?? ''));
        $slug = Str::slug((string) ($data['slug'] ?? $data['name'] ?? $countryName));
        $name = trim((string) ($data['name'] ?? "{$countryName} Digital Services"));

        $extraDomains = array_values(array_unique(array_filter(array_map(
            fn ($d) => $this->tenants->normalizeDomain((string) $d),
            preg_split('/[\s,;]+/', (string) ($data['additional_domains'] ?? '')) ?: []
        ), fn ($d) => $d !== '' && $d !== $primaryDomain)));

        $adminUser = null;
        $tempPassword = null;

        /** @var Tenant $tenant */
        $tenant = DB::transaction(function () use ($data, $country, $countryCode, $countryName, $primaryDomain, $extraDomains, $slug, $name, $creator, &$adminUser, &$tempPassword) {
            $rawStatus = (string) ($data['status'] ?? 'active');
            $rawPlan = (string) ($data['subscription_plan'] ?? 'default');

            $tenant = Tenant::query()->create([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'slug' => $slug,
                'country_code' => $countryCode,
                'country_name' => $countryName,
                'primary_domain' => $primaryDomain,
                'additional_domains_json' => $extraDomains,
                'is_primary' => false,
                'status' => in_array($rawStatus, ['active', 'inactive', 'maintenance', 'coming_soon'], true)
                    ? $rawStatus : 'active',
                'subscription_plan' => in_array($rawPlan, ['default', 'enterprise'], true)
                    ? $rawPlan : 'default',
                'timezone' => trim((string) ($data['timezone'] ?? $country?->timezone ?? 'Africa/Nairobi')),
                'default_locale' => trim((string) ($data['default_locale'] ?? $country?->default_language ?? 'en')),
                'default_currency' => strtoupper(trim((string) ($data['default_currency'] ?? $country?->currency_code ?? 'USD'))),
                'cloned_from_tenant_id' => ! empty($data['clone_from_tenant_id']) ? (int) $data['clone_from_tenant_id'] : null,
                'created_by' => $creator?->id,
            ]);

            // 1. Seed defaults from country catalog
            $this->seeder->seedTenantCoreRecords($tenant, $country);

            // 2. Clone settings/flags from source tenant if selected
            if (! empty($data['clone_from_tenant_id'])) {
                $source = Tenant::query()->find((int) $data['clone_from_tenant_id']);
                if ($source) {
                    $this->copySettingsFrom($source, $tenant, $creator?->id);
                }
            }

            // 3. Apply Step 3–4 domains & SSL
            TenantDomain::query()->updateOrCreate(
                ['domain' => $primaryDomain],
                [
                    'tenant_id' => $tenant->id,
                    'is_primary' => true,
                    'ssl_status' => in_array($data['ssl_mode'] ?? 'auto', ['issued', 'auto'], true) ? 'pending' : 'pending',
                    'dns_verified' => ! empty($data['mark_dns_verified']),
                    'dns_verified_at' => ! empty($data['mark_dns_verified']) ? now() : null,
                    'status' => $tenant->status === 'active' ? 'active' : 'pending',
                ]
            );
            foreach ($extraDomains as $ed) {
                TenantDomain::query()->firstOrCreate(
                    ['domain' => $ed],
                    ['tenant_id' => $tenant->id, 'is_primary' => false, 'status' => 'pending']
                );
            }
            // Persist canonical DB-driven app_url matching Tenant::baseUrl()
            $scheme = str_starts_with($primaryDomain, 'localhost') || str_starts_with($primaryDomain, '127.0.0.1') ? 'http' : 'https';
            TenantSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'group' => 'general', 'key' => 'app_url'],
                ['value' => "{$scheme}://{$primaryDomain}", 'type' => 'string', 'updated_by' => $creator?->id]
            );

            // 4. Apply Step 5 branding overrides
            $branding = $tenant->branding()->first();
            if ($branding) {
                $branding->update([
                    'brand_name' => trim((string) ($data['brand_name'] ?? $name)) ?: $name,
                    'tagline' => trim((string) ($data['tagline'] ?? 'Innovate. Develop. Dominate.')) ?: 'Innovate. Develop. Dominate.',
                    'primary_color' => trim((string) ($data['primary_color'] ?? $branding->primary_color)),
                    'secondary_color' => trim((string) ($data['secondary_color'] ?? $branding->secondary_color)),
                    'accent_color' => trim((string) ($data['accent_color'] ?? $branding->accent_color)),
                    'font_family' => trim((string) ($data['font_family'] ?? $branding->font_family)),
                    'theme_key' => trim((string) ($data['theme_key'] ?? $slug)),
                    'support_email' => trim((string) ($data['support_email'] ?? "support@{$primaryDomain}")),
                    'support_phone' => trim((string) ($data['support_phone'] ?? '')),
                    'whatsapp_number' => trim((string) ($data['whatsapp_number'] ?? '')),
                    'sms_sender_id' => strtoupper(trim((string) ($data['sms_sender_id'] ?? $branding->sms_sender_id))),
                ]);
            }

            // 5. Apply Step 6 currency override
            if (! empty($data['default_currency']) && ! empty($data['exchange_rate_to_usd'])) {
                TenantCurrency::query()->where('tenant_id', $tenant->id)->update(['is_default' => false]);
                TenantCurrency::query()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'currency_code' => strtoupper((string) $data['default_currency'])],
                    [
                        'currency_name' => (string) ($data['currency_name'] ?? $country?->currency_name ?? $data['default_currency']),
                        'symbol' => (string) ($data['currency_symbol'] ?? $country?->currency_symbol ?? $data['default_currency']),
                        'exchange_rate_to_usd' => max(0.0001, (float) $data['exchange_rate_to_usd']),
                        'is_default' => true,
                        'is_active' => true,
                        'updated_by' => $creator?->id,
                    ]
                );
            }

            // 6. Apply Step 7 selected payment gateways
            if (! empty($data['gateways']) && is_array($data['gateways'])) {
                $selected = array_map('strval', $data['gateways']);
                TenantPaymentGateway::query()->where('tenant_id', $tenant->id)->update(['is_active' => false, 'is_default' => false]);
                foreach ($selected as $idx => $gwSlug) {
                    $meta = CountryContentSeederService::gatewayMeta($gwSlug, $tenant->default_currency);
                    TenantPaymentGateway::query()->updateOrCreate(
                        ['tenant_id' => $tenant->id, 'gateway_slug' => $gwSlug],
                        [
                            'display_name' => $meta['name'],
                            'provider' => $meta['provider'],
                            'is_active' => true,
                            'is_default' => $idx === 0,
                            'priority' => ($idx + 1) * 10,
                            'supported_currencies_json' => $meta['currencies'],
                            'updated_by' => $creator?->id,
                        ]
                    );
                }
            }

            // 7. Apply Step 8 selected languages
            if (! empty($data['languages']) && is_array($data['languages'])) {
                foreach ($data['languages'] as $lCode) {
                    $lc = strtolower(trim((string) $lCode));
                    if ($lc === '') {
                        continue;
                    }
                    TenantLanguage::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'language_code' => $lc],
                        [
                            'language_name' => strtoupper($lc),
                            'is_default' => $lc === $tenant->default_locale,
                            'is_active' => true,
                            'translation_completion_percent' => $lc === 'en' ? 100 : 60,
                            'translations_json' => json_encode(CountryContentSeederService::starterTranslations($lc, $countryName, $name)),
                        ]
                    );
                }
            }

            // 8. Apply Step 9 KYC docs override
            if (! empty($data['kyc_docs'])) {
                $docs = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $data['kyc_docs']) ?: [])));
                $this->tenants->setSetting($tenant->id, 'kyc', 'required_docs', $docs, 'json', $creator?->id);
            }

            // 9. Apply Step 10 custom legal text overrides
            foreach (['terms' => 'legal_terms', 'privacy' => 'legal_privacy', 'cookies' => 'legal_cookies'] as $lSlug => $field) {
                if (! empty($data[$field])) {
                    TenantLegalPage::query()->where('tenant_id', $tenant->id)->where('slug', $lSlug)->update([
                        'content_html' => (string) $data[$field],
                        'updated_by' => $creator?->id,
                    ]);
                }
            }

            // 10. Optional Tenant Admin User auto-creation (locked to this tenant only!)
            $adminEmail = strtolower(trim((string) ($data['admin_email'] ?? '')));
            if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && ! User::query()->where('email', $adminEmail)->exists()) {
                $tempPassword = 'Kad'.Str::random(6).'!'.random_int(10, 99);
                $adminUser = User::query()->create([
                    'tenant_id' => $tenant->id,
                    'name' => trim((string) ($data['admin_name'] ?? "{$name} Admin")),
                    'email' => $adminEmail,
                    'phone' => trim((string) ($data['support_phone'] ?? '')) ?: null,
                    'county' => $country?->capital,
                    'role' => 'admin',
                    'is_global_super_admin' => false, // Tenant-scoped admin!
                    'status' => 'active',
                    'password' => Hash::make($tempPassword),
                    'email_verified_at' => now(),
                    'account_verified_at' => now(),
                    'is_verified' => true,
                    'must_change_password' => true,
                    'is_admin_created' => true,
                    'created_by_admin_id' => $creator?->id,
                ]);
            }

            return $tenant;
        });

        // 11. Generate AI branding suggestion kit + banners
        $this->aiBranding->generateAndStoreForTenant($tenant, $creator?->id);
        $this->seeder->seedBannersForTenant($tenant);

        // 12. Optional Step 11 sample data seeding
        $seeded = ['regions' => 0, 'towns' => 0, 'published_services' => 0, 'active_service_packages' => 0];
        if (! empty($data['seed_sample_data'])) {
            $seeded = $this->seedSampleContentForTenant($tenant, false);
        } else {
            $seeded['regions'] = $this->seeder->seedRegionsForCountry($tenant->country_code);
        }

        // Send branded welcome email to auto-created tenant admin
        if ($adminUser && $tempPassword) {
            try {
                $welcomeSubject = "Welcome — {$tenant->name} Admin Access Ready";
                Mail::send('emails.trigger-generic', [
                    'title' => $welcomeSubject,
                    'banner' => 'Tenant Admin Provisioned',
                    'bodyText' => "Welcome to {$tenant->name} ({$tenant->baseUrl()})!\n\nYour Tenant Admin account has been provisioned. You will be prompted to set your personal password on first sign-in.",
                    'highlights' => [
                        'Service platform' => $tenant->name,
                        'Primary URL' => $tenant->baseUrl(),
                        'Admin Email' => $adminUser->email,
                        'Temporary Password' => $tempPassword,
                    ],
                    'actionUrl' => rtrim($tenant->baseUrl(), '/').'/admin/login',
                    'actionLabel' => 'Sign In to Admin Console →',
                    'recipientEmail' => $adminUser->email,
                    'user' => $adminUser,
                ], function ($m) use ($adminUser, $welcomeSubject) {
                    $m->to($adminUser->email)->subject($welcomeSubject);
                });
            } catch (\Throwable) {
            }
        }

        $this->tenants->clearDomainCache();
        $this->tenants->audit($tenant->id, 'tenant.created', 'tenant', 'Tenant', (string) $tenant->id, null, [
            'name' => $tenant->name,
            'country_code' => $tenant->country_code,
            'primary_domain' => $tenant->primary_domain,
            'seeded' => $seeded,
        ], $creator?->id);

        return [
            'tenant' => $tenant->fresh(['branding', 'domains', 'currencies', 'paymentGateways', 'languages']),
            'admin_user' => $adminUser,
            'admin_temp_password' => $tempPassword,
            'seeded' => $seeded,
        ];
    }

    /**
     * Clone an existing tenant's settings, feature flags, branding structure & legal templates into a new tenant.
     */
    public function cloneTenant(Tenant $source, string $newName, string $newSlug, string $newDomain, ?string $countryCode = null, ?User $creator = null): Tenant
    {
        $res = $this->createFromWizard([
            'name' => $newName,
            'slug' => $newSlug,
            'primary_domain' => $newDomain,
            'country_code' => $countryCode ?: $source->country_code,
            'clone_from_tenant_id' => $source->id,
            'status' => 'inactive',
            'brand_name' => $newName,
            'tagline' => $source->branding?->tagline ?: 'Digital services built for what’s next',
            'primary_color' => $source->branding?->primary_color ?: '#0b1325',
            'secondary_color' => $source->branding?->secondary_color ?: '#15803d',
            'accent_color' => $source->branding?->accent_color ?: '#dc2626',
            'font_family' => $source->branding?->font_family ?: 'Plus Jakarta Sans',
        ], $creator);

        $this->tenants->audit($res['tenant']->id, 'tenant.cloned', 'tenant', 'Tenant', (string) $res['tenant']->id, ['source_id' => $source->id], ['new_slug' => $res['tenant']->slug], $creator?->id);

        return $res['tenant'];
    }

    protected function copySettingsFrom(Tenant $source, Tenant $target, ?int $userId): void
    {
        foreach ($source->settings()->where('group', '!=', 'seo')->where('type', '!=', 'encrypted')->get() as $s) {
            if ($s->group === 'general' && $s->key === 'app_url') {
                continue;
            }
            TenantSetting::query()->updateOrCreate(
                ['tenant_id' => $target->id, 'group' => $s->group, 'key' => $s->key],
                [
                    'value' => $s->value,
                    'type' => $s->type,
                    'inherit_from_primary' => $s->inherit_from_primary,
                    'is_locked' => $s->is_locked,
                    'updated_by' => $userId,
                ]
            );
        }

        // Ensure new tenant has explicit DB-backed app_url & dynamic {url} robots.txt (never source tenant's domain)
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $target->id, 'group' => 'general', 'key' => 'app_url'],
            [
                'value' => $target->baseUrl(),
                'type' => 'string',
                'inherit_from_primary' => false,
                'is_locked' => false,
                'updated_by' => $userId,
            ]
        );

        foreach ($source->featureFlags()->get() as $f) {
            TenantFeatureFlag::query()->updateOrCreate(
                ['tenant_id' => $target->id, 'flag_key' => $f->flag_key],
                [
                    'label' => $f->label,
                    'group' => $f->group,
                    'is_enabled' => $f->is_enabled,
                    'is_locked' => $f->is_locked,
                    'updated_by' => $userId,
                ]
            );
        }
    }

    /**
     * Seed reusable regional coverage data for service delivery; never create marketplace demo inventory.
     *
     * @return array<string, int>
     */
    public function seedSampleContentForTenant(Tenant $tenant, bool $fullVolume = false): array
    {
        $cc = $tenant->country_code;
        $counts = [
            'regions' => $this->seeder->seedRegionsForCountry($cc),
            'towns' => $this->seeder->seedTownsForCountry($cc, $fullVolume ? 500 : 20),
            'published_services' => $this->countTableRecords('services', ['is_published' => true]),
            'active_service_packages' => $this->countTableRecords('service_packages', ['is_active' => true]),
        ];

        $this->tenants->audit($tenant->id, 'tenant.seeded_content', 'seeding', 'Tenant', (string) $tenant->id, null, $counts);

        return $counts;
    }

    /**
     * Count optional table records without breaking provisioning during staged deployments.
     * Filters are applied only when their columns exist; if a requested filter is unavailable,
     * the count safely returns zero rather than reporting an unscoped total.
     *
     * @param  array<string, mixed>  $filters
     */
    private function countTableRecords(string $table, array $filters = []): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        $query = DB::table($table);
        foreach ($filters as $column => $value) {
            if (! Schema::hasColumn($table, $column)) {
                return 0;
            }
            $query->where($column, $value);
        }

        return (int) $query->count();
    }

    /**
     * Verify domain DNS via TXT record _kad-verify.{domain} or allow manual override by super-admin.
     *
     * @return array{verified:bool,message:string}
     */
    public function verifyDomainDns(TenantDomain $domain, bool $forceApprove = false): array
    {
        if ($forceApprove) {
            $domain->update([
                'dns_verified' => true,
                'dns_verified_at' => now(),
                'status' => 'active',
            ]);
            $this->tenants->audit($domain->tenant_id, 'domain.verified_manual', 'domains', 'TenantDomain', $domain->domain);

            return ['verified' => true, 'message' => "DNS manually marked verified for {$domain->domain}."];
        }

        $found = false;
        try {
            $records = @dns_get_record('_kad-verify.'.$domain->domain, DNS_TXT) ?: [];
            foreach ($records as $r) {
                if (isset($r['txt']) && str_contains((string) $r['txt'], (string) $domain->verification_token)) {
                    $found = true;
                    break;
                }
            }
        } catch (\Throwable) {
        }

        if ($found) {
            $domain->update([
                'dns_verified' => true,
                'dns_verified_at' => now(),
                'status' => 'active',
            ]);
            $this->tenants->audit($domain->tenant_id, 'domain.verified_dns', 'domains', 'TenantDomain', $domain->domain);

            return ['verified' => true, 'message' => "DNS TXT verified for {$domain->domain}!"];
        }

        return [
            'verified' => false,
            'message' => "TXT record _kad-verify.{$domain->domain} = {$domain->verification_token} not detected yet. Add it at your DNS registrar or use Manual Confirm once pointed.",
        ];
    }

    /**
     * Export complete GDPR-ready tenant configuration & record summary as JSON array.
     *
     * @return array<string, mixed>
     */
    public function exportTenantSnapshot(Tenant $tenant): array
    {
        $tenant->load(['branding', 'domains', 'currencies', 'languages', 'featureFlags', 'legalPages', 'settings']);

        return [
            'exported_at' => now()->toIso8601String(),
            'tenant' => $tenant->only(['uuid', 'name', 'slug', 'country_code', 'country_name', 'primary_domain', 'additional_domains_json', 'status', 'subscription_plan', 'timezone', 'default_locale', 'default_currency']),
            'branding' => $tenant->branding?->toArray(),
            'domains' => $tenant->domains->toArray(),
            'currencies' => $tenant->currencies->toArray(),
            'languages' => $tenant->languages->map(fn ($l) => $l->only(['language_code', 'language_name', 'is_rtl', 'is_default', 'is_active', 'translation_completion_percent']))->toArray(),
            'payment_gateways' => $tenant->paymentGateways()->get()->map(fn ($g) => [
                'gateway_slug' => $g->gateway_slug,
                'display_name' => $g->display_name,
                'is_active' => $g->is_active,
                'is_default' => $g->is_default,
                'is_test_mode' => $g->is_test_mode,
                'has_credentials' => $g->hasCredentials(),
            ])->toArray(),
            'feature_flags' => $tenant->featureFlags->toArray(),
            'legal_pages' => $tenant->legalPages->toArray(),
            'settings' => $tenant->settings->where('type', '!=', 'encrypted')->values()->toArray(),
            'record_counts' => [
                'users' => $this->countTableRecords('users', ['tenant_id' => $tenant->id]),
                'published_services' => $this->countTableRecords('services', ['is_published' => true]),
                'active_service_packages' => $this->countTableRecords('service_packages', ['is_active' => true]),
                'orders' => $this->countTableRecords('remitova_orders', ['tenant_id' => $tenant->id]),
                'project_briefs' => $this->countTableRecords('remitova_project_briefs', ['tenant_id' => $tenant->id]),
                'regions' => $this->countTableRecords('tenant_regions', ['tenant_id' => $tenant->id]),
                'towns' => $this->countTableRecords('tenant_towns', ['tenant_id' => $tenant->id]),
                'blog_posts' => $this->countTableRecords('blog_posts', ['tenant_id' => $tenant->id]),
                'job_postings' => $this->countTableRecords('job_postings', ['tenant_id' => $tenant->id]),
                'support_tickets' => $this->countTableRecords('remitova_tickets', ['tenant_id' => $tenant->id]),
            ],
        ];
    }
}
