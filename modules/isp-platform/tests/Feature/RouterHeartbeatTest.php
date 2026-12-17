<?php
namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use App\Support\RouterHeartbeatAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The router heartbeat. RouterOS scripting has no SHA-256, so the shipped agent authenticates with the router's
 * own secret as a bearer token and a random nonce; the signed JSON mode must keep working for agents that can sign.
 */
final class RouterHeartbeatTest extends TestCase
{
    use RefreshDatabase;

    private int $router = 0;
    private string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSettings::flush();
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Test ISP', 'slug' => 'test-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->secret = str_repeat('h', 64);
        $this->router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'health' => 'offline', 'heartbeat_secret_encrypted' => Crypt::encryptString($this->secret), 'created_at' => $now, 'updated_at' => $now]);
    }

    public function test_the_routeros_agent_brings_a_router_online_with_its_bearer_token(): void
    {
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online', 'cpu_percent' => 12, 'memory_percent' => 34.5], ['Authorization' => 'Bearer '.$this->secret, 'X-Router-Nonce' => '1498231'])
            ->assertStatus(200)->assertJson(['accepted' => true, 'router_enabled' => true]);

        $row = DB::table('isp_routers')->where('id', $this->router)->first();
        self::assertSame('online', $row->health);
        self::assertNotNull($row->heartbeat_at);
        // The agent posts form fields, so the stored values are the validated numeric strings.
        self::assertEquals(['cpu_percent' => 12, 'memory_percent' => 34.5], json_decode((string) $row->telemetry, true));
    }

    public function test_a_wrong_token_or_a_missing_nonce_is_refused(): void
    {
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'], ['Authorization' => 'Bearer '.str_repeat('x', 64), 'X-Router-Nonce' => '1'])->assertStatus(401);
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'], ['Authorization' => 'Bearer '.$this->secret])->assertStatus(401);
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'], ['Authorization' => 'Bearer '.$this->secret, 'X-Router-Nonce' => 'has spaces'])->assertStatus(401);
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'])->assertStatus(401);
        self::assertSame('offline', DB::table('isp_routers')->where('id', $this->router)->value('health'));
    }

    public function test_a_nonce_cannot_be_replayed(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->secret, 'X-Router-Nonce' => '77'];
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'], $headers)->assertStatus(200);
        $this->post('/api/router-heartbeat/'.$this->router, ['health' => 'online'], $headers)->assertStatus(409);
    }

    public function test_the_signed_mode_still_works_and_still_expires(): void
    {
        $body = json_encode(['health' => 'online', 'cpu_percent' => 5]);
        $ts = time();
        $this->call('POST', '/api/router-heartbeat/'.$this->router, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ROUTER_TIMESTAMP' => (string) $ts, 'HTTP_X_ROUTER_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, $this->secret)], $body)
            ->assertStatus(200)->assertJson(['accepted' => true]);

        $old = $ts - 600;
        $this->call('POST', '/api/router-heartbeat/'.$this->router, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ROUTER_TIMESTAMP' => (string) $old, 'HTTP_X_ROUTER_SIGNATURE' => hash_hmac('sha256', $old.'.'.$body, $this->secret)], $body)
            ->assertStatus(401);
    }

    public function test_the_agent_script_is_ready_to_paste_and_to_import(): void
    {
        PlatformSettings::put('brand', ['name' => 'Zuri Networks']);
        $script = RouterHeartbeatAgent::script(12, 'TOKEN', 'https://netbill.example/');
        self::assertStringContainsString('# Zuri Networks heartbeat agent', $script);
        self::assertStringContainsString(':local token "TOKEN"', $script);
        self::assertStringContainsString(':local url "https://netbill.example/api/router-heartbeat/12"', $script);
        self::assertStringContainsString('/tool/fetch mode=https check-certificate=yes http-method=post', $script);
        self::assertStringContainsString('http-header-field="Authorization: Bearer $token,X-Router-Nonce: $nonce"', $script);
        self::assertStringContainsString('http-data="$body" $url', $script);

        $import = RouterHeartbeatAgent::importFile(12, 'TOKEN', 'https://netbill.example');
        self::assertStringContainsString('/system/script add name=netbill-heartbeat policy=read,write,test source="', $import);
        self::assertStringContainsString('/system/scheduler add name=netbill-heartbeat interval=1m start-time=startup', $import);
        self::assertStringContainsString('comment="Zuri Networks heartbeat"', $import);
        self::assertStringContainsString('\\n:local token \\"TOKEN\\"', $import, 'the source is escaped for a RouterOS quoted string');
        self::assertSame(5, substr_count($import, "\n"), 'the import file is five lines; the script itself is one quoted word');
        $commands = RouterHeartbeatAgent::installCommands(12, 'TOKEN', 'https://netbill.example');
        self::assertSame('Zuri Networks heartbeat', $commands[1]['words']['comment']);
    }
}
