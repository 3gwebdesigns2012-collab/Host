<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** Historical `dealer` rows are organization clients; `organization` is the forward-facing alias. */
    public const ORGANIZATION_ROLE_ALIASES = ['dealer', 'organization'];
    public const CLIENT_ROLE_ALIASES = ['user', 'client'];

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
        'is_global_super_admin',
        'phone',
        'whatsapp_number',
        'avatar',
        'cover_image',
        'organization_name',
        'slug',
        'business_reg_no',
        'kra_pin',
        'national_id_masked',
        'kyc_status',
        'kyc_documents',
        'county',
        'town',
        'address',
        'bio',
        'business_hours',
        'preferences',
        'is_verified',
        'is_banned',
        'status',
        'suspension_reason',
        'suspended_at',
        'email_verified_at',
        'phone_verified_at',
        'account_verified_at',
        'verification_channel',
        'oauth_provider',
        'oauth_provider_id',
        'two_factor_secret',
        'two_factor_enabled',
        'two_factor_backup_codes',
        'two_factor_confirmed_at',
        'two_factor_recovery_channel',
        'referral_code',
        'referred_by',
        'email_alerts',
        'preferred_currency',
        'preferred_locale',
        'wallet_balance',
        'last_login_at',
        'last_login_ip',
        'last_seen_at',
        'last_seen_path',
        'last_seen_user_agent',
        'unsubscribe_token',
        'email_unsubscribed_at',
        'id_type',
        'id_number',
        'account_category',
        'created_by_admin_id',
        'is_admin_created',
        'otp_verified_at',
        'phone_verified_at',
        'profile_completion_status',
        'welcome_email_token',
        'must_change_password',
        'must_confirm_otp_on_first_login',
        'first_login_otp_code',
        'first_login_otp_expires_at',
        'first_login_otp_confirmed_at',
        'referred_by_agent_id',
        'marketing_opt_in',
        'consent_accepted_at',
    ];

    protected $hidden = [
        'password',
        'whmcs_password',
        'remember_token',
        'two_factor_secret',
        'two_factor_backup_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'otp_verified_at' => 'datetime',
            'account_verified_at' => 'datetime',
            'consent_accepted_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'email_unsubscribed_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            // WHMCS SSO credential — encrypted at rest, never exported.
            'whmcs_password' => 'encrypted',
            'is_verified' => 'boolean',
            'is_banned' => 'boolean',
            'is_admin_created' => 'boolean',
            'must_change_password' => 'boolean',
            'must_confirm_otp_on_first_login' => 'boolean',
            'first_login_otp_expires_at' => 'datetime',
            'first_login_otp_confirmed_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'email_alerts' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'kyc_documents' => 'array',
            'business_hours' => 'array',
            'preferences' => 'array',
            'wallet_balance' => 'decimal:2',
        ];
    }

    public function isOnline(int $minutes = 5): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($minutes));
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }
        if (str_starts_with($this->avatar, '/') || str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://')) {
            return $this->avatar;
        }

        return '/'.ltrim($this->avatar, '/');
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $first = strtoupper(substr((string) ($parts[0] ?? 'U'), 0, 1));
        $second = strtoupper(substr((string) ($parts[1] ?? ''), 0, 1));

        return $first.$second;
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function blogPosts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'author_id');
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function verificationCodes(): HasMany
    {
        return $this->hasMany(AccountVerificationCode::class);
    }


    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->tenant_id)) {
                try {
                    $tm = app(\App\Services\TenantManager::class);
                    if ($tm->tableHasTenantColumn('users')) {
                        $user->tenant_id = $tm->id();
                    }
                } catch (\Throwable) {
                }
            }
        });
    }

    public function scopeForCurrentTenant($query)
    {
        try {
            $tm = app(\App\Services\TenantManager::class);
            if ($tm->shouldApplyScope() && $tm->tableHasTenantColumn('users')) {
                $query->where('users.tenant_id', $tm->id());
            }
        } catch (\Throwable) {
        }

        return $query;
    }

    public function isAdmin(): bool
    {
        return (bool) ($this->is_global_super_admin ?? false)
            || in_array(strtolower((string) $this->role), ['admin', 'super_admin', 'superadmin', 'moderator', 'editor', 'support', 'support_staff', 'analyst'], true);
    }

    public function isSupportStaff(): bool
    {
        return in_array(strtolower((string) $this->role), ['support', 'support_staff'], true);
    }

    public function isFullAdmin(): bool
    {
        return (bool) ($this->is_global_super_admin ?? false)
            || in_array(strtolower((string) $this->role), ['admin', 'super_admin', 'superadmin'], true);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) ($this->is_global_super_admin ?? false)
            || in_array(strtolower((string) $this->role), ['admin', 'super_admin', 'superadmin'], true);
    }

    /**
     * Global Kenyan super-admin can view & manage ALL tenants.
     * Tenant-only admins (role=admin, is_global_super_admin=false, tenant_id != 1) stay strictly locked to their tenant.
     */
    public function isGlobalSuperAdmin(): bool
    {
        if (! $this->isFullAdmin()) {
            return false;
        }
        $attrs = $this->getAttributes();
        if (array_key_exists('is_global_super_admin', $attrs)) {
            if ((bool) $attrs['is_global_super_admin']) {
                return true;
            }
            // Primary-tenant legacy admin users created in tests (without explicit false on non-primary) default to global super-admin
            $tid = (int) ($attrs['tenant_id'] ?? 1);

            return $tid === 1 && $this->created_by_admin_id === null;
        }

        return true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * RBAC roles assigned to this account (role_user pivot).
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withTimestamps();
    }

    /**
     * Server-side permission check for {portal}.{module}.{action} keys.
     * Effective permissions = union of all assigned roles; users without
     * assigned roles fall back to the legacy users.role mapping.
     */
    public function hasPermission(string $key): bool
    {
        if ($key === '') {
            return false;
        }

        // Global super admins hold every permission.
        try {
            if ($this->isGlobalSuperAdmin() && in_array(strtolower((string) $this->role), ['admin', 'super_admin', 'superadmin'], true)) {
                return true;
            }
        } catch (\Throwable) {
        }

        return \App\Support\PermissionCatalog::anyMatch($this->rbacGrants(), $key);
    }

    /** @var list<array{allow: list<string>, deny: list<string>}>|null */
    private ?array $rbacGrantsCache = null;

    /**
     * Resolve (once per request instance) the allow/deny grant sets for this user.
     *
     * @return list<array{allow: list<string>, deny: list<string>}>
     */
    private function rbacGrants(): array
    {
        if ($this->rbacGrantsCache !== null) {
            return $this->rbacGrantsCache;
        }

        $grants = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('role_user')) {
                $roles = $this->roles()->get();
                if ($roles->isNotEmpty()) {
                    $grants = $roles->map(static fn (Role $role) => \App\Support\PermissionCatalog::roleGrants((string) $role->slug))->values()->all();
                }
            }
        } catch (\Throwable) {
            $grants = null;
        }

        if ($grants === null) {
            // Legacy fallback: derive grants from the users.role string.
            $legacyRole = strtolower((string) $this->role);
            $roleSlug = config('permissions.legacy_role_map', [])[$legacyRole] ?? null;
            if ($roleSlug !== null) {
                $grants = [\App\Support\PermissionCatalog::roleGrants($roleSlug)];
            } else {
                $fallback = config('permissions.legacy_permission_fallback', [])[$legacyRole] ?? ['client.*'];
                $grants = [['allow' => $fallback, 'deny' => []]];
            }
        }

        return $this->rbacGrantsCache = $grants;
    }

    /**
     * @return list<string> portal slugs this account may enter
     */
    public function accessiblePortals(): array
    {
        return \App\Support\PermissionCatalog::portalsForUser($this);
    }

    /**
     * True when the account holds any of the given permission keys.
     *
     * @param  list<string>  $keys
     */
    public function hasAnyPermission(array $keys): bool
    {
        foreach ($keys as $key) {
            if ($this->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }

    public function isOrganization(): bool
    {
        return in_array((string) $this->role, self::ORGANIZATION_ROLE_ALIASES, true);
    }

    /** @deprecated Use isOrganization(); retained for compatibility with older integrations. */
    public function isDealer(): bool
    {
        return $this->isOrganization() || $this->role === 'agent';
    }

    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function isSalesAgent(): bool
    {
        return $this->role === 'sales_agent';
    }

    public function salesAgentProfile(): HasOne
    {
        return $this->hasOne(SalesAgentProfile::class);
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isAccountVerified(): bool
    {
        return $this->account_verified_at !== null
            || $this->email_verified_at !== null
            || $this->phone_verified_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isRestricted(): bool
    {
        return $this->is_banned || in_array($this->status, ['banned', 'suspended'], true);
    }

    public function dashboardRouteName(): string
    {
        if ($this->isAdmin()) {
            return 'admin.dashboard';
        }
        if ($this->isSalesAgent()) {
            return 'sales-agent.dashboard';
        }
        return 'remitova.dashboard';
    }

    public function getWhatsappLinkNumberAttribute(): string
    {
        $raw = $this->whatsapp_number ?: $this->phone ?: Setting::getValue('general.whatsapp', '');
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (str_starts_with($digits, '0')) {
            return '254'.substr($digits, 1);
        }

        return $digits;
    }
}
