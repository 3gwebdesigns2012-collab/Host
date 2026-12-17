<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Customer portal is hotspot-only again (13.04): /client/dashboard and /client/billing open only for a
 * device connected to a reseller's Wi-Fi/hotspot. The router's captive redirect lands on /connect/{slug},
 * the customer pays or redeems a voucher there, and the portal sends the device to the dashboard to view
 * the connection. Off-network visitors get the "connect to your network" panel instead of a public
 * dashboard, and the directory of customer networks is no longer published to the open Internet.
 */
final class CustomerPortalHotspotGateTest extends TestCase
{
    use RefreshDatabase;

    private const MAC = '00:0C:29:A1:B2:C3';

    private int $reseller;
    private int $point;
    private int $router;
    private int $client;

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $this->reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->point = DB::table('sales_points')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'address' => 'Kahawa, Nairobi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sales_points')->insert(['reseller_id' => $this->reseller, 'name' => 'Closed site', 'slug' => 'closed-site', 'address' => '', 'status' => 'inactive', 'created_at' => $now, 'updated_at' => $now]);
        $this->router = DB::table('isp_routers')->insertGetId(['reseller_id' => $this->reseller, 'sales_point_id' => $this->point, 'name' => 'Kahawa AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $this->client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann Wanjiru', 'phone' => '254700000001', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function test_a_visitor_off_the_network_gets_the_connect_panel_instead_of_a_dashboard(): void
    {
        foreach (['/client/dashboard', '/client/billing'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            self::assertStringContainsString('id="offNetworkPanel"', $html, "{$path}: the connect panel is the page");
            self::assertStringContainsString('connect to your network', $html, "{$path}: the panel names what is missing");
            self::assertStringContainsString('connected to your provider', $html, "{$path}: explains how to get in");
            self::assertStringNotContainsString('networkPicker', $html, "{$path}: no public directory of customer networks");
            self::assertStringNotContainsString('/api/portal/networks', $html, "{$path}: no public directory of customer networks");
        }
    }

    public function test_a_device_on_a_network_opens_the_client_dashboard(): void
    {
        foreach (['/client/dashboard', '/client/billing'] as $path) {
            $html = (string) $this->withCookie('netbill_hotspot', 'kahawa-stage')->get($path)->assertOk()->getContent();
            self::assertStringNotContainsString('id="offNetworkPanel"', $html, "{$path}: on-network");
            self::assertStringContainsString('data-portal="/connect/kahawa-stage"', $html, "{$path}: the network's captive portal is the way in");
        }
        self::assertStringContainsString('session-pending', (string) $this->withCookie('netbill_hotspot', 'kahawa-stage')->get('/client/dashboard')->assertOk()->getContent(), 'signed-in panels stay hidden until the session check runs');
    }

    public function test_a_cookie_for_an_unknown_or_inactive_network_stays_off_network(): void
    {
        foreach (['closed-site', 'no-such-network', 'not a slug'] as $slug) {
            $html = (string) $this->withCookie('netbill_hotspot', $slug)->get('/client/dashboard')->assertOk()->getContent();
            self::assertStringContainsString('id="offNetworkPanel"', $html, $slug);
        }
    }

    public function test_the_captive_portal_remembers_the_network_a_hotspot_arrival_belongs_to(): void
    {
        // Router hotspot servlet hand-off: MAC + IP of the device's hotspot lease.
        $query = '?login=http%3A%2F%2F10.5.50.1%2Flogin&dst=&mac='.urlencode(self::MAC).'&ip=10.5.50.7';
        $this->get('/connect/kahawa-stage'.$query)->assertOk()->assertCookie('netbill_hotspot');
        // Someone typing the portal link from the open Internet is not on the hotspot: nothing is remembered.
        $this->get('/connect/kahawa-stage')->assertOk()->assertCookieMissing('netbill_hotspot');
    }

    public function test_a_live_hotspot_session_opens_the_dashboard_and_remembers_the_network(): void
    {
        $now = now();
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $this->client, 'isp_router_id' => $this->router, 'session_token_hash' => hash('sha256', 'hotspot-gate-token'), 'mac_address' => self::MAC, 'ip_address' => '127.0.0.1', 'status' => 'active', 'paid_until' => $now->copy()->addHour(), 'created_at' => $now, 'updated_at' => $now]);

        $html = (string) $this->get('/client/dashboard')->assertOk()->assertCookie('netbill_hotspot')->getContent();
        self::assertStringContainsString('data-portal="/connect/kahawa-stage"', $html, 'the session proves the device is on the network');
        self::assertStringNotContainsString('id="offNetworkPanel"', $html);
    }

    public function test_the_networks_directory_answers_only_a_device_on_a_customer_network(): void
    {
        $this->getJson('/api/portal/networks')->assertForbidden();

        $r = $this->withCredentials()->withCookie('netbill_hotspot', 'kahawa-stage')->getJson('/api/portal/networks');
        $r->assertOk();
        $names = array_column($r->json('networks'), 'name');
        self::assertSame(['Kahawa Stage'], $names, 'active networks of active and trial resellers only');
        $kahawa = collect($r->json('networks'))->firstWhere('slug', 'kahawa-stage');
        self::assertSame('Kahawa WiFi', $kahawa['reseller']);
        self::assertSame('Kahawa, Nairobi', $kahawa['address']);
    }
}
