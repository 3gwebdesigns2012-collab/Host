<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantAuditLog;
use App\Models\TenantDomain;
use App\Models\TenantSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Central Single-Database Multi-Tenancy Manager.
 * Handles domain resolution, caching, super-admin switcher, global view,
 * queue/CLI context switching, cache key prefixing, and storage partitioning.
 */
class TenantManager
{
    public const SESSION_SWITCH_KEY = 'kad_admin_active_tenant_slug';

    public const SESSION_RECENT_KEY = 'kad_admin_recent_tenants';

    public const DOMAIN_CACHE_KEY = 'kad_tenant_domain_map_v1';

    protected ?Tenant $currentTenant = null;

    protected bool $globalAdminView = false;

    protected bool $scopeSuspended = false;

    protected bool $resolvedUnknownDomain = false;

    protected ?string $requestedHost = null;

    /** @var array<string, bool> */
    protected array $columnCache = [];

    /** @var array<string, mixed> */
    protected array $settingMemoryCache = [];

    protected ?bool $hasTenantsTable = null;

    public function hasTenantsTable(): bool
    {
        if ($this->hasTenantsTable !== null) {
            return $this->hasTenantsTable;
        }

        try {
            $this->hasTenantsTable = Schema::hasTable('tenants');
        } catch (\Throwable) {
            $this->hasTenantsTable = false;
        }

        return $this->hasTenantsTable;
    }

    public function tableHasTenantColumn(string $table): bool
    {
        if (isset($this->columnCache[$table])) {
            return $this->columnCache[$table];
        }

        try {
            $this->columnCache[$table] = Schema::hasColumn($table, 'tenant_id');
        } catch (\Throwable) {
            $this->columnCache[$table] = false;
        }

        return $this->columnCache[$table];
    }

    public function normalizeDomain(?string $raw): string
    {
        $value = strtolower(trim((string) $raw));
        $value = preg_replace('#^https?://#', '', $value) ?? $value;
        $value = explode('/', $value)[0] ?? $value;
        $value = explode(':', $value)[0] ?? $value;
        $value = rtrim($value, '.');
        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return $value;
    }

    /**
     * Check whether the given HTTP host actually belongs to `$tenant`
     * (primary domain or explicitly configured alias domain).
     */
    public function hostBelongsToTenant(string $rawHost, Tenant $tenant): bool
    {
        $host = $this->normalizeDomain($rawHost);
        if ($host === '') {
            return false;
        }

        $candidates = [];
        $primary = $this->normalizeDomain($tenant->primary_domain);
        if ($primary !== '') {
            $candidates[] = $primary;
        }
        foreach ((array) ($tenant->additional_domains_json ?? []) as $extra) {
            $norm = $this->normalizeDomain((string) $extra);
            if ($norm !== '') {
                $candidates[] = $norm;
            }
        }
        foreach ($this->domainMap() as $mappedHost => $mappedTenantId) {
            if ((int) $mappedTenantId === (int) $tenant->id && $mappedHost !== '') {
                $candidates[] = $mappedHost;
            }
        }

        foreach (array_unique($candidates) as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return the flag emoji for an ISO-3166 alpha-2 country code (e.g. KE -> 🇰🇪),
     * preferring an already-stored emoji from `countries.flag_emoji` when non-empty.
     */
    public static function flagEmojiFor(?string $countryCode, ?string $storedEmoji = null): string
    {
        $stored = trim((string) $storedEmoji);
        if ($stored !== '') {
            return $stored;
        }

        $code = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $countryCode) ?? '');
        if (strlen($code) !== 2) {
            return '🌍';
        }

        $first = 0x1F1E6 + (ord($code[0]) - ord('A'));
        $second = 0x1F1E6 + (ord($code[1]) - ord('A'));

        if (function_exists('mb_chr')) {
            return mb_chr($first, 'UTF-8').mb_chr($second, 'UTF-8');
        }

        return json_decode('"\\uD83C'.sprintf('\\u%04X', $first - 0x10000 + 0xDC00).'\\uD83C'.sprintf('\\u%04X', $second - 0x10000 + 0xDC00).'"') ?: '🌍';
    }

