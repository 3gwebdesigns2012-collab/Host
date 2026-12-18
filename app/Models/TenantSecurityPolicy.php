<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSecurityPolicy extends Model
{
    protected $fillable = [
        'tenant_id', 'password_hash_driver', 'bcrypt_cost', 'password_pepper_enabled',
        'hibp_breach_check', 'enforce_admin_2fa', 'require_2fa_sensitive_actions',
        'session_lifetime_minutes', 'session_encrypt', 'session_samesite',
        'session_bind_ip_ua', 'max_concurrent_sessions',
        'login_throttle_per_min', 'register_throttle_per_min', 'otp_throttle_per_min',
        'api_throttle_per_min', 'search_throttle_per_min', 'payment_throttle_per_min',
        'lockout_max_attempts', 'lockout_cooldown_minutes',
        'admin_ip_allowlist_json', 'blocked_countries_json', 'block_tor_exit_nodes',
        'flag_vpn_proxy_admin', 'notify_new_device_login', 'strip_image_exif',
        'sanitize_pdf_svg_uploads', 'escape_csv_formulas', 'ssrf_url_guard',
        'csp_mode', 'hsts_preload', 'audit_retention_years', 'pii_column_encryption',
        'security_contact_email', 'waf_enabled', 'kyc_strict_mode', 'updated_by',
    ];

    protected $casts = [
        'password_pepper_enabled' => 'boolean',
        'hibp_breach_check' => 'boolean',
        'enforce_admin_2fa' => 'boolean',
        'require_2fa_sensitive_actions' => 'boolean',
        'session_encrypt' => 'boolean',
        'session_bind_ip_ua' => 'boolean',
        'block_tor_exit_nodes' => 'boolean',
        'flag_vpn_proxy_admin' => 'boolean',
        'notify_new_device_login' => 'boolean',
        'strip_image_exif' => 'boolean',
        'sanitize_pdf_svg_uploads' => 'boolean',
        'escape_csv_formulas' => 'boolean',
        'ssrf_url_guard' => 'boolean',
        'hsts_preload' => 'boolean',
        'pii_column_encryption' => 'boolean',
        'waf_enabled' => 'boolean',
        'kyc_strict_mode' => 'boolean',
        'admin_ip_allowlist_json' => 'array',
        'blocked_countries_json' => 'array',
    ];

    public static function forTenant(int $tenantId): self
    {
        return self::query()->firstOrCreate(['tenant_id' => $tenantId]);
    }
}
