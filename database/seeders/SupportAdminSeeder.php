<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Services\CaptchaService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Idempotently provisions/updates the Remitova Super Admin only when an explicit
 * SUPPORT_ADMIN_PASSWORD is configured. The web installer remains the preferred
 * way to create the first administrator; there is no shared default password.
 * CAPTCHA form entries are still initialized disabled for administrator setup.
 */
class SupportAdminSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@remitova.co.ke';

    public function run(): void
    {
        if (Schema::hasTable('users')) {
            $now = now();
            $override = trim((string) env('SUPPORT_ADMIN_PASSWORD', ''));
            // Never install a known default credential. The web installer creates the initial admin;
            // unattended deployments must explicitly provide a strong secret through the environment.
            $passwordHash = $override !== '' ? Hash::make($override) : null;

            $primaryTenantId = null;
            if (Schema::hasTable('tenants')) {
                $pid = DB::table('tenants')->where('is_primary', true)->value('id');
                if ($pid) $primaryTenantId = (int) $pid;
            }

            $adminEmail = strtolower(trim((string) env('SUPPORT_ADMIN_EMAIL', self::ADMIN_EMAIL)));
            $payload = [
                'name' => 'Remitova Super Admin',
                'role' => 'admin',
                'status' => 'active',
                'phone' => '+254710496209',
                'county' => 'Nairobi',
                'email_verified_at' => $now,
                'updated_at' => $now,
            ];

            $optionalCols = [
                'is_global_super_admin' => true,
                'is_verified' => true,
                'is_banned' => false,
                'account_verified_at' => $now,
                'verification_channel' => 'system_seeded',
                'must_change_password' => false,
                'must_confirm_otp_on_first_login' => false,
                'deleted_at' => null,
            ];
            foreach ($optionalCols as $col => $val) {
                if (Schema::hasColumn('users', $col)) $payload[$col] = $val;
            }
            if ($primaryTenantId !== null && Schema::hasColumn('users', 'tenant_id')) $payload['tenant_id'] = $primaryTenantId;

            if ($passwordHash !== null) $payload['password'] = $passwordHash;
            $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [$adminEmail])->first();

            if ($existing) {
                DB::table('users')->where('id', $existing->id)->update($payload);
            } elseif ($passwordHash !== null) {
                $payload['email'] = $adminEmail;
                $payload['created_at'] = $now;
                if (Schema::hasColumn('users', 'referral_code')) $payload['referral_code'] = 'RMT'.strtoupper(Str::random(6));
                if (Schema::hasColumn('users', 'remember_token')) $payload['remember_token'] = Str::random(10);
                DB::table('users')->insert($payload);
            }
        }

        // Ensure all 18 CAPTCHA form slots exist disabled ('none') so Admin picks & activates one
        $this->seedCaptchaDefaults();
    }

    public function seedCaptchaDefaults(): void
    {
        try {
            app(CaptchaService::class)->ensureAllFormsSeeded();
        } catch (\Throwable) {
        }
    }
}