    /**
     * Resolve the active tenant for an HTTP request.
     * Supports explicit tenant-domain lookup (1h cache) and super-admin ?tenant= switching
     * & session switcher, optional staging header X-Tenant-Slug, primary fallback, or strict 404 flag.
     */
    public function resolveFromRequest(Request $request): ?Tenant
    {
        $this->resolvedUnknownDomain = false;
        $this->globalAdminView = false;
        $host = $this->normalizeDomain($request->getHost());
        $this->requestedHost = $host;

        if (! $this->hasTenantsTable()) {
            return null;
        }

        $user = $request->user();
        $isSuperAdmin = $user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin();
        $isAdminPath = $request->is('admin') || $request->is('admin/*');

        // 1. Non-super tenant-scoped admins are ALWAYS locked to their own tenant
        if ($user && $user->isAdmin() && ! $isSuperAdmin && ! empty($user->tenant_id) && $isAdminPath) {
            $locked = Tenant::query()->find((int) $user->tenant_id);
            if ($locked) {
                $this->setCurrent($locked);

                return $locked;
            }
        }

        // 2. Super-admin explicit ?tenant= override (slug or 'global'/'all')
        $queryTenant = trim((string) $request->query('tenant', ''));
        if ($queryTenant !== '' && $isSuperAdmin) {
            if (in_array(strtolower($queryTenant), ['global', 'all', 'none'], true)) {
                $this->enterGlobalView(true);
                $primary = $this->primary();
                if ($primary) {
                    $this->currentTenant = $primary;
                    app()->instance('tenant', $primary);
                }

                return $primary;
            }

            $matched = Tenant::query()->where('slug', strtolower($queryTenant))->first();
            if ($matched) {
                $this->rememberAdminSwitch($matched->slug);
                $this->setCurrent($matched);

                return $matched;
            }
        }

        // 3. Super-admin persisted session tenant switcher inside /admin
        if ($isSuperAdmin && $isAdminPath && $request->hasSession()) {
            $switched = (string) $request->session()->get(self::SESSION_SWITCH_KEY, '');
            if ($switched === 'global') {
                $this->globalAdminView = true;
                $primary = $this->primary();
                if ($primary) {
                    $this->currentTenant = $primary;
                    app()->instance('tenant', $primary);
                }

                return $primary;
            }
            if ($switched !== '') {
                $matched = Tenant::query()->where('slug', $switched)->first();
                if ($matched) {
                    $this->setCurrent($matched);

                    return $matched;
                }
            }
        }

        // 4. Exact host lookup via cached domain -> tenant_id map (1 hour TTL)
        $tenant = $this->findByDomain($host);

        // 5. Local / test / preview hosts always map safely to primary tenant
        if (! $tenant && $this->isLocalOrPreviewHost($host)) {
            $tenant = $this->primary();
        }

        // 6. Unknown domain handling: strict 404 or fallback to primary with warning log
        if (! $tenant) {
            $strict = filter_var(Setting::getValue('multitenancy.strict_unknown_domain', '0'), FILTER_VALIDATE_BOOLEAN);
            if ($strict) {
                $this->resolvedUnknownDomain = true;

                return null;
            }

            if ($host !== '' && ! app()->runningUnitTests()) {
                Log::warning('IdentifyTenant: unknown host fell back to primary tenant', ['host' => $host]);
            }
            $tenant = $this->primary();
        }

        if ($tenant) {
            $this->setCurrent($tenant);
        }

        return $tenant;
    }

