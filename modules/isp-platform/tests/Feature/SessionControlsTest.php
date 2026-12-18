<?php
namespace Tests\Feature;

use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

final class SessionControlsTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $gateway;
    private string $ownerToken = '';
    /** @var array<string,int|string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->gateway = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->gateway));
        config(['services.access_control_token' => 'bridge-secret']);
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'KAHAWA'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd']);
        $capped = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Monthly 20M', 'speed_mbps' => 20, 'price_minor' => 250000, 'currency' => 'KES', 'validity_minutes' => 43200, 'data_cap_mb' => 1, 'throttle_speed_mbps' => 2, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $plain = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Hourly 5M', 'speed_mbps' => 5, 'price_minor' => 2000, 'currency' => 'KES', 'validity_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $ben = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ben', 'phone' => '254700000012', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $make = static function (int $client, int $package, string $token, array $extra = []) use ($reseller, $router, $now): int {
            $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-'.bin2hex(random_bytes(5)), 'amount_minor' => 250000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
            return DB::table('client_sessions')->insertGetId($extra + ['reseller_id' => $reseller, 'isp_client_id' => $client, 'isp_router_id' => $router, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', $token), 'status' => 'active', 'paid_until' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        };
        $this->ids = ['reseller' => $reseller, 'capped' => $capped, 'plain' => $plain, 'router' => $router, 'ann' => $ann, 'ben' => $ben,
            'heavy' => $make($ann, $capped, 'tok-heavy', ['bytes_in' => 600000, 'bytes_out' => 500000]),   // 1.1 MB > 1 MB cap
            'light' => $make($ben, $capped, 'tok-light', ['bytes_in' => 1000, 'bytes_out' => 2000]),
            'hourly' => $make($ben, $plain, 'tok-hourly', ['bytes_in' => 900000000, 'bytes_out' => 900000000])]; // no cap → never throttled
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'Accept' => 'application/json']);
    }

    private function userRow(int $sessionId): array
    {
        foreach ($this->gateway->rows('/ip/hotspot/user') as $row) { if ($row['name'] === 'nb-s'.$sessionId) { return $row; } }
        $this->fail('hotspot user nb-s'.$sessionId.' not found');
    }

    public function test_fair_usage_switches_the_profile_to_a_throttled_one_once_the_cap_is_used(): void
    {
        $provisioner = app(RouterProvisioner::class);
        $this->assertSame('provisioned', $provisioner->syncSession($this->ids['heavy']));
        $this->assertSame('provisioned', $provisioner->syncSession($this->ids['light']));
        $this->assertSame('provisioned', $provisioner->syncSession($this->ids['hourly']));

        $this->assertSame('nb-pkg-'.$this->ids['capped'].'-fup', $this->userRow($this->ids['heavy'])['profile']);
        $this->assertSame('nb-pkg-'.$this->ids['capped'], $this->userRow($this->ids['light'])['profile']);
        $this->assertSame('nb-pkg-'.$this->ids['plain'], $this->userRow($this->ids['hourly'])['profile'], 'no cap → full speed regardless of usage');

        $profiles = collect($this->gateway->rows('/ip/hotspot/user/profile'))->keyBy('name');
        $this->assertSame('20M/20M', $profiles['nb-pkg-'.$this->ids['capped']]['rate-limit']);
        $this->assertSame('2M/2M', $profiles['nb-pkg-'.$this->ids['capped'].'-fup']['rate-limit']);

        // Accounting hook: marks the session and pushes the profile immediately, once
        $this->assertSame('throttled', $provisioner->applyFairUsage($this->ids['heavy']));
        $this->assertNotNull(DB::table('client_sessions')->where('id', $this->ids['heavy'])->value('throttled_at'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'session.fair_usage_throttled')->count());
        $this->assertSame('already_throttled', $provisioner->applyFairUsage($this->ids['heavy']));
        $this->assertSame('within_cap', $provisioner->applyFairUsage($this->ids['light']));
        $this->assertSame('within_cap', $provisioner->applyFairUsage($this->ids['hourly']));

        // The five-minute pass keeps the throttled profile while the cap is exceeded and lifts it when usage resets
        $this->assertSame('updated', $provisioner->syncSession($this->ids['heavy']));
        $this->assertSame('nb-pkg-'.$this->ids['capped'].'-fup', $this->userRow($this->ids['heavy'])['profile']);
        DB::table('client_sessions')->where('id', $this->ids['heavy'])->update(['bytes_in' => 10, 'bytes_out' => 10]);
        $this->assertSame('updated', $provisioner->syncSession($this->ids['heavy']));
        $this->assertSame('nb-pkg-'.$this->ids['capped'], $this->userRow($this->ids['heavy'])['profile']);
    }

    public function test_accounting_interim_crossing_the_cap_throttles_immediately_and_stop_records_the_reason(): void
    {
        $token = 'tok-light';
        $r = $this->withHeaders(['Authorization' => 'Bearer bridge-secret', 'Accept' => 'application/json'])->postJson('/api/radius/accounting', ['session_token' => $token, 'status' => 'interim', 'input_octets' => 700000, 'output_octets' => 500000]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue($r->json('authorized'));
        $this->assertNotNull(DB::table('client_sessions')->where('id', $this->ids['light'])->value('throttled_at'));
        $this->assertSame('nb-pkg-'.$this->ids['capped'].'-fup', $this->userRow($this->ids['light'])['profile']);

        $r = $this->withHeaders(['Authorization' => 'Bearer bridge-secret', 'Accept' => 'application/json'])->postJson('/api/radius/accounting', ['session_token' => $token, 'status' => 'stop']);
        $this->assertSame(200, $r->status(), $r->content());
        $session = DB::table('client_sessions')->where('id', $this->ids['light'])->first();
        $this->assertSame('expired', $session->status);
        $this->assertSame('accounting_stop', $session->ended_reason);

        // Unauthorised session (payment no longer valid) is revoked with its reason
        DB::table('billing_payments')->where('id', DB::table('client_sessions')->where('id', $this->ids['hourly'])->value('billing_payment_id'))->update(['status' => 'failed']);
        $r = $this->withHeaders(['Authorization' => 'Bearer bridge-secret', 'Accept' => 'application/json'])->postJson('/api/radius/accounting', ['session_token' => 'tok-hourly', 'status' => 'interim']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('revoked', DB::table('client_sessions')->where('id', $this->ids['hourly'])->value('status'));
        $this->assertSame('payment_or_license_invalid', DB::table('client_sessions')->where('id', $this->ids['hourly'])->value('ended_reason'));
    }

    public function test_every_way_a_session_ends_leaves_a_reason_visible_in_the_live_list(): void
    {
        $r = $this->as()->postJson('/api/sessions/'.$this->ids['heavy'].'/disconnect');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('admin_disconnect', DB::table('client_sessions')->where('id', $this->ids['heavy'])->value('ended_reason'));

        $r = $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ben'].'/status', ['status' => 'suspended']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('client_suspended', DB::table('client_sessions')->where('id', $this->ids['light'])->value('ended_reason'));

        // Expired bundle is revoked by the reconcile pass with its own reason
        DB::table('client_sessions')->where('id', $this->ids['hourly'])->update(['status' => 'active', 'paid_until' => now()->subMinute(), 'ended_reason' => null]);
        Artisan::call('platform:reconcile');
        $this->assertSame('expired', DB::table('client_sessions')->where('id', $this->ids['hourly'])->value('ended_reason'));

        $rows = collect($this->as()->getJson('/api/sessions/live')->assertStatus(200)->json('data'));
        $this->assertSame(['admin_disconnect', 'client_suspended', 'expired'], $rows->sortBy('id')->pluck('ended_reason')->values()->all());
        $this->assertArrayHasKey('throttled_at', $rows->first());
    }

    public function test_packages_accept_a_throttle_speed_and_monthly_plans_get_a_renewal_reminder(): void
    {
        $r = $this->as()->postJson('/api/reseller/packages', ['name' => 'Weekly 10M', 'speed_mbps' => 10, 'price_minor' => 70000, 'validity_minutes' => 10080, 'data_cap_mb' => 20480, 'throttle_speed_mbps' => 1]);
        $this->assertSame(201, $r->status(), $r->content());
        $id = (int)$r->json('id');
        $this->assertSame(1, (int)$r->json('throttle_speed_mbps'));
        $r = $this->as()->putJson('/api/reseller/packages/'.$id, ['throttle_speed_mbps' => 4]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(4, (int)DB::table('internet_packages')->where('id', $id)->value('throttle_speed_mbps'));
        $this->as()->postJson('/api/reseller/packages', ['name' => 'Bad', 'speed_mbps' => 10, 'price_minor' => 100, 'validity_minutes' => 60, 'throttle_speed_mbps' => 0])->assertStatus(422);

        // 30-day plan ending in three days → renewal reminder; hourly session never gets one
        Http::swap(new Factory());
        Http::fake(['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => []]], 200)]);
        Artisan::call('notifications:run');
        $this->assertSame(0, DB::table('sms_logs')->where('campaign', 'subscription_renewal_reminder')->count());
        DB::table('client_sessions')->where('id', $this->ids['heavy'])->update(['paid_until' => now()->addHours(72)]);
        Artisan::call('notifications:run');
        $log = DB::table('sms_logs')->where('campaign', 'subscription_renewal_reminder')->first();
        $this->assertNotNull($log);
        $this->assertSame('254700000011', $log->recipient);
        $this->assertStringContainsString('Hi Ann, your Kahawa WiFi Ltd Monthly 20M plan ends on', $log->message);
        $this->assertSame('sent', DB::table('notification_log')->where('subject', 'session:'.$this->ids['heavy'].':renewal')->value('status'));
        Artisan::call('notifications:run');
        $this->assertSame(1, DB::table('sms_logs')->where('campaign', 'subscription_renewal_reminder')->count(), 'once per session');
    }
}
