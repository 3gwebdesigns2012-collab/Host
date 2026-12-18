<?php
namespace Tests\Feature;

use App\Models\IspRouter;
use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Routeros\RouterUserCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

final class RouterProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $router;
    private FakeRouterGatewayFactory $factory;
    /** @var array<string,int|string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->router = new FakeRouterGateway();
        $this->factory = new FakeRouterGatewayFactory($this->router);
        $this->app->instance(RouterGatewayFactory::class, $this->factory);
        $this->ids = $this->seedNetwork();
    }

    /** @return array<string,int|string> */
    private function seedNetwork(): array
    {
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Test ISP', 'slug' => 'test-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000001', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Hourly 5M', 'speed_mbps' => 5, 'price_minor' => 2000, 'currency' => 'KES', 'validity_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa', 'reference' => 'MP-TEST0001', 'amount_minor' => 2000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'health' => 'online', 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $token = Str::random(64);
        $session = DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', $token), 'status' => 'active', 'paid_until' => $now->copy()->addMinutes(50), 'created_at' => $now, 'updated_at' => $now]);
        return ['reseller' => $reseller, 'client' => $client, 'package' => $package, 'payment' => $payment, 'router' => $router, 'session' => $session, 'token' => $token];
    }

    private function provisioner(): RouterProvisioner { return $this->app->make(RouterProvisioner::class); }
    private function expectedPassword(): string { return RouterUserCredentials::password((int)$this->ids['session'], hash('sha256', (string)$this->ids['token'])); }

    public function test_router_credentials_are_deterministic_and_bound_to_the_session_token(): void
    {
        $one = RouterUserCredentials::forSession((object)['id' => 7, 'session_token_hash' => str_repeat('a', 64)]);
        $two = RouterUserCredentials::forSession((object)['id' => 7, 'session_token_hash' => str_repeat('a', 64)]);
        self::assertSame($one, $two);
        self::assertSame('nb-s7', $one['username']);
        self::assertSame(20, strlen($one['password']));
        self::assertNotSame($one['password'], RouterUserCredentials::password(7, str_repeat('b', 64)), 'rotating the platform token must change the router password');
        self::assertSame('5M/5M', RouterUserCredentials::rateLimit(5));
        self::assertSame('02:00:00', RouterUserCredentials::uptime(new \DateTimeImmutable('+2 hours'), new \DateTimeImmutable()));
        self::assertSame('1d01:30:00', RouterUserCredentials::uptime(new \DateTimeImmutable('+25 hours +30 minutes'), new \DateTimeImmutable()));
        self::assertSame('00:00:01', RouterUserCredentials::uptime(new \DateTimeImmutable('-5 minutes'), new \DateTimeImmutable()), 'never a zero uptime');
    }

    public function test_a_paid_session_becomes_a_hotspot_user_with_package_profile_and_uptime_limit(): void
    {
        self::assertSame('provisioned', $this->provisioner()->syncSession((int)$this->ids['session']));
        $users = $this->router->rows('/ip/hotspot/user');
        self::assertCount(1, $users);
        self::assertSame(RouterUserCredentials::username((int)$this->ids['session']), $users[0]['name']);
        self::assertSame($this->expectedPassword(), $users[0]['password']);
        self::assertSame('netbill:'.$this->ids['router'], $users[0]['comment']);
        self::assertSame('nb-pkg-'.$this->ids['package'], $users[0]['profile']);
        self::assertMatchesRegularExpression('/^00:(49|50):[0-5]\d$/', $users[0]['limit-uptime']);
        $profiles = $this->router->rows('/ip/hotspot/user/profile');
        self::assertCount(1, $profiles);
        self::assertSame('5M/5M', $profiles[0]['rate-limit']);
        self::assertSame((int)$this->ids['router'], (int)DB::table('client_sessions')->where('id', $this->ids['session'])->value('isp_router_id'));
        self::assertTrue(DB::table('audit_events')->where('event', 'router.session_provisioned')->where('subject_id', (string)$this->ids['session'])->exists());

        self::assertSame('updated', $this->provisioner()->syncSession((int)$this->ids['session']), 'a second pass updates instead of duplicating');
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        self::assertSame([], $this->router->rows('/ppp/secret'), 'PPPoE secrets are only managed when the router opts in');
    }

    public function test_pppoe_opt_in_also_creates_a_ppp_secret_and_profile(): void
    {
        $this->factory->servicesByRouter[(int)$this->ids['router']] = ['hotspot', 'pppoe'];
        self::assertSame('provisioned', $this->provisioner()->syncSession((int)$this->ids['session']));
        $secrets = $this->router->rows('/ppp/secret');
        self::assertCount(1, $secrets);
        self::assertSame('pppoe', $secrets[0]['service']);
        self::assertSame('nb-pkg-'.$this->ids['package'], $secrets[0]['profile']);
        self::assertSame('5M/5M', $this->router->rows('/ppp/profile')[0]['rate-limit']);
    }

    public function test_revoked_expired_or_suspended_sessions_lose_their_router_account(): void
    {
        $provisioner = $this->provisioner();
        self::assertSame('provisioned', $provisioner->syncSession((int)$this->ids['session']));

        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['paid_until' => now()->subMinute()]);
        self::assertSame('removed', $provisioner->syncSession((int)$this->ids['session']));
        self::assertSame([], $this->router->rows('/ip/hotspot/user'));
        self::assertTrue(DB::table('audit_events')->where('event', 'router.session_revoked')->exists());
        self::assertSame('absent', $provisioner->syncSession((int)$this->ids['session']));

        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['paid_until' => now()->addHour()]);
        self::assertSame('provisioned', $provisioner->syncSession((int)$this->ids['session']));
        DB::table('isp_clients')->where('id', $this->ids['client'])->update(['status' => 'suspended']);
        self::assertSame('removed', $provisioner->syncSession((int)$this->ids['session']));
    }

    public function test_a_rewritten_allowance_starts_the_uptime_counter_again(): void
    {
        self::assertSame('provisioned', $this->provisioner()->syncSession((int)$this->ids['session']));
        $this->router->tables['/ip/hotspot/user'][0]['uptime'] = '00:40:00';
        $before = $this->router->rows('/ip/hotspot/user')[0]['limit-uptime'];

        // An extension: the allowance grows on the router and the used uptime starts again, so none of it is swallowed.
        $result = \App\Services\Extension\SessionLifecycleService::extend((int)$this->ids['reseller'], (int)$this->ids['session'], 120, 'test');
        self::assertTrue($result['ok']);
        $user = $this->router->rows('/ip/hotspot/user')[0];
        self::assertNotSame($before, $user['limit-uptime']);
        self::assertSame('0s', $user['uptime']);
        self::assertContains('/ip/hotspot/user/reset-counters', $this->router->commands());
    }

    public function test_an_ended_session_drops_what_is_still_connected_on_hotspot_and_pppoe(): void
    {
        $this->factory->servicesByRouter[(int)$this->ids['router']] = ['hotspot', 'pppoe'];
        $provisioner = $this->provisioner();
        self::assertSame('provisioned', $provisioner->syncSession((int)$this->ids['session']));
        $name = RouterUserCredentials::username((int)$this->ids['session']);
        $this->router->seed('/ip/hotspot/active', [['user' => $name, 'mac-address' => 'AA:BB:CC:DD:EE:FF']]);
        $this->router->seed('/ppp/active', [['name' => $name, 'caller-id' => 'AA:BB:CC:DD:EE:FF']]);

        // Removing a user or a secret does not end a live session, so the platform has to end it.
        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['paid_until' => now()->subMinute()]);
        self::assertSame('removed', $provisioner->syncSession((int)$this->ids['session']));
        self::assertSame([], $this->router->rows('/ip/hotspot/user'));
        self::assertSame([], $this->router->rows('/ppp/secret'));
        self::assertSame([], $this->router->rows('/ip/hotspot/active'), 'the live hotspot session ends with the account');
        self::assertSame([], $this->router->rows('/ppp/active'), 'the live PPPoE session ends with the account');
    }

    public function test_a_changed_package_speed_reaches_the_router_profile(): void
    {
        $this->provisioner()->syncSession((int)$this->ids['session']);
        self::assertSame('5M/5M', $this->router->rows('/ip/hotspot/user/profile')[0]['rate-limit']);
        DB::table('internet_packages')->where('id', $this->ids['package'])->update(['speed_mbps' => 10]);
        self::assertSame('updated', $this->provisioner()->syncSession((int)$this->ids['session']));
        self::assertSame('10M/10M', $this->router->rows('/ip/hotspot/user/profile')[0]['rate-limit']);
    }

    public function test_a_package_linked_to_a_shaping_profile_gives_its_customers_that_profile(): void
    {
        $profile = DB::table('shaping_profiles')->insertGetId(['reseller_id' => $this->ids['reseller'], 'name' => '10M-down-2M-up', 'kind' => 'hotspot_profile', 'download_kbps' => 10000, 'upload_kbps' => 2000, 'burst_download_kbps' => 20000, 'burst_upload_kbps' => 4000, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('internet_packages')->where('id', $this->ids['package'])->update(['shaping_profile_id' => $profile]);

        self::assertSame('provisioned', $this->provisioner()->syncSession((int)$this->ids['session']));
        self::assertSame('rva-10M-down-2M-up', $this->router->rows('/ip/hotspot/user')[0]['profile']);
        $profiles = $this->router->rows('/ip/hotspot/user/profile');
        self::assertCount(1, $profiles);
        self::assertSame('10000k/2000k 20000k/4000k 20000k/4000k 8/8', $profiles[0]['rate-limit'], 'kilobits stay kilobits');

        // A profile of another kind is ignored: a hotspot customer never gets a PPPoE profile.
        DB::table('shaping_profiles')->where('id', $profile)->update(['kind' => 'pppoe_profile']);
        self::assertSame('updated', $this->provisioner()->syncSession((int)$this->ids['session']));
        self::assertSame('nb-pkg-'.$this->ids['package'], $this->router->rows('/ip/hotspot/user')[0]['profile']);
    }

    public function test_sync_profiles_pushes_kilobits_to_the_table_of_each_profile_kind(): void
    {
        $now = now();
        DB::table('shaping_profiles')->insert([
            ['reseller_id' => $this->ids['reseller'], 'name' => 'Home 10M', 'kind' => 'hotspot_profile', 'download_kbps' => 10000, 'upload_kbps' => 2000, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['reseller_id' => $this->ids['reseller'], 'name' => 'PPPoE 5M', 'kind' => 'pppoe_profile', 'download_kbps' => 5000, 'upload_kbps' => 5000, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['reseller_id' => $this->ids['reseller'], 'name' => 'Queue', 'kind' => 'simple', 'download_kbps' => 1000, 'upload_kbps' => 1000, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'profiles@test-isp.test', 'phone' => '+254700000003', 'role' => 'reseller', 'password' => \Illuminate\Support\Facades\Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $this->ids['reseller'], 'user_id' => $userId, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $token = \App\Models\User::find($userId)->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/reseller/routers/'.$this->ids['router'].'/sync-profiles')
            ->assertStatus(200)->assertJson(['status' => 'done', 'message' => '2 profiles pushed, 1 skipped']);

        $hotspot = $this->router->rows('/ip/hotspot/user/profile');
        self::assertCount(1, $hotspot);
        self::assertSame('rva-Home 10M', $hotspot[0]['name']);
        self::assertSame('10000k/2000k', $hotspot[0]['rate-limit']);
        $ppp = $this->router->rows('/ppp/profile');
        self::assertCount(1, $ppp);
        self::assertSame('rva-PPPoE 5M', $ppp[0]['name']);
        self::assertSame('5000k/5000k', $ppp[0]['rate-limit']);
        self::assertSame([], $this->router->rows('/queue/simple'), 'a simple queue needs a target address');
    }

    public function test_router_sync_creates_missing_accounts_and_deletes_only_stale_remitova_users(): void
    {
        $this->router->seed('/ip/hotspot/user', [
            ['name' => 'nb-s999', 'comment' => 'netbill:'.$this->ids['router'], 'profile' => 'default'],
            ['name' => 'reception', 'comment' => 'staff'],
        ]);
        $router = IspRouter::query()->findOrFail((int)$this->ids['router']);
        $summary = $this->provisioner()->syncRouter($router);
        self::assertSame(1, $summary['provisioned']);
        self::assertSame(1, $summary['removed']);
        self::assertSame([], $summary['errors']);
        $names = array_column($this->router->rows('/ip/hotspot/user'), 'name'); sort($names);
        self::assertSame(['nb-s'.$this->ids['session'], 'reception'], $names);

        $again = $this->provisioner()->syncRouter($router);
        self::assertSame(0, $again['provisioned']);
        self::assertSame(1, $again['kept']);
        self::assertSame(0, $again['removed']);
    }

    public function test_unconfigured_offline_or_disconnected_routers_report_without_throwing(): void
    {
        DB::table('isp_routers')->where('id', $this->ids['router'])->update(['credentials_encrypted' => null]);
        self::assertSame('unreachable', (new RouterProvisioner(new RouterGatewayFactory()))->syncSession((int)$this->ids['session']));
        self::assertTrue(DB::table('audit_events')->where('event', 'router.provision_failed')->where('metadata', 'like', '%not configured%')->exists());

        // A router without a heartbeat agent is marked offline although it answers the API: the push is still attempted.
        DB::table('isp_routers')->where('id', $this->ids['router'])->update(['credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'], JSON_THROW_ON_ERROR)), 'health' => 'offline']);
        self::assertSame('provisioned', $this->provisioner()->syncSession((int)$this->ids['session']));
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));

        $this->router->calls = [];
        DB::table('isp_routers')->where('id', $this->ids['router'])->update(['health' => 'online', 'enabled' => false]);
        self::assertSame('no_router', $this->provisioner()->syncSession((int)$this->ids['session']));
        self::assertSame([], $this->router->calls, 'nothing is sent to a router that cannot be used');

        DB::table('isp_routers')->where('id', $this->ids['router'])->update(['enabled' => true]);
        $this->router->unreachable = true;
        $provisioner = $this->provisioner();
        self::assertSame('unreachable', $provisioner->syncSession((int)$this->ids['session']));
        $calls = count($this->router->calls);
        self::assertSame('router_unreachable_skipped', $provisioner->syncSession((int)$this->ids['session']), 'a dead router is not retried for every session in the same run');
        self::assertSame($calls, count($this->router->calls));
        $this->router->unreachable = false;
        $this->router->unsupported = ['/ip/hotspot/user'];
        self::assertSame('unreachable', $this->provisioner()->syncSession((int)$this->ids['session']), 'a trap (e.g. no hotspot package) is reported, not thrown');
    }

    public function test_reconcile_revokes_expired_sessions_and_removes_their_router_accounts(): void
    {
        $this->provisioner()->syncSession((int)$this->ids['session']);
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['paid_until' => now()->subMinute()]);

        self::assertSame(0, Artisan::call('platform:reconcile'));
        self::assertSame([], $this->router->rows('/ip/hotspot/user'));
        self::assertSame('revoked', DB::table('client_sessions')->where('id', $this->ids['session'])->value('status'));
        self::assertStringContainsString('router_accounts_removed: 1', Artisan::output());
    }

    public function test_router_sync_command_reports_counts_and_exits_cleanly(): void
    {
        $this->artisan('router:sync')->assertExitCode(0);
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        $this->router->unreachable = true;
        $this->artisan('router:sync')->assertExitCode(1);
    }

    public function test_portal_router_login_returns_derived_credentials_and_provisions_on_demand(): void
    {
        $token = (string)$this->ids['token'];
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/portal/router-login')
            ->assertStatus(200)
            ->assertJson(['username' => RouterUserCredentials::username((int)$this->ids['session']), 'password' => $this->expectedPassword(), 'login_url' => 'http://10.0.0.1/login', 'method' => 'http-pap', 'provisioned' => true]);
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));

        $this->withHeader('Authorization', 'Bearer '.Str::random(64))->postJson('/api/portal/router-login')->assertStatus(401);
        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['status' => 'pending']);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/portal/router-login')->assertStatus(409);

        DB::table('isp_routers')->where('id', $this->ids['router'])->update(['enabled' => false]);
        DB::table('client_sessions')->where('id', $this->ids['session'])->update(['status' => 'active']);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/portal/router-login')->assertStatus(404);
    }

    public function test_voucher_redemption_provisions_the_router_immediately(): void
    {
        $code = 'ABCDEFGHJKLMNP';
        DB::table('internet_vouchers')->insert(['reseller_id' => $this->ids['reseller'], 'internet_package_id' => $this->ids['package'], 'code_hash' => hash_hmac('sha256', $code, (string)config('app.key')), 'code_suffix' => substr($code, -4), 'status' => 'issued', 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->postJson('/api/portal/test-isp/redeem-voucher', ['code' => $code, 'phone' => '254700000001']);
        $response->assertStatus(201)->assertJson(['status' => 'active']);
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        $sessionId = (int)DB::table('client_sessions')->where('reseller_id', $this->ids['reseller'])->orderByDesc('id')->value('id');
        self::assertSame(RouterUserCredentials::username($sessionId), $this->router->rows('/ip/hotspot/user')[0]['name']);
    }

    public function test_suspending_a_client_removes_their_router_accounts(): void
    {
        $this->provisioner()->syncSession((int)$this->ids['session']);
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@test-isp.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => \Illuminate\Support\Facades\Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_members')->insert(['reseller_id' => $this->ids['reseller'], 'user_id' => $userId, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => now(), 'updated_at' => now()]);
        $token = \App\Models\User::find($userId)->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)->patchJson('/api/reseller/clients/'.$this->ids['client'].'/status', ['status' => 'suspended'])->assertStatus(200);
        self::assertSame([], $this->router->rows('/ip/hotspot/user'));
    }

    public function test_portal_pages_may_post_the_hotspot_login_to_the_router_but_other_pages_may_not(): void
    {
        $portal = (string)$this->get('/hotspot/preview/classic-blue')->assertOk()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("form-action 'self' http:;", $portal);
        $home = (string)$this->get('/')->assertOk()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("form-action 'self';", $home);
        self::assertStringNotContainsString("form-action 'self' http:", $home);
    }

    public function test_http_scheduler_runs_reconcile_and_router_sync_only_with_the_cron_token(): void
    {
        $secret = str_repeat('c', 40);
        config(['platform.cron_token' => $secret]);
        // The daily jobs are covered by the next test; mark them as done today so this one does not depend on the clock.
        foreach (['snapshots', 'backup'] as $job) {
            \Illuminate\Support\Facades\Cache::put('scheduler.daily.'.$job.'.'.now()->toDateString(), 1, 86400);
        }
        $this->postJson('/api/system/scheduler')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.str_repeat('x', 40))->postJson('/api/system/scheduler')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJson(['ran' => true, 'reconcile_exit' => 0, 'router_sync_exit' => 0]);
        self::assertContains('/ip/hotspot/user/print', $this->router->commands());
        self::assertCount(1, $this->router->rows('/ip/hotspot/user'));
        $this->getJson('/api/system/scheduler')->assertStatus(405);
        config(['platform.cron_token' => 'too-short']);
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(404);
    }

    public function test_the_http_scheduler_runs_the_daily_jobs_inside_their_window_and_only_once_a_day(): void
    {
        $secret = str_repeat('c', 40);
        config(['platform.cron_token' => $secret]);
        // Six calls in one test; the route allows five a minute (throttling itself is not what this test is about).
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $calls = [];
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->andReturnUsing(function (string $command, array $parameters = []) use (&$calls): int {
            $calls[] = $command;
            return 0;
        });

        // Outside every window (10:00): only the frequent work runs.
        $this->travelTo(now()->setTime(10, 0));
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJson(['ran' => true]);
        self::assertSame(['platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run'], $calls);

        // Snapshot window (02:30-03:00) and backup window (03:15-04:00): each job runs once a day, whatever the call rate.
        $calls = [];
        $this->travelTo(now()->setTime(2, 45));
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJson(['snapshots_exit' => 0]);
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJsonMissing(['snapshots_exit' => 0]);
        self::assertSame(['platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run', 'router:snapshots', 'platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run'], $calls, 'the second call in the window does not repeat the snapshot');

        $calls = [];
        $this->travelTo(now()->setTime(3, 20));
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJson(['backup_exit' => 0]);
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')->assertStatus(200)->assertJsonMissing(['backup_exit' => 0]);
        self::assertSame(['platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run', 'platform:backup', 'platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run'], $calls, 'the second call in the window does not repeat the backup');

        // On demand, outside every window: the token holder can ask for a dump or a snapshot right now.
        $calls = [];
        $this->travelTo(now()->setTime(10, 0));
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler?backup=1&snapshots=1')->assertStatus(200)->assertJson(['backup_exit' => 0, 'snapshots_exit' => 0]);
        self::assertSame(['platform:reconcile', 'router:sync', 'invoices:run', 'notifications:run', 'platform:backup', 'router:snapshots'], $calls);

        $this->travelBack();
    }

}
