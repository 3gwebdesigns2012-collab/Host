<?php
namespace Tests\Feature;

use App\Models\IspRouter;
use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Routeros\RouterUserCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

final class RouterTransferTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $gateway;
    private string $ownerToken = '';
    private string $agentToken = '';
    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->gateway = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->gateway));
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $router = static fn(string $name, string $host) => DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => $name, 'vendor' => 'mikrotik', 'host' => $host, 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $a = $router('Estate A', '10.0.0.1'); $b = $router('Estate B', '10.0.0.2');
        $client = static fn(string $name, string $phone) => DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => $name, 'phone' => $phone, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $session = static function (int $clientId, int $routerId, string $status) use ($reseller, $package, $now): int {
            $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $clientId, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-'.bin2hex(random_bytes(5)), 'amount_minor' => 11600, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
            return DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $clientId, 'isp_router_id' => $routerId, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', random_bytes(32)), 'status' => $status, 'paid_until' => $status === 'active' ? $now->copy()->addDay() : $now->copy()->subDay(), 'created_at' => $now, 'updated_at' => $now]);
        };
        $ann = $client('Ann', '254700000011'); $ben = $client('Ben', '254700000012'); $cyd = $client('Cyd', '254700000013');
        $this->ids = ['reseller' => $reseller, 'a' => $a, 'b' => $b, 'ann' => $ann, 'ben' => $ben, 'cyd' => $cyd, 'annSession' => $session($ann, $a, 'active'), 'benSession' => $session($ben, $a, 'active'), 'benOld' => $session($ben, $a, 'revoked'), 'cydSession' => $session($cyd, $b, 'active')];
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_all_live_sessions_of_a_router_move_to_the_target_and_are_provisioned_there(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['from_router_id' => $this->ids['a'], 'to_router_id' => $this->ids['b'], 'all' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(2, $r->json('transferred'), 'the revoked session is skipped unless include_ended');
        $this->assertSame(2, $r->json('provisioned_on_target'));
        $this->assertSame('Estate B', $r->json('to_router.name'));
        $this->assertSame(2, (int)($r->json('outcomes.provisioned') ?? 0));
        $this->assertSame($this->ids['b'], (int)DB::table('client_sessions')->where('id', $this->ids['annSession'])->value('isp_router_id'));
        $this->assertSame($this->ids['b'], (int)DB::table('client_sessions')->where('id', $this->ids['benSession'])->value('isp_router_id'));
        $this->assertSame($this->ids['a'], (int)DB::table('client_sessions')->where('id', $this->ids['benOld'])->value('isp_router_id'));
        $this->assertSame($this->ids['b'], (int)DB::table('client_sessions')->where('id', $this->ids['cydSession'])->value('isp_router_id'));
        $names = array_map(static fn($row) => $row['name'], $this->gateway->rows('/ip/hotspot/user'));
        sort($names);
        $expected = [RouterUserCredentials::username($this->ids['annSession']), RouterUserCredentials::username($this->ids['benSession'])]; sort($expected);
        $this->assertSame($expected, $names, 'both moved sessions got hotspot users on the target');
        foreach ($this->gateway->rows('/ip/hotspot/user') as $row) { $this->assertSame('netbill:'.$this->ids['b'], $row['comment']); }
        $this->assertSame(1, DB::table('audit_events')->where('event', 'router.bulk_transfer')->count());
        $this->assertSame(2, (int)json_decode(DB::table('audit_events')->where('event', 'router.bulk_transfer')->value('metadata'), true)['sessions']);
    }

    public function test_selected_clients_move_regardless_of_source_and_ended_sessions_can_be_included(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => $this->ids['a'], 'client_ids' => [(string)$this->ids['cyd']]]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(1, $r->json('transferred'));
        $this->assertSame($this->ids['a'], (int)DB::table('client_sessions')->where('id', $this->ids['cydSession'])->value('isp_router_id'));

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['from_router_id' => $this->ids['a'], 'to_router_id' => $this->ids['b'], 'client_ids' => [$this->ids['ben']], 'include_ended' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(2, $r->json('transferred'), 'live + revoked session of Ben');
        $this->assertSame($this->ids['b'], (int)DB::table('client_sessions')->where('id', $this->ids['benOld'])->value('isp_router_id'));
    }

    public function test_validation_rejects_bad_selections_and_roles(): void
    {
        $r = $this->as($this->agentToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => $this->ids['b'], 'all' => true]);
        $this->assertSame(403, $r->status(), $r->content());
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => 9999, 'all' => true]);
        $this->assertSame(404, $r->status());
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => $this->ids['a'], 'from_router_id' => $this->ids['a'], 'all' => true]);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('different target', $r->json('message'));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => $this->ids['b']]);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('all to true', $r->json('message'));
        $other = DB::table('resellers')->insertGetId(['name' => 'Other', 'slug' => 'other', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $foreign = DB::table('isp_clients')->insertGetId(['reseller_id' => $other, 'name' => 'Foreign', 'phone' => '254700000099', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/routers/transfer', ['to_router_id' => $this->ids['b'], 'client_ids' => [$foreign]]);
        $this->assertSame(404, $r->status());
        $this->assertSame(0, count($this->gateway->commands()), 'nothing touched the router');
    }

    public function test_provisioner_reports_outcomes_on_the_new_primary_router(): void
    {
        $session = \App\Models\ClientSession::find($this->ids['annSession']);
        $this->assertSame('provisioned', app(RouterProvisioner::class)->syncSessionOnRouter($session, IspRouter::find($this->ids['b'])));
        $this->assertSame('updated', app(RouterProvisioner::class)->syncSessionOnRouter($session, IspRouter::find($this->ids['b'])), 'second pass is a no-op update with identical words');
    }
}
