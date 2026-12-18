<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the operator's primary administrator account (idempotent).
 *
 * Only the specified email is ever created or updated; every other user row is
 * left untouched. Safe to run on every deployment via DeploymentUpgradeService.
 */
class AdminCredentialsSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'qualityessayswriters@gmail.com';

    public const ADMIN_PASSWORD = '@Humble2013$';

    public function run(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $now = now();
        $email = strtolower(self::ADMIN_EMAIL);

        $payload = [
            'name' => 'Remitova Administrator',
            'role' => 'admin',
            'status' => 'active',
            'phone' => '+254710496209',
            'county' => 'Nairobi',
            'password' => Hash::make(self::ADMIN_PASSWORD),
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
            if (Schema::hasColumn('users', $col)) {
                $payload[$col] = $val;
            }
        }

        if (Schema::hasColumn('users', 'tenant_id')) {
            $primaryTenantId = null;
            if (Schema::hasTable('tenants')) {
                $primaryTenantId = DB::table('tenants')->where('is_primary', true)->value('id');
            }
            $payload['tenant_id'] = $primaryTenantId !== null ? (int) $primaryTenantId : 1;
        }

        $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing !== null) {
            // Refresh credentials/role for THIS email only — never other accounts.
            DB::table('users')->where('id', $existing->id)->update($payload);

            return;
        }

        $payload['email'] = $email;
        $payload['created_at'] = $now;
        if (Schema::hasColumn('users', 'referral_code')) {
            $payload['referral_code'] = 'RMT'.strtoupper(Str::random(6));
        }
        if (Schema::hasColumn('users', 'remember_token')) {
            $payload['remember_token'] = Str::random(10);
        }
        DB::table('users')->insert($payload);
    }
}