    public function findByDomain(string $rawHost): ?Tenant
    {
        $host = $this->normalizeDomain($rawHost);
        if ($host === '' || ! $this->hasTenantsTable()) {
            return null;
        }

        $map = $this->domainMap();
        if (isset($map[$host])) {
            return Tenant::query()->with('branding')->find($map[$host]);
        }

        // Direct DB fallback for freshly created domains before cache refresh
        $dom = TenantDomain::query()->where('domain', $host)->first();
        if ($dom) {
            $this->clearDomainCache();

            return Tenant::query()->with('branding')->find($dom->tenant_id);
        }

        $direct = Tenant::query()->with('branding')->where('primary_domain', $host)->first();
        if ($direct) {
            $this->clearDomainCache();

            return $direct;
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    public function domainMap(): array
    {
        try {
            return Cache::remember(self::DOMAIN_CACHE_KEY, 3600, function () {
                $map = [];
                if (Schema::hasTable('tenant_domains')) {
                    foreach (TenantDomain::query()->get(['domain', 'tenant_id']) as $d) {
                        $norm = $this->normalizeDomain($d->domain);
                        if ($norm !== '') {
                            $map[$norm] = (int) $d->tenant_id;
                        }
                    }
                }
                foreach (Tenant::query()->get(['id', 'primary_domain', 'additional_domains_json']) as $t) {
                    $norm = $this->normalizeDomain($t->primary_domain);
                    if ($norm !== '') {
                        $map[$norm] = (int) $t->id;
                    }
                    foreach ((array) ($t->additional_domains_json ?? []) as $extra) {
                        $en = $this->normalizeDomain((string) $extra);
                        if ($en !== '') {
                            $map[$en] = (int) $t->id;
                        }
                    }
                }

                return $map;
            });
        } catch (\Throwable) {
            return [];
        }
    }

    public function clearDomainCache(): void
    {
        try {
            Cache::forget(self::DOMAIN_CACHE_KEY);
        } catch (\Throwable) {
        }
        $this->settingMemoryCache = [];
    }

    public function isLocalOrPreviewHost(string $host): bool
    {
        return $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || $host === '::1'
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || str_ends_with($host, '.e2b.app')
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.localhost');
    }

    public function isUnknownDomain(): bool
    {
        return $this->resolvedUnknownDomain;
    }

    public function requestedHost(): ?string
    {
        return $this->requestedHost;
    }

    public function primary(): ?Tenant
    {
        if (! $this->hasTenantsTable()) {
            return null;
        }

        return Tenant::query()->with('branding')->where('is_primary', true)->first()
            ?? Tenant::query()->with('branding')->orderBy('id')->first();
    }

    public function current(): ?Tenant
    {
        if ($this->currentTenant instanceof Tenant) {
            return $this->currentTenant;
        }

        if (! $this->hasTenantsTable()) {
            return null;
        }

        $this->currentTenant = $this->primary();
        if ($this->currentTenant) {
            app()->instance('tenant', $this->currentTenant);
        }

        return $this->currentTenant;
    }

    public function id(): int
    {
        return (int) ($this->currentTenant?->id ?? $this->current()?->id ?? 1);
    }

    public function setCurrent(?Tenant $tenant): void
    {
        $this->currentTenant = $tenant;
        $this->globalAdminView = false;
        if ($tenant) {
            app()->instance('tenant', $tenant);
        } else {
            app()->forgetInstance('tenant');
        }
    }

    public function enterGlobalView(bool $persistSession = false): void
    {
        $this->globalAdminView = true;
        if ($persistSession) {
            try {
                if (function_exists('session') && session()->isStarted()) {
                    session([self::SESSION_SWITCH_KEY => 'global']);
                }
            } catch (\Throwable) {
            }
        }
    }

    public function isGlobalAdminView(): bool
    {
        return $this->globalAdminView;
    }

    public function isSwitchedTenantSession(): bool
    {
        try {
            if (! function_exists('session') || ! session()->isStarted()) {
                return false;
            }
            $val = (string) session(self::SESSION_SWITCH_KEY, '');

            return $val !== '' && $val !== 'global';
        } catch (\Throwable) {
            return false;
        }
    }

    public function rememberAdminSwitch(string $slug): void
    {
        try {
            if (! function_exists('session') || ! session()->isStarted()) {
                return;
            }
            session([self::SESSION_SWITCH_KEY => $slug]);
            $recent = array_values(array_unique(array_merge([$slug], (array) session(self::SESSION_RECENT_KEY, []))));
            session([self::SESSION_RECENT_KEY => array_slice($recent, 0, 5)]);
        } catch (\Throwable) {
        }
    }

    public function shouldApplyScope(): bool
    {
        if ($this->scopeSuspended || $this->globalAdminView) {
            return false;
        }

        return $this->hasTenantsTable() && $this->currentTenant instanceof Tenant;
    }

    /**
     * Temporarily execute a callback without the global TenantScope.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutScope(callable $callback): mixed
    {
        $prev = $this->scopeSuspended;
        $this->scopeSuspended = true;
        try {
            return $callback();
        } finally {
            $this->scopeSuspended = $prev;
        }
    }

    /**
     * Execute a callback strictly scoped to a given Tenant, restoring prior state afterward.
     *
     * @template T
     *
     * @param  callable(Tenant): T  $callback
     * @return T
     */
    public function runInTenant(Tenant $tenant, callable $callback): mixed
    {
        $prevTenant = $this->currentTenant;
        $prevGlobal = $this->globalAdminView;
        $prevSuspended = $this->scopeSuspended;
        $prevLocale = app()->getLocale();
        $prevTz = config('app.timezone');

        $this->currentTenant = $tenant;
        $this->globalAdminView = false;
        $this->scopeSuspended = false;
        app()->instance('tenant', $tenant);
        if (! empty($tenant->default_locale)) {
            app()->setLocale($tenant->default_locale);
        }
        if (! empty($tenant->timezone)) {
            config(['app.timezone' => $tenant->timezone]);
        }

        try {
            return $callback($tenant);
        } finally {
            $this->currentTenant = $prevTenant;
            $this->globalAdminView = $prevGlobal;
            $this->scopeSuspended = $prevSuspended;
            app()->setLocale($prevLocale);
            config(['app.timezone' => $prevTz]);
            if ($prevTenant) {
                app()->instance('tenant', $prevTenant);
            } else {
                app()->forgetInstance('tenant');
            }
        }
    }

    /**
     * Iterate over every active tenant for scheduled cron commands.
     *
     * @param  callable(Tenant): mixed  $callback
     * @return array<string, mixed>
     */
    public function forEachActiveTenant(callable $callback): array
    {
        if (! $this->hasTenantsTable()) {
            return [];
        }

        $results = [];
        $tenants = $this->withoutScope(fn () => Tenant::query()->where('status', 'active')->orderByDesc('is_primary')->orderBy('id')->get());
        foreach ($tenants as $tenant) {
            $results[$tenant->slug] = $this->runInTenant($tenant, $callback);
        }

        return $results;
    }

    public function cacheKey(string $key, ?int $tenantId = null): string
    {
        $id = $tenantId ?? $this->id();

        return "tenant:{$id}:{$key}";
    }

    public function storagePrefix(?Tenant $tenant = null): string
    {
        $slug = ($tenant ?? $this->current())?->slug ?: 'kenya';

        return 'tenants/'.$slug;
    }

    public function getSetting(string $group, string $key, mixed $default = null, ?int $tenantId = null): mixed
    {
        $tid = $tenantId ?? $this->id();
        $memKey = "{$tid}.{$group}.{$key}";
        if (array_key_exists($memKey, $this->settingMemoryCache)) {
            return $this->settingMemoryCache[$memKey];
        }

        try {
            if (! Schema::hasTable('tenant_settings')) {
                return $default;
            }
            $row = TenantSetting::query()
                ->where('tenant_id', $tid)
                ->where('group', $group)
                ->where('key', $key)
                ->first();

            if (! $row || $row->inherit_from_primary) {
                if ($tid !== 1) {
                    $primary = TenantSetting::query()
                        ->where('tenant_id', 1)
                        ->where('group', $group)
                        ->where('key', $key)
                        ->first();
                    if ($primary) {
                        $row = $primary;
                    }
                }
            }

            if (! $row) {
                $this->settingMemoryCache[$memKey] = $default;

                return $default;
            }

            $val = $this->castSettingValue($row->value, (string) $row->type);
            $this->settingMemoryCache[$memKey] = $val;

            return $val;
        } catch (\Throwable) {
            return $default;
        }
    }

    public function setSetting(
        int $tenantId,
        string $group,
        string $key,
        mixed $value,
        string $type = 'string',
        ?int $updatedBy = null,
        bool $isLocked = false,
        bool $inherit = false,
    ): TenantSetting {
        $stored = match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'int' => (string) ((int) $value),
            'json' => is_string($value) ? $value : json_encode($value),
            'encrypted' => ($value === null || $value === '') ? '' : Crypt::encryptString((string) $value),
            default => (string) ($value ?? ''),
        };

        $existing = TenantSetting::query()
            ->where('tenant_id', $tenantId)
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        $old = $existing?->value;

        $row = TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'group' => $group, 'key' => $key],
            [
                'value' => $stored,
                'type' => $type,
                'is_locked' => $isLocked,
                'inherit_from_primary' => $inherit,
                'updated_by' => $updatedBy,
            ]
        );

        unset($this->settingMemoryCache["{$tenantId}.{$group}.{$key}"]);

        if ($old !== $stored && $type !== 'encrypted') {
            $this->audit($tenantId, 'setting.updated', $group, 'TenantSetting', "{$group}.{$key}", ['value' => $old], ['value' => $stored], $updatedBy);
        }

        return $row;
    }

    public function audit(
        ?int $tenantId,
        string $action,
        string $group = 'tenant',
        ?string $targetType = null,
        ?string $targetId = null,
        ?array $old = null,
        ?array $new = null,
        ?int $userId = null,
    ): void {
        try {
            if (! Schema::hasTable('tenant_audit_logs')) {
                return;
            }
            TenantAuditLog::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $userId ?? auth()->id(),
                'action' => $action,
                'group' => $group,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'old_value_json' => $old,
                'new_value_json' => $new,
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable) {
        }
    }

    protected function castSettingValue(?string $raw, string $type): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($type) {
            'bool' => in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true),
            'int' => (int) $raw,
            'json' => json_decode($raw, true) ?? [],
            'encrypted' => $raw === '' ? '' : $this->safeDecrypt($raw),
            default => $raw,
        };
    }

    protected function safeDecrypt(string $raw): string
    {
        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return '';
        }
    }
}
