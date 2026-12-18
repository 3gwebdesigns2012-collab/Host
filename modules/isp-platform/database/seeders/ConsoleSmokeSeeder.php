<?php
namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * A small, realistic operator for the console tab smoke test (scripts/console_tabs_smoke.js): one reseller with a
 * site, bundles, clients, routers, payments, sessions, vouchers, a coupon, a ticket and a few automation rows, plus a
 * platform administrator. Prints the two bearer tokens as one JSON line so the harness can sign its requests.
 * Only ever run in CI / locally (APP_ENV=testing or when --force is given explicitly); never on the live site.
 */
final class ConsoleSmokeSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') && ! env('CONSOLE_SMOKE_SEED')) {
            $this->command?->error('ConsoleSmokeSeeder is for CI smoke tests only (set CONSOLE_SMOKE_SEED=1 to run it outside testing).');
            return;
        }
        $this->call([PaymentMethodCatalogSeeder::class, PlatformPlanSeeder::class]);
        $now = now();

        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa Mtaani WiFi', 'slug' => 'kahawa-mtaani', 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(30), 'settings' => json_encode(['currency' => 'KES']), 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Eva Julius', 'email' => 'owner@kahawa.test', 'phone' => '254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Platform Administrator', 'email' => 'admin@platform.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'two_factor_enabled' => false, 'created_at' => $now, 'updated_at' => $now]);

        $site = DB::table('sales_points')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'address' => 'Kahawa, Nairobi', 'status' => 'active', 'branding' => json_encode(['template' => 'classic-blue']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sales_points')->insert(['reseller_id' => $reseller, 'name' => 'Kahawa University Gate', 'slug' => 'kahawa-university', 'address' => 'Kahawa, Nairobi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        $pk = static fn (string $name, int $speed, int $price, int $minutes, bool $trial = false, ?int $cap = null, string $category = '') => DB::table('internet_packages')->insertGetId([
            'reseller_id' => $reseller, 'name' => $name, 'speed_mbps' => $speed, 'price_minor' => $price, 'currency' => 'KES', 'validity_minutes' => $minutes, 'data_cap_mb' => $cap,
            'is_trial' => $trial, 'enabled' => true, 'package_type' => 'time', 'category' => $category !== '' ? $category : null, 'badge' => $name === 'Kifaru Daily' ? 'Best value' : null, 'created_at' => $now, 'updated_at' => $now]);
        $trial = $pk('Free 30 min trial', 5, 0, 30, true, null, 'Hourly');
        $hourly = $pk('Kahawa 1 Hour', 5, 5000, 60, false, 2048, 'Hourly');
        $daily = $pk('Kifaru Daily', 10, 25000, 1440, false, 10240, 'Daily');
        $weekly = $pk('Kifaru Weekly', 12, 120000, 10080, false, null, 'Weekly');
        $monthly = $pk('Kahawa Monthly', 20, 250000, 43200, false, null, 'Monthly');

        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'sales_point_id' => $site, 'name' => 'Kahawa Stage CCR', 'vendor' => 'mikrotik', 'host' => '41.90.10.21', 'api_port' => 8728,
            'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'netbill', 'password' => 'smoke-secret'], JSON_THROW_ON_ERROR)), 'heartbeat_secret_encrypted' => Crypt::encryptString('hb-secret'), 'enabled' => true, 'health' => 'online', 'telemetry' => json_encode(['cpu' => 12, 'uptime' => '3d4h']), 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_routers')->insert(['reseller_id' => $reseller, 'sales_point_id' => $site, 'name' => 'University Gate hAP', 'vendor' => 'mikrotik', 'host' => '41.90.10.22', 'api_port' => 8728, 'enabled' => true, 'health' => 'offline', 'heartbeat_at' => $now->copy()->subHours(5), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_routers')->insert(['reseller_id' => $reseller, 'name' => 'Spare RB750', 'vendor' => 'mikrotik', 'host' => '10.8.0.3', 'api_port' => 8728, 'enabled' => false, 'health' => 'unknown', 'created_at' => $now, 'updated_at' => $now]);

        $clients = [];
        foreach ([['Ann Wanjiku', '254700000011'], ['Brian Otieno', '254700000012'], ['Cynthia Akinyi', '254700000013'], ['Dennis Kiprop', '254700000014'], ['Esther Muthoni', '254700000015']] as [$name, $phone]) {
            $clients[] = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => $name, 'phone' => $phone, 'status' => 'active', 'marketing_opt_in' => true, 'created_at' => $now->copy()->subDays(20), 'updated_at' => $now]);
        }
        $ref = 1000;
        foreach ([[0, $daily, 'succeeded'], [1, $hourly, 'succeeded'], [2, $weekly, 'succeeded'], [3, $monthly, 'succeeded'], [4, $daily, 'failed'], [0, $hourly, 'succeeded'], [1, $daily, 'pending']] as $i => [$c, $package, $status]) {
            $ref++;
            $when = $now->copy()->subHours(3 * ($i + 1));
            $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $clients[$c], 'internet_package_id' => $package, 'provider' => $i % 3 === 0 ? 'voucher' : 'mpesa', 'reference' => 'SMK-'.$ref, 'amount_minor' => DB::table('internet_packages')->where('id', $package)->value('price_minor'), 'currency' => 'KES', 'status' => $status, 'created_at' => $when, 'updated_at' => $when]);
            if ($status === 'succeeded') {
                DB::table('client_sessions')->insert(['reseller_id' => $reseller, 'isp_client_id' => $clients[$c], 'isp_router_id' => $router, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', 'smoke-token-'.$ref), 'mac_address' => 'AA:BB:CC:DD:EE:'.sprintf('%02X', $c + 1), 'ip_address' => '10.8.0.'.($c + 20), 'status' => $i === 0 ? 'active' : 'expired', 'paid_until' => $i === 0 ? $now->copy()->addHours(20) : $when->copy()->addDay(), 'bytes_in' => 1200000 * ($i + 1), 'bytes_out' => 340000000 * ($i + 1), 'last_accounting_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
            }
        }
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        foreach ([$daily, $hourly, $weekly] as $i => $package) {
            $code = ''; for ($k = 0; $k < 14; $k++) { $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
            DB::table('internet_vouchers')->insert(['reseller_id' => $reseller, 'internet_package_id' => $package, 'code_hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'code_suffix' => substr($code, -4), 'status' => $i === 2 ? 'redeemed' : 'issued', 'client_id' => $i === 2 ? $clients[2] : null, 'expires_at' => $now->copy()->addDays(30), 'redeemed_at' => $i === 2 ? $now->copy()->subDay() : null, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('coupon_codes')->insert(['reseller_id' => $reseller, 'code' => 'KARIBU10', 'kind' => 'percent', 'value' => 10, 'max_uses' => 100, 'used_count' => 3, 'enabled' => true, 'created_by' => $owner, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('support_tickets')->insert(['reseller_id' => $reseller, 'isp_client_id' => $clients[1], 'reference' => 'SMK-T-1', 'category' => 'connectivity', 'subject' => 'Slow speeds in the evening', 'message' => 'From 8pm the connection drops to 1 Mbps.', 'status' => 'open', 'priority' => 'high', 'created_at' => $now->copy()->subHours(6), 'updated_at' => $now]);
        DB::table('notifications')->insert(['user_id' => $owner, 'reseller_id' => $reseller, 'audience' => 'user', 'level' => 'info', 'title' => 'Welcome to your console', 'body' => 'Connect a router to go live.', 'created_at' => $now]);
        DB::table('saved_views')->insert(['reseller_id' => $reseller, 'name' => 'Active clients', 'page' => 'customers', 'filters' => 'status=active', 'default' => true, 'uses' => 4, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_alert_rules')->insert(['reseller_id' => $reseller, 'name' => 'Router silent', 'metric' => 'router_silent_min', 'operator' => 'above', 'threshold' => 10, 'channels' => 'email,push', 'cooldown_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_scheduled_actions')->insert(['reseller_id' => $reseller, 'action' => 'price_change', 'target' => (string) $hourly, 'payload' => '6000', 'run_at' => $now->copy()->addDay(), 'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_onboarding_sequences')->insert(['reseller_id' => $reseller, 'name' => 'New clients', 'welcome_message' => 'Karibu {name}! Your bundle is live.', 'tip_messages' => json_encode(['Top up from the portal', 'Refer a friend for 10% off']), 'first_purchase_coupon' => 'KARIBU10', 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);

        $tokens = ['reseller_id' => $reseller, 'owner_user_id' => $owner, 'admin_user_id' => $admin, 'site_slug' => 'kahawa-stage',
            'reseller_token' => User::find($owner)->createToken('console-smoke')->plainTextToken,
            'admin_token' => User::find($admin)->createToken('console-smoke')->plainTextToken];
        file_put_contents(base_path('storage/app/console-smoke.json'), json_encode($tokens, JSON_THROW_ON_ERROR));
        $this->command?->line(json_encode($tokens, JSON_THROW_ON_ERROR));
    }
}
