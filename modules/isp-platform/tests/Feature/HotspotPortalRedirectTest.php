<?php
namespace Tests\Feature;

use App\Models\IspRouter;
use App\Services\Routeros\HotspotPortalRedirect;
use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

/**
 * Hotspot flow: a device that joins the Wi-Fi is sent to the reseller's own package page (captive-portal redirect
 * installed on the MikroTik), and when its bundle ends the hotspot logs it out and the same page comes back.
 */
final class HotspotPortalRedirectTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $router;
    /** @var array<string,int|string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://127.0.0.1:8000']); // IP literal: the walled-garden address entries need no DNS
        $this->app['url']->forceRootUrl('http://127.0.0.1:8000');
        $this->router = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->router));
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $point = DB::table('sales_points')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'sales_point_id' => $point, 'name' => 'Kahawa AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'point' => $point, 'router' => $router];
        // The router runs one hotspot server on its default profile, serving the stock login page with CHAP only.
        $this->router->seed('/ip/hotspot', [['name' => 'hotspot1', 'interface' => 'wlan1', 'profile' => 'hsprof1', 'disabled' => 'false']]);
        $this->router->seed('/ip/hotspot/profile', [['name' => 'hsprof1', 'hotspot-address' => '10.5.50.1', 'html-directory' => 'hotspot', 'login-by' => 'http-chap']]);
        $this->router->seed('/ip/hotspot/walled-garden', [['action' => 'accept', 'dst-host' => 'old.example', 'comment' => 'netbill captive portal'], ['action' => 'accept', 'dst-host' => 'weather', 'comment' => '']]);
        $this->router->seed('/ip/hotspot/walled-garden/ip', [['action' => 'accept', 'dst-address' => '203.0.113.9', 'dst-port' => '443', 'comment' => 'netbill captive portal']]);
    }

    private function provisioner(): RouterProvisioner { return $this->app->make(RouterProvisioner::class); }

    public function test_redirect_pages_send_guests_to_the_reseller_package_page_with_the_router_login_link(): void
    {
        $files = HotspotPortalRedirect::files('https://netbill.example/connect/kahawa-stage');
        self::assertSame(array_map(static fn (string $p): string => $p.'.html', HotspotPortalRedirect::PAGES), array_keys($files));
        $login = $files['login.html'];
        self::assertStringContainsString('<meta http-equiv="refresh" content="0; url=https://netbill.example/connect/kahawa-stage?login=$(link-login-only-esc)&amp;dst=$(link-orig-esc)&amp;mac=$(mac-esc)&amp;ip=$(ip)">', $login);
        self::assertStringContainsString('location.replace("https://netbill.example/connect/kahawa-stage?login=$(link-login-only-esc)&dst=$(link-orig-esc)&mac=$(mac-esc)&ip=$(ip)")', $login, 'the script URL must stay raw (entities are not decoded inside <script>)');
        self::assertStringContainsString('ended=1', $files['logout.html'], 'the logout page tells the portal the bundle ended');
        self::assertStringContainsString('connected=1', $files['alogin.html']);
        foreach ($files as $name => $html) { self::assertStringContainsString('<meta http-equiv="refresh"', $html, $name); self::assertStringContainsString('connect/kahawa-stage', $html, $name); }
    }

    public function test_walled_garden_opens_the_portal_host_by_name_and_by_address_plus_dns(): void
    {
        $garden = HotspotPortalRedirect::walledGarden('http://127.0.0.1:8080/connect/kahawa-stage');
        self::assertSame(['127.0.0.1'], $garden['http']);
        self::assertContains(['dst-address' => '127.0.0.1', 'dst-port' => '443'], $garden['ip']);
        self::assertContains(['dst-address' => '127.0.0.1', 'dst-port' => '80'], $garden['ip']);
        self::assertContains(['protocol' => 'udp', 'dst-port' => '53'], $garden['ip']);
        self::assertContains(['protocol' => 'tcp', 'dst-port' => '53'], $garden['ip']);
    }

    public function test_router_sync_installs_the_redirect_pages_profile_and_walled_garden_then_keeps_them(): void
    {
        $summary = $this->provisioner()->syncRouter(IspRouter::find($this->ids['router']));
        self::assertSame('installed', $summary['portal_redirect']);
        self::assertSame(url('/connect/kahawa-stage'), $summary['portal_url']);

        $files = array_column($this->router->rows('/file'), 'name');
        self::assertSame(array_map(static fn (string $p): string => HotspotPortalRedirect::DIRECTORY.'/'.$p.'.html', HotspotPortalRedirect::PAGES), $files);
        $login = collect($this->router->rows('/file'))->firstWhere('name', HotspotPortalRedirect::DIRECTORY.'/login.html');
        self::assertSame(HotspotPortalRedirect::files(url('/connect/kahawa-stage'))['login.html'], $login['contents']);

        $profile = $this->router->rows('/ip/hotspot/profile')[0];
        self::assertSame(HotspotPortalRedirect::DIRECTORY, $profile['html-directory']);
        self::assertSame('http-chap,http-pap', $profile['login-by'], 'the portal logs devices in with HTTP-PAP');

        $http = array_column($this->router->rows('/ip/hotspot/walled-garden'), 'dst-host');
        self::assertContains(parse_url(url('/'), PHP_URL_HOST), $http);
        self::assertNotContains('old.example', $http, 'stale RemitOva host entries are replaced');
        self::assertContains('weather', $http, "other people's walled-garden entries are untouched");
        $ip = $this->router->rows('/ip/hotspot/walled-garden/ip');
        self::assertSame([], array_values(array_filter($ip, static fn (array $r): bool => ($r['dst-address'] ?? '') === '203.0.113.9')), 'stale address entries go');
        self::assertCount(4, $ip);

        $stored = json_decode((string)DB::table('isp_routers')->where('id', $this->ids['router'])->value('portal_redirect'), true);
        self::assertSame('installed', $stored['status']);
        self::assertSame(url('/connect/kahawa-stage'), $stored['url']);
        $this->assertDatabaseHas('audit_events', ['event' => 'router.portal_redirect_installed', 'reseller_id' => $this->ids['reseller']]);

        // Second pass: everything already in place, nothing rewritten, no second audit row.
        $this->router->calls = [];
        $again = $this->provisioner()->syncRouter(IspRouter::find($this->ids['router']));
        self::assertSame('kept', $again['portal_redirect']);
        self::assertSame([], array_values(array_filter($this->router->commands(), static fn (string $c): bool => ! str_ends_with($c, '/print'))), 'a kept redirect writes nothing');
        $this->assertSame(1, DB::table('audit_events')->where('event', 'router.portal_redirect_installed')->count());

        // The scheduler command reports the redirect next to the user counts.
        self::assertSame(0, Artisan::call('router:sync'));
        self::assertStringContainsString('portal redirect kept ('.url('/connect/kahawa-stage').')', Artisan::output());
    }

    public function test_older_routeros_gets_a_note_instead_of_a_failed_sync(): void
    {
        $this->router->unsupported = ['/file'];
        $summary = $this->provisioner()->syncRouter(IspRouter::find($this->ids['router']));
        self::assertStringStartsWith('unsupported', (string)$summary['portal_redirect']);
        self::assertSame(['portal redirect '.$summary['portal_redirect']], $summary['errors']);
        $stored = json_decode((string)DB::table('isp_routers')->where('id', $this->ids['router'])->value('portal_redirect'), true);
        self::assertStringStartsWith('unsupported', $stored['status']);
    }

    public function test_router_without_a_sales_point_reports_that_instead_of_a_portal(): void
    {
        DB::table('sales_points')->where('id', $this->ids['point'])->update(['status' => 'inactive']);
        $summary = $this->provisioner()->syncRouter(IspRouter::find($this->ids['router']));
        self::assertSame('no sales point', $summary['portal_redirect']);
        self::assertNull($summary['portal_url']);
        self::assertSame([], $this->router->rows('/file'));
    }
}
