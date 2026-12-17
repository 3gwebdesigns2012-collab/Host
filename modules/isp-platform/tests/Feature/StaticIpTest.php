<?php
namespace Tests\Feature;

use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

final class StaticIpTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $gateway;
    private FakeRouterGatewayFactory $factory;
    private string $ownerToken = '';
    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->gateway = new FakeRouterGateway();
        $this->factory = new FakeRouterGatewayFactory($this->gateway);
        $this->app->instance(RouterGatewayFactory::class, $this->factory);
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Monthly 20M', 'speed_mbps' => 20, 'price_minor' => 250000, 'currency' => 'KES', 'validity_minutes' => 43200, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->factory->servicesByRouter[$router] = ['hotspot', 'pppoe'];
        $ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'mac_address' => 'aa:bb:cc:dd:ee:01', 'static_ip' => '10.10.0.7', 'created_at' => $now, 'updated_at' => $now]);
        $ben = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ben', 'phone' => '254700000012', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $ann, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-'.bin2hex(random_bytes(5)), 'amount_minor' => 250000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
        $session = DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $ann, 'isp_router_id' => $router, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', 'tok-ann'), 'status' => 'active', 'paid_until' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'router' => $router, 'ann' => $ann, 'ben' => $ben, 'session' => $session];
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'Accept' => 'application/json']);
    }

    /** @return array<string,string> */
    private function binding(): array
    {
        $rows = $this->gateway->rows('/ip/hotspot/ip-binding');
        $this->assertCount(1, $rows, json_encode($rows));
        return $rows[0];
    }

    /** @return array<string,string> */
    private function secret(): array
    {
        foreach ($this->gateway->rows('/ppp/secret') as $row) { if ($row['name'] === 'nb-s'.$this->ids['session']) { return $row; } }
        $this->fail('ppp secret not found');
    }

    public function test_static_ip_is_bound_on_the_router_and_released_when_cleared(): void
    {
        $provisioner = app(RouterProvisioner::class);
        $this->assertSame('provisioned', $provisioner->syncSession($this->ids['session']));
        $binding = $this->binding();
        $this->assertSame('10.10.0.7', $binding['address']);
        $this->assertSame('AA:BB:CC:DD:EE:01', $binding['mac-address']);
        $this->assertSame('regular', $binding['type']);
        $this->assertSame('netbill:static:'.$this->ids['ann'], $binding['comment']);
        $this->assertSame('10.10.0.7', $this->secret()['remote-address'], 'PPPoE secret carries the static address');
        $this->assertSame(1, DB::table('audit_events')->where('event', 'router.static_ip_bound')->count());

        $this->assertSame('updated', $provisioner->syncSession($this->ids['session']));
        $this->assertCount(1, $this->gateway->rows('/ip/hotspot/ip-binding'), 'one binding per client, updated in place');

        $r = $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ann'], ['static_ip' => null]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertNull($r->json('client.static_ip'));
        $this->assertSame('aa:bb:cc:dd:ee:01', $r->json('client.mac_address'), 'MAC stays as stored');
        $this->assertSame(['updated'], array_values($r->json('router_outcomes')));
        $this->assertSame([], $this->gateway->rows('/ip/hotspot/ip-binding'), 'binding removed');
        $this->assertEmpty($this->secret()['remote-address'] ?? '', 'PPP secret no longer carries a static address');
        $this->assertSame(1, DB::table('audit_events')->where('event', 'router.static_ip_released')->count());

        $r = $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ann'], ['static_ip' => '10.10.0.8', 'mac_address' => 'AA:BB:CC:DD:EE:02']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('10.10.0.8', $this->binding()['address']);
        $this->assertSame('AA:BB:CC:DD:EE:02', $this->binding()['mac-address']);

        $r = $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ann'], ['mac_address' => null]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame([], $this->gateway->rows('/ip/hotspot/ip-binding'), 'a binding needs both the IP and the MAC');
        $this->assertSame('10.10.0.8', $this->secret()['remote-address'], 'PPPoE keeps the address without a MAC');
    }

    public function test_static_ip_must_be_valid_and_unique_within_the_reseller(): void
    {
        $this->as()->postJson('/api/reseller/clients', ['phone' => '254700000099', 'static_ip' => '999.1.1.1'])->assertStatus(422);
        $this->as()->postJson('/api/reseller/clients', ['phone' => '254700000099', 'mac_address' => 'not-a-mac'])->assertStatus(422);
        $r = $this->as()->postJson('/api/reseller/clients', ['phone' => '254700000099', 'static_ip' => '10.10.0.7']);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('already assigned', $r->json('message'));

        $r = $this->as()->postJson('/api/reseller/clients', ['phone' => '254700000099', 'name' => 'Cyd', 'static_ip' => '10.10.0.9', 'mac_address' => 'aa:bb:cc:dd:ee:09']);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame('10.10.0.9', DB::table('isp_clients')->where('phone', '254700000099')->value('static_ip'));
        $this->assertSame('AA:BB:CC:DD:EE:09', DB::table('isp_clients')->where('phone', '254700000099')->value('mac_address'), 'normalised to upper case on create');

        $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ben'], ['static_ip' => '10.10.0.7'])->assertStatus(422);
        $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ben'], ['static_ip' => '10.10.0.7x'])->assertStatus(422);
        $this->as()->patchJson('/api/reseller/clients/9999', ['static_ip' => '10.10.0.5'])->assertStatus(404);
        $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ann'], ['static_ip' => '10.10.0.7'])->assertStatus(200);
        $r = $this->as()->patchJson('/api/reseller/clients/'.$this->ids['ben'], ['static_ip' => '10.10.0.5']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame([], $r->json('router_outcomes'), 'no live session → nothing to sync');
        $this->assertSame('client.updated', DB::table('audit_events')->where('subject_id', (string)$this->ids['ben'])->orderByDesc('id')->value('event'));
    }
}
