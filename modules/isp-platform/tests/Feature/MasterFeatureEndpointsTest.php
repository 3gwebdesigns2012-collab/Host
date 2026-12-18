<?php

namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use App\Support\RecordCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * MASTER feature set — integration sweep. Every read endpoint behind the new admin and reseller
 * pages, every record set in the catalogue and the portal extensions must answer for an empty (or
 * minimally seeded) workspace: 200 for reads the actor may perform, 404/403 for records outside
 * the actor's scope, and never a 500. Write endpoints must at least validate (422) rather than
 * crash when called with an empty body.
 */
final class MasterFeatureEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private string $ownerToken = '';
    private string $clientToken = '';
    private int $reseller = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon', 'app.debug' => true]);
        PlatformSettings::flush();
        $now = now();
        $adminId = DB::table('users')->insertGetId(['name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'two_factor_enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        $this->adminToken = \App\Models\User::find($adminId)->createToken('admin')->plainTextToken;
        $this->reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $user = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $this->reseller, 'user_id' => $user, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($user)->createToken('owner')->plainTextToken;
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann', 'phone' => '254700000002', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->clientToken = 'client-token-'.$now->getTimestamp();
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'session_token_hash' => hash('sha256', $this->clientToken), 'status' => 'active', 'paid_until' => $now->copy()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
    }

/** The server's own message for a 5xx, so a failure in CI names the exception instead of just the number. */
    private static function describe(\Illuminate\Testing\TestResponse $response): string
    {
        $status = $response->getStatusCode();
        if ($status < 500) { return (string) $status; }
        $json = $response->json();
        $message = is_array($json) ? ($json['message'] ?? '') : '';
        $file = is_array($json) ? ($json['file'] ?? '') : '';
        return $status.' '.\Illuminate\Support\Str::limit((string) $message.' @ '.basename((string) $file).':'.(is_array($json) ? ($json['line'] ?? '') : ''), 220);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    /** @return array<int, string> */
    private static function routes(string $prefix): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, $prefix) || str_contains($uri, '{')) { continue; }
            $methods = array_map('strtoupper', $route->methods());
            if (in_array('GET', $methods, true)) { $methods = array_values(array_diff($methods, ['HEAD'])); }
            $out[] = implode(',', $methods).' /'.$uri;
        }
        return array_values(array_unique($out));
    }

    public function test_every_admin_read_endpoint_answers_without_a_server_error(): void
    {
        $this->as($this->adminToken);
        $failed = [];
        foreach (self::routes('api/admin/') as $entry) {
            [$method, $uri] = explode(' ', $entry, 2);
            if ($method !== 'GET') { continue; }
            $response = $this->getJson($uri);
            if ($response->getStatusCode() >= 500) { $failed[] = "$method $uri → ".self::describe($response); }
            elseif ($response->getStatusCode() === 403) { $failed[] = "$method $uri → 403 (main admin refused)"; }
        }
        $this->assertSame([], $failed, 'Admin GET endpoints returning 5xx');
    }

    public function test_every_admin_record_set_lists_and_exports(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // 300+ record sets in one loop would trip the per-minute list throttle
        $this->as($this->adminToken);
        $failed = [];
        foreach (array_keys(RecordCatalog::all()) as $n => $resource) {
            $response = $this->getJson('/api/admin/records/'.$resource);
            if ($response->getStatusCode() !== 200) { $failed[] = "$resource → ".self::describe($response); continue; }
            if ($n >= 8) { continue; } // the CSV export is throttled at 10/min per actor
            $csv = $this->get('/api/admin/records/'.$resource.'/export.csv');
            if ($csv->getStatusCode() !== 200) { $failed[] = "$resource export.csv → ".$csv->getStatusCode(); }
        }
        $this->assertSame([], $failed, 'Admin record sets failing');
        $this->assertGreaterThan(40, count(RecordCatalog::all()), 'the catalogue carries the master feature tables');
    }

    public function test_every_reseller_read_endpoint_answers_without_a_server_error(): void
    {
        $this->as($this->ownerToken);
        $failed = [];
        foreach (self::routes('api/reseller/') as $entry) {
            [$method, $uri] = explode(' ', $entry, 2);
            if ($method !== 'GET') { continue; }
            $response = $this->getJson($uri);
            if ($response->getStatusCode() >= 500) { $failed[] = "$method $uri → ".self::describe($response); }
            elseif ($response->getStatusCode() === 403) { $failed[] = "$method $uri → 403 (workspace owner refused)"; }
        }
        $this->assertSame([], $failed, 'Reseller GET endpoints returning 5xx');
    }

    public function test_the_realtime_map_counts_a_site_that_has_more_than_one_router(): void
    {
        $now = now();
        $site = DB::table('sales_points')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Stage', 'slug' => 'stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $client = (int) DB::table('isp_clients')->where('reseller_id', $this->reseller)->value('id');
        foreach (['10.8.0.11', '10.8.0.12'] as $i => $host) {
            $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $this->reseller, 'sales_point_id' => $site, 'name' => 'Router '.($i + 1), 'vendor' => 'mikrotik', 'host' => $host, 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'isp_router_id' => $router, 'session_token_hash' => hash('sha256', 'realtime-'.$i), 'status' => 'active', 'paid_until' => $now->copy()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
        }
        $response = $this->as($this->ownerToken)->getJson('/api/reseller/analytics/realtime');
        $this->assertSame(200, $response->getStatusCode(), self::describe($response));
        $response->assertJsonPath('sites.0.active_sessions', 2);
        $response->assertJsonPath('sites.0.routers.1.name', 'Router 2');
    }

    public function test_reseller_record_sets_are_scoped_to_the_workspace(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // 100+ record sets in one loop would trip the per-minute list throttle
        $this->as($this->ownerToken);
        $failed = [];
        foreach (array_keys(RecordCatalog::resellerResources()) as $n => $resource) {
            $response = $this->getJson('/api/reseller/records/'.$resource);
            if ($response->getStatusCode() !== 200) { $failed[] = "$resource → ".self::describe($response); continue; }
            if ($n >= 8) { continue; } // the CSV export is throttled at 10/min per actor
            $csv = $this->get('/api/reseller/records/'.$resource.'/export.csv');
            if ($csv->getStatusCode() !== 200) { $failed[] = "$resource export.csv → ".$csv->getStatusCode(); }
        }
        $this->assertSame([], $failed, 'Reseller record sets failing');
        // Platform-only tables (IP bans, tax rules, feature flags…) are not reachable from a reseller token.
        $platformOnly = array_diff(array_keys(RecordCatalog::all()), array_keys(RecordCatalog::resellerResources()));
        $this->assertNotEmpty($platformOnly);
        foreach (array_slice(array_values($platformOnly), 0, 12) as $resource) {
            $this->assertContains($this->getJson('/api/reseller/records/'.$resource)->status(), [403, 404], "reseller must not reach $resource");
        }
        $this->app['auth']->forgetGuards(); $this->flushHeaders();
        $this->assertSame(401, $this->getJson('/api/reseller/records/sites')->status());
    }

    public function test_write_endpoints_validate_instead_of_crashing_on_an_empty_body(): void
    {
        $checks = [['api/admin/', $this->adminToken], ['api/reseller/', $this->ownerToken]];
        $failed = [];
        foreach ($checks as [$prefix, $token]) {
            $this->as($token);
            foreach (self::routes($prefix) as $entry) {
                [$method, $uri] = explode(' ', $entry, 2);
                if ($method === 'GET' || $method === 'DELETE' || str_ends_with($uri, '/logout')) { continue; }
                $response = $this->json($method, '/'.$uri, []);
                if ($response->getStatusCode() >= 500) { $failed[] = "$method $uri → ".self::describe($response); }
            }
        }
        $this->assertSame([], $failed, 'Write endpoints returning 5xx on an empty body');
    }

    public function test_portal_extensions_answer_for_a_visitor_and_a_signed_in_customer(): void
    {
        $slug = 'kahawa-wifi';
        $failed = [];
        $this->flushHeaders();
        foreach (['packages', 'info', 'speed-tests', 'ab?subject=checkout&visitor=audit', 'page/help'] as $suffix) {
            $response = $this->getJson('/api/portal/'.$slug.'/'.$suffix);
            if ($response->getStatusCode() >= 500) { $failed[] = "GET portal/$slug/$suffix → ".self::describe($response); }
        }
        foreach ([['POST', '/api/cookie-consent', ['session_id' => 'audit', 'categories' => ['essential']]], ['POST', '/api/portal/'.$slug.'/speed-test', ['download_kbps' => 1000]], ['POST', '/api/portal/'.$slug.'/coupon', ['code' => 'NONE']], ['POST', '/api/portal/'.$slug.'/track', ['path' => '/connect']], ['POST', '/api/portal/'.$slug.'/guest-pass/redeem', ['code' => 'NONE', 'phone' => '254700000002']]] as [$method, $uri, $body]) {
            $response = $this->json($method, $uri, $body);
            if ($response->getStatusCode() >= 500) { $failed[] = "$method $uri → ".self::describe($response); }
        }
        foreach (['/api/public/status', '/api/public/kb', '/api/public/changelog'] as $uri) {
            $response = $this->getJson($uri);
            if ($response->getStatusCode() !== 200) { $failed[] = "GET $uri → ".self::describe($response); }
        }
        $this->assertSame(200, $this->postJson('/api/cookie-consent', ['session_id' => 'audit-2', 'categories' => ['essential']])->getStatusCode());

        $this->withToken($this->clientToken);
        foreach (['session', 'live', 'receipts', 'referral', 'notifications', 'tickets', 'data-export', 'networks'] as $suffix) {
            $response = $this->getJson('/api/portal/'.$suffix);
            if ($response->getStatusCode() >= 500) { $failed[] = "GET portal/$suffix (customer) → ".self::describe($response); }
        }
        $response = $this->patchJson('/api/portal/marketing', ['marketing_opt_in' => true]);
        if ($response->getStatusCode() >= 500) { $failed[] = 'PATCH portal/marketing → '.self::describe($response); }
        $this->assertSame([], $failed, 'Portal endpoints failing');
    }
}
