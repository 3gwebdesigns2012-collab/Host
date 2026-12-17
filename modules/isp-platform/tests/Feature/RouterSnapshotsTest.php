<?php

namespace Tests\Feature;

use App\Services\Routeros\RouterGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

/** Router configuration snapshots: capture, hash-based change detection, retention, diff, download, nightly sweep (8.07). */
final class RouterSnapshotsTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $gateway;
    private string $ownerToken = '';
    private string $agentToken = '';
    private int $reseller = 0;
    private int $router = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->gateway = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->gateway));
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $this->router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function exportText(string $secretPassword = 'plain-secret', int $users = 2): string
    {
        $users_script = '';
        for ($i = 1; $i <= $users; $i++) { $users_script .= "/ip/hotspot/user add name=nb-s{$i} password=user-pass-{$i} profile=nb-pkg-1 comment=netbill:{$this->router}\n"; }
        return "# RouterOS 7.14 config\n/interface/vlan add name=vlan100 vlan-id=100\n/ip/address add address=10.0.0.1/24\n/ppp/secret add name=nb-s999 password={$secretPassword} profile=nb-pkg-2\n/ip/firewall/nat add chain=srcnat action=masquerade\n{$users_script}/radius add service=hotspot address=10.0.0.9\n";
    }

    public function test_capture_store_list_download_diff_and_retention(): void
    {
        $this->gateway->export = $this->exportText();
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertTrue($r->json('created'));
        $this->assertTrue($r->json('changed'));
        $first = $r->json('snapshot');
        $this->assertSame('manual', $first['trigger']);
        $this->assertSame(8, $first['lines'], 'non-empty export lines');
        $this->assertSame(1, $first['summary']['ppp/secret']);
        $this->assertSame(2, $first['summary']['ip/hotspot/user']);
        $this->assertSame(1, $first['summary']['radius']);
        $this->assertSame(64, strlen((string)DB::table('router_config_snapshots')->where('id', $first['id'])->value('content_hash')));
        $this->assertSame($this->router, $first['router_id']);
        $this->assertSame(1, DB::table('audit_events')->where('event', 'router.snapshot_captured')->count());
        $this->assertStringContainsString('hide-sensitive', json_encode($this->gateway->calls[0] ?? []), 'export asks the router to mask secrets');

        // Same configuration again → nothing new stored unless forced
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertFalse($r->json('created')); $this->assertFalse($r->json('changed'));
        $this->assertSame($first['id'], $r->json('snapshot.id'));
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots", ['force' => true]);
        $this->assertSame(201, $r->status()); $this->assertFalse($r->json('changed'), 'forced snapshot of identical content is flagged unchanged');

        // Configuration changed on the router
        $this->gateway->export = $this->exportText('another-secret', 3);
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(201, $r->status());
        $this->assertTrue($r->json('changed'));
        $third = $r->json('snapshot');
        $this->assertSame(3, $third['summary']['ip/hotspot/user']);

        $list = $this->as($this->ownerToken)->getJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(200, $list->status(), $list->content());
        $this->assertSame('Estate AP', $list->json('router.name'));
        $this->assertCount(3, $list->json('snapshots'));
        $this->assertSame($third['id'], $list->json('snapshots.0.id'), 'newest first');

        $diff = $this->as($this->ownerToken)->getJson("/api/reseller/routers/{$this->router}/snapshots/diff?from={$first['id']}&to={$third['id']}");
        $this->assertSame(200, $diff->status(), $diff->content());
        $this->assertEqualsCanonicalizing(['/ip/hotspot/user add name=nb-s3 password=user-pass-3 profile=nb-pkg-1 comment=netbill:'.$this->router, '/ppp/secret add name=nb-s999 password=another-secret profile=nb-pkg-2'], $diff->json('diff.added'), 'the new hotspot user and the changed secret line are added');
        $this->assertSame(['/ppp/secret add name=nb-s999 password=plain-secret profile=nb-pkg-2'], $diff->json('diff.removed'));
        $this->assertSame(7, $diff->json('diff.unchanged'));
        $this->assertFalse($diff->json('diff.truncated'));

        $download = $this->as($this->ownerToken)->get("/api/reseller/routers/{$this->router}/snapshots/{$third['id']}");
        $this->assertSame(200, $download->status());
        $this->assertSame('text/plain; charset=utf-8', $download->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="estate-ap-snapshot-'.$third['id'].'.rsc"', $download->headers->get('Content-Disposition'));
        $this->assertSame($this->gateway->export, $download->getContent());

        // Agents may capture and read but not delete; other tenants see nothing
        $this->as($this->agentToken)->getJson("/api/reseller/routers/{$this->router}/snapshots")->assertStatus(200);
        $this->as($this->agentToken)->postJson("/api/reseller/routers/{$this->router}/snapshots", ['force' => true])->assertStatus(201);
        $this->as($this->agentToken)->deleteJson("/api/reseller/routers/{$this->router}/snapshots/{$first['id']}")->assertStatus(403);
        $this->as($this->ownerToken)->deleteJson("/api/reseller/routers/{$this->router}/snapshots/{$first['id']}")->assertStatus(200);
        $this->as($this->ownerToken)->deleteJson("/api/reseller/routers/{$this->router}/snapshots/{$first['id']}")->assertStatus(404);
        $this->as($this->ownerToken)->getJson('/api/reseller/routers/9999/snapshots')->assertStatus(404);
        $this->as($this->ownerToken)->getJson("/api/reseller/routers/{$this->router}/snapshots/diff?from=1&to=99999")->assertStatus(404);
        $this->app['auth']->forgetGuards(); $this->flushHeaders()->withHeaders(['Accept' => 'application/json'])->getJson("/api/reseller/routers/{$this->router}/snapshots")->assertStatus(401);
    }

    public function test_retention_keeps_twenty_snapshots_per_router(): void
    {
        $service = app(\App\Services\Routeros\RouterSnapshotService::class);
        $router = DB::table('isp_routers')->where('id', $this->router)->first();
        for ($i = 1; $i <= 23; $i++) {
            $this->gateway->export = "# rev {$i}\n/ip/address add address=10.0.0.{$i}/24\n";
            $result = $service->capture($router, 'schedule');
            $this->assertTrue($result['created']);
        }
        $ids = DB::table('router_config_snapshots')->where('isp_router_id', $this->router)->orderBy('id')->pluck('id')->all();
        $this->assertCount(20, $ids);
        $oldest = DB::table('router_config_snapshots')->where('isp_router_id', $this->router)->orderBy('id')->first();
        $this->assertStringContainsString('# rev 4', (string)$oldest->content, 'snapshots 1-3 were pruned');
    }

    public function test_unreachable_router_and_missing_credentials_are_reported_cleanly(): void
    {
        $this->gateway->export = null;
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('export failed', $r->json('message'));
        $this->gateway->export = "   \n";
        $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots")->assertStatus(422)->assertJsonPath('message', 'The router returned an empty configuration export.');
        $this->gateway->export = $this->exportText();
        $this->gateway->unreachable = true;
        $r = $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots");
        $this->assertSame(502, $r->status());
        $this->assertStringContainsString('unreachable', $r->json('message'));
        $this->gateway->unreachable = false;
        DB::table('isp_routers')->where('id', $this->router)->update(['credentials_encrypted' => null]);
        $this->as($this->ownerToken)->postJson("/api/reseller/routers/{$this->router}/snapshots")->assertStatus(422)->assertJsonPath('message', 'Router API credentials are not configured.');
        $this->assertSame(0, DB::table('router_config_snapshots')->count());
    }

    public function test_nightly_sweep_stores_only_changed_configurations(): void
    {
        $now = now();
        DB::table('isp_routers')->insert(['reseller_id' => $this->reseller, 'name' => 'No creds', 'vendor' => 'mikrotik', 'host' => '10.0.0.5', 'api_port' => 8728, 'credentials_encrypted' => null, 'enabled' => true, 'health' => 'unknown', 'created_at' => $now, 'updated_at' => $now]);
        $this->gateway->export = $this->exportText();
        $exit = Artisan::call('router:snapshots');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('snapshots: 1 captured, 0 unchanged, 0 failed', Artisan::output());
        $this->assertSame(1, DB::table('router_config_snapshots')->count());
        $this->assertSame('schedule', DB::table('router_config_snapshots')->value('trigger'));
        $this->assertNull(DB::table('router_config_snapshots')->value('created_by'));

        Artisan::call('router:snapshots');
        $this->assertStringContainsString('0 captured, 1 unchanged, 0 failed', Artisan::output());
        $this->assertSame(1, DB::table('router_config_snapshots')->count(), 'an unchanged configuration is not stored twice');

        $this->gateway->export = $this->exportText('changed', 1);
        Artisan::call('router:snapshots');
        $this->assertStringContainsString('1 captured, 0 unchanged', Artisan::output());
        $this->assertSame(2, DB::table('router_config_snapshots')->count());

        $this->gateway->unreachable = true;
        Artisan::call('router:snapshots');
        $this->assertStringContainsString('1 failed', Artisan::output());
        $this->assertSame(2, DB::table('router_config_snapshots')->count());
    }
}
