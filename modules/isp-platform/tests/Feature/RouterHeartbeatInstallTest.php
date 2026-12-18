<?php
namespace Tests\Feature;

use App\Services\Routeros\RouterGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

/** The console's one-click install of the heartbeat agent: the server pushes the script and its scheduler entry to the router. */
final class RouterHeartbeatInstallTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $router;
    private int $routerId = 0;
    private int $reseller = 0;
    private string $ownerToken = '';
    private string $agentToken = '';

    protected function setUp(): void
    {
        parent::setUp();
        // The route allows ten installs a minute; the limiter is not what these tests are about.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $now = now();
        $this->router = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->router));
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Test ISP', 'slug' => 'test-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@test-isp.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@test-isp.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $this->routerId = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'health' => 'offline', 'heartbeat_secret_encrypted' => Crypt::encryptString(str_repeat('h', 64)), 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_a_manager_installs_the_agent_with_one_click(): void
    {
        // An agent from an earlier install is replaced, not duplicated.
        $this->router->seed('/system/script', [['name' => 'netbill-heartbeat', 'source' => 'old']]);
        $this->router->seed('/system/scheduler', [['name' => 'netbill-heartbeat', 'interval' => '5m']]);

        $response = $this->as($this->ownerToken)->postJson('/api/reseller/routers/'.$this->routerId.'/heartbeat-agent');
        $this->assertSame(200, $response->status(), $response->content());
        $this->assertTrue($response->json('installed'));

        $scripts = $this->router->rows('/system/script');
        self::assertCount(1, $scripts, 'the old script was removed');
        self::assertSame('netbill-heartbeat', $scripts[0]['name']);
        self::assertSame('read,write,test', $scripts[0]['policy']);
        self::assertStringContainsString(':local token "'.str_repeat('h', 64).'"', $scripts[0]['source']);
        self::assertStringContainsString('/api/router-heartbeat/'.$this->routerId, $scripts[0]['source']);
        self::assertStringContainsString('/tool/fetch mode=https check-certificate=yes http-method=post', $scripts[0]['source']);

        $schedulers = $this->router->rows('/system/scheduler');
        self::assertCount(1, $schedulers, 'the old scheduler entry was removed');
        self::assertSame('1m', $schedulers[0]['interval']);
        self::assertSame('startup', $schedulers[0]['start-time']);
        self::assertSame('/system/script run netbill-heartbeat', $schedulers[0]['on-event']);

        self::assertSame(1, DB::table('audit_events')->where('event', 'router.heartbeat_agent_installed')->count());
    }

    public function test_only_a_manager_can_install_and_an_unknown_router_is_not_found(): void
    {
        $this->as($this->agentToken)->postJson('/api/reseller/routers/'.$this->routerId.'/heartbeat-agent')->assertStatus(403);
        $this->as($this->ownerToken)->postJson('/api/reseller/routers/999999/heartbeat-agent')->assertStatus(404);
        self::assertSame([], $this->router->rows('/system/script'));
    }

    public function test_an_unreachable_router_is_reported_as_a_gateway_error(): void
    {
        $this->router->unreachable = true;
        $this->as($this->ownerToken)->postJson('/api/reseller/routers/'.$this->routerId.'/heartbeat-agent')->assertStatus(502);
    }

    public function test_a_router_that_refuses_the_script_is_reported_as_a_validation_error(): void
    {
        $this->router->unsupported = ['/system/script'];
        $this->as($this->ownerToken)->postJson('/api/reseller/routers/'.$this->routerId.'/heartbeat-agent')->assertStatus(422);
        self::assertSame([], $this->router->rows('/system/scheduler'), 'nothing is scheduled when the script could not be created');
    }
}
