<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 115 — Part 11: Default Endpoint Rate-Limit Presets across Tenant Security Policies.
 */
class RateLimitSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_security_policies')) {
            return;
        }
        DB::table('tenant_security_policies')
            ->where('login_throttle_per_min', 0)
            ->update([
                'login_throttle_per_min' => 5,
                'register_throttle_per_min' => 5,
                'otp_throttle_per_min' => 3,
                'api_throttle_per_min' => 120,
                'search_throttle_per_min' => 60,
                'payment_throttle_per_min' => 10,
                'updated_at' => now(),
            ]);
    }
}
