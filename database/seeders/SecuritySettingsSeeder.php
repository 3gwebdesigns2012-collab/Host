<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 111 — Part 11 (Part 70): Per-Tenant Security Policies & Default Escrow Settings.
 */
class SecuritySettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_security_policies') || ! Schema::hasTable('tenants')) {
            return;
        }
        $now = now();
        $tenants = DB::table('tenants')->select('id', 'primary_domain', 'default_currency')->get();
        $secRows = [];
        $escrowRows = [];

        foreach ($tenants as $t) {
            $host = $t->primary_domain ?: 'localhost';
            $secRows[] = [
                'tenant_id' => $t->id,
                'password_hash_driver' => 'bcrypt',
                'bcrypt_cost' => 12,
                'password_pepper_enabled' => true,
                'hibp_breach_check' => false,
                'enforce_admin_2fa' => true,
                'require_2fa_sensitive_actions' => true,
                'session_lifetime_minutes' => 120,
                'session_encrypt' => true,
                'session_samesite' => 'lax',
                'max_concurrent_sessions' => 5,
                'session_bind_ip_ua' => false,
                'login_throttle_per_min' => 5,
                'register_throttle_per_min' => 5,
                'otp_throttle_per_min' => 3,
                'api_throttle_per_min' => 120,
                'search_throttle_per_min' => 60,
                'payment_throttle_per_min' => 10,
                'lockout_max_attempts' => 10,
                'lockout_cooldown_minutes' => 15,
                'block_tor_exit_nodes' => false,
                'flag_vpn_proxy_admin' => true,
                'notify_new_device_login' => true,
                'strip_image_exif' => true,
                'sanitize_pdf_svg_uploads' => true,
                'escape_csv_formulas' => true,
                'ssrf_url_guard' => true,
                'csp_mode' => 'report_only',
                'hsts_preload' => true,
                'pii_column_encryption' => true,
                'waf_enabled' => true,
                'kyc_strict_mode' => true,
                'audit_retention_years' => 7,
                'security_contact_email' => 'security@'.$host,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $escrowRows[] = [
                'tenant_id' => $t->id,
                'escrow_enabled' => true,
                'fee_percent' => 1.50,
                'min_fee_amount' => 1500,
                'max_fee_amount' => 150000,
                'fee_paid_by' => 'buyer',
                'min_deposit_percent' => 10,
                'max_deposit_percent' => 100,
                'inspection_window_hours' => 72,
                'require_dual_verification' => true,
                'auto_refund_on_expiry' => false,
                'currency' => $t->default_currency ?: 'KES',
                'enabled_gateways_json' => json_encode(['mpesa_stk', 'intasend', 'snapcashpay', 'paystack', 'airtel_money', 'bank_transfer']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($secRows, 200) as $chunk) {
            DB::table('tenant_security_policies')->insertOrIgnore($chunk);
        }
        if (Schema::hasTable('escrow_settings')) {
            foreach (array_chunk($escrowRows, 200) as $chunk) {
                DB::table('escrow_settings')->insertOrIgnore($chunk);
            }
        }
    }
}
