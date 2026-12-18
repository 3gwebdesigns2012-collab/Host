<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** The single RemitOva-owned ISP workspace used for centrally managed public packages. */
final class PlatformResellerSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $existing = DB::table('resellers')->where('slug', 'remitova-isp')->first();
        if ($existing) {
            $settings = json_decode((string) ($existing->settings ?? ''), true);
            $settings = is_array($settings) ? $settings : [];
            $settings = array_merge($settings, [
                'currency' => 'KES',
                'platform_owned' => true,
                'central_admin' => true,
            ]);
            DB::table('resellers')->where('id', $existing->id)->update([
                'name' => 'RemitOva ISP',
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
            return;
        }

        DB::table('resellers')->insert([
            'name' => 'RemitOva ISP',
            'slug' => 'remitova-isp',
            'status' => 'active',
            'subscription_ends_at' => null,
            'settings' => json_encode(['currency' => 'KES', 'platform_owned' => true, 'central_admin' => true]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
