<?php

namespace Tests\Feature;

use App\Services\Routeros\RouterUserCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** FreeRADIUS rlm_rest bridge: authorize by derived router credentials, post-auth, standard accounting (8.06). */
final class RadiusBridgeTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'tok-ann-monthly';
    private int $session = 0;
    private int $expiredSession = 0;
    private int $reseller = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        config(['services.access_control_token' => 'bridge-secret']);
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Monthly 20M', 'speed_mbps' => 20, 'price_minor' => 250000, 'currency' => 'KES', 'validity_minutes' => 43200, 'data_cap_mb' => 10240, 'throttle_speed_mbps' => 2, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate BRAS', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'])), 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $make = static function (string $token, array $extra = []) use ($reseller, $ann, $package, $router, $now): int {
            $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $ann, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-'.bin2hex(random_bytes(5)), 'idempotency_key' => 'idem-'.bin2hex(random_bytes(6)), 'amount_minor' => 250000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
            return DB::table('client_sessions')->insertGetId($extra + ['reseller_id' => $reseller, 'isp_client_id' => $ann, 'isp_router_id' => $router, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', $token), 'status' => 'active', 'paid_until' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        };
        $this->session = $make(self::TOKEN);
        $this->expiredSession = $make('tok-expired', ['paid_until' => $now->copy()->subHour(), 'status' => 'expired']);
    }

    private function bridge(string $uri, array $body = [], ?string $token = 'bridge-secret')
    {
        return $this->withHeaders(array_filter(['Authorization' => $token === null ? null : 'Bearer '.$token, 'Accept' => 'application/json']))->postJson($uri, $body);
    }

    private function password(int $id): string
    {
        return RouterUserCredentials::password($id, (string)DB::table('client_sessions')->where('id', $id)->value('session_token_hash'));
    }

    public function test_the_sql_mirror_exports_paid_sessions_only_and_redirects_to_the_sales_point_portal(): void
    {
        $now = now();
        $active = DB::table('client_sessions')->where('id', $this->session)->first();
        $point = DB::table('sales_points')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_routers')->where('id', $active->isp_router_id)->update(['sales_point_id' => $point]);
        // A customer whose payment prompt is still open must not be accepted by FreeRADIUS for a renewable minute.
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $active->isp_client_id, 'isp_router_id' => $active->isp_router_id, 'billing_payment_id' => $active->billing_payment_id, 'session_token_hash' => hash('sha256', 'tok-pending'), 'status' => 'pending', 'paid_until' => $now->copy()->addHour(), 'created_at' => $now, 'updated_at' => $now]);

        $result = \App\Services\Platform\FeatureService::radiusSqlSync($this->reseller, true, false);

        self::assertSame(1, $result['sessions']);
        self::assertSame([RouterUserCredentials::username($this->session)], DB::table('radcheck')->pluck('username')->all());
        $redirect = DB::table('radreply')->where('username', RouterUserCredentials::username($this->session))->where('attribute', 'WISPr-Redirection-URL')->value('value');
        self::assertStringEndsWith('/connect/kahawa-stage', (string) $redirect);
    }

    public function test_authorize_accepts_the_derived_credentials_and_returns_radius_attributes(): void
    {
        $username = RouterUserCredentials::username($this->session);
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session), 'Calling-Station-Id' => 'AA:BB:CC:DD:EE:FF', 'NAS-IP-Address' => '10.0.0.1']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue($r->json('authorized'));
        $control = collect($r->json('control'))->pluck('value', 'name');
        $this->assertSame('Accept', $control['Auth-Type']);
        $reply = collect($r->json('reply'))->pluck('value', 'name');
        $this->assertSame('20M/20M', $reply['Mikrotik-Rate-Limit']);
        $this->assertSame(20000000, $reply['WISPR-Bandwidth-Max-Down']);
        $this->assertSame(10240 * 1048576, $reply['Mikrotik-Total-Limit']);
        $this->assertGreaterThan(29 * 86400, (int)$reply['Session-Timeout']);
        $this->assertSame('Welcome, Ann', $reply['Reply-Message']);

        // Lower-case gateway form and no Calling-Station-Id are also accepted
        $r = $this->bridge('/api/radius/authorize', ['username' => $username, 'password' => $this->password($this->session)]);
        $this->assertTrue($r->json('authorized'));
    }

    public function test_authorize_rejects_bad_password_unknown_user_and_expired_sessions(): void
    {
        $username = RouterUserCredentials::username($this->session);
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => 'wrong-password']);
        $this->assertSame(200, $r->status());
        $this->assertFalse($r->json('authorized'));
        $this->assertSame('bad_password', $r->json('reason'));
        $this->assertSame('Reject', collect($r->json('control'))->pluck('value', 'name')['Auth-Type']);
        $this->assertSame('Wrong password', collect($r->json('reply'))->pluck('value', 'name')['Reply-Message']);

        $r = $this->bridge('/api/radius/authorize', ['User-Name' => 'nb-s999999', 'User-Password' => 'x']);
        $this->assertFalse($r->json('authorized')); $this->assertSame('unknown_user', $r->json('reason'));
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => 'ann@kahawa', 'User-Password' => 'x']);
        $this->assertFalse($r->json('authorized')); $this->assertSame('unknown_user', $r->json('reason'));

        $r = $this->bridge('/api/radius/authorize', ['User-Name' => RouterUserCredentials::username($this->expiredSession), 'User-Password' => $this->password($this->expiredSession)]);
        $this->assertFalse($r->json('authorized')); $this->assertSame('not_authorized', $r->json('reason'));

        // A bundle locked to a device rejects a different MAC
        DB::table('client_sessions')->where('id', $this->session)->update(['mac_address' => '00:11:22:33:44:55']);
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session), 'Calling-Station-Id' => '00-11-22-33-44-55']);
        $this->assertTrue($r->json('authorized'), 'same MAC in dash notation is accepted');
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session), 'Calling-Station-Id' => 'AA:BB:CC:DD:EE:FF']);
        $this->assertFalse($r->json('authorized')); $this->assertSame('mac_mismatch', $r->json('reason'));

        // The reseller's platform subscription expiring cuts RADIUS access too — after the 72 h grace period (Settings → Lifecycle).
        DB::table('client_sessions')->where('id', $this->session)->update(['mac_address' => null]);
        DB::table('resellers')->where('id', $this->reseller)->update(['subscription_ends_at' => now()->subHour()]);
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session)]);
        $this->assertTrue($r->json('authorized'), 'an expired package keeps serving during the grace period');
        DB::table('resellers')->where('id', $this->reseller)->update(['subscription_ends_at' => now()->subHours(100)]);
        $r = $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session)]);
        $this->assertFalse($r->json('authorized')); $this->assertSame('not_authorized', $r->json('reason'));
    }

    public function test_bridge_token_is_required(): void
    {
        $username = RouterUserCredentials::username($this->session);
        $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session)], null)->assertStatus(401);
        $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session)], 'not-the-secret')->assertStatus(401);
        $this->bridge('/api/radius/acct', ['User-Name' => $username, 'Acct-Status-Type' => 'Start'], null)->assertStatus(401);
        $this->bridge('/api/radius/post-auth', ['User-Name' => $username], null)->assertStatus(401);
        config(['services.access_control_token' => null]);
        $this->bridge('/api/radius/authorize', ['User-Name' => $username, 'User-Password' => $this->password($this->session)])->assertStatus(401, 'an unset bridge token closes the bridge');
    }

    public function test_accounting_with_standard_attribute_names_updates_bytes_and_ends_the_session_on_stop(): void
    {
        $username = RouterUserCredentials::username($this->session);
        $r = $this->bridge('/api/radius/acct', ['User-Name' => $username, 'Acct-Status-Type' => 'Start', 'Framed-IP-Address' => '100.64.10.5']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue($r->json('accepted')); $this->assertTrue($r->json('authorized')); $this->assertFalse($r->json('disconnect_required'));
        $this->assertSame('100.64.10.5', DB::table('client_sessions')->where('id', $this->session)->value('ip_address'));

        $r = $this->bridge('/api/radius/acct', ['User-Name' => $username, 'Acct-Status-Type' => 'Interim-Update', 'Acct-Input-Octets' => 1500000, 'Acct-Output-Octets' => 2500000]);
        $session = DB::table('client_sessions')->where('id', $this->session)->first();
        $this->assertSame(1500000, (int)$session->bytes_in); $this->assertSame(2500000, (int)$session->bytes_out);
        $this->assertNotNull($session->last_accounting_at);
        $this->bridge('/api/radius/acct', ['User-Name' => $username, 'Acct-Status-Type' => 'Interim-Update', 'Acct-Input-Octets' => 10]);
        $this->assertSame(1500000, (int)DB::table('client_sessions')->where('id', $this->session)->value('bytes_in'), 'counters only increase');

        $r = $this->bridge('/api/radius/acct', ['User-Name' => $username, 'Acct-Status-Type' => 'Stop', 'Acct-Input-Octets' => 1600000, 'Acct-Output-Octets' => 2600000]);
        $this->assertTrue($r->json('disconnect_required'));
        $session = DB::table('client_sessions')->where('id', $this->session)->first();
        $this->assertSame('expired', $session->status); $this->assertSame('radius_accounting_stop', $session->ended_reason);
        $this->assertSame(1600000, (int)$session->bytes_in);

        // An expired bundle: Start is refused (403), Interim revokes the session and asks the NAS to disconnect
        $r = $this->bridge('/api/radius/acct', ['User-Name' => RouterUserCredentials::username($this->expiredSession), 'Acct-Status-Type' => 'Start']);
        $this->assertSame(403, $r->status());
        $r = $this->bridge('/api/radius/acct', ['User-Name' => RouterUserCredentials::username($this->expiredSession), 'Acct-Status-Type' => 'Interim-Update']);
        $this->assertSame(200, $r->status()); $this->assertFalse($r->json('authorized')); $this->assertTrue($r->json('disconnect_required'));
        $this->assertSame('revoked', DB::table('client_sessions')->where('id', $this->expiredSession)->value('status'));

        $this->bridge('/api/radius/acct', ['User-Name' => 'nb-s424242', 'Acct-Status-Type' => 'Start'])->assertStatus(200)->assertJson(['accepted' => true, 'ignored' => 'unknown_session']);
        $this->bridge('/api/radius/acct', ['User-Name' => 'someone', 'Acct-Status-Type' => 'Start'])->assertStatus(200)->assertJson(['ignored' => 'unknown_user']);
        $this->bridge('/api/radius/acct', ['User-Name' => $username])->assertStatus(422);
    }

    public function test_post_auth_binds_the_session_to_the_router_that_served_it(): void
    {
        $now = now();
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Tower AP 2', 'vendor' => 'mikrotik', 'host' => '10.0.0.9', 'api_port' => 8728, 'enabled' => true, 'health' => 'unknown', 'created_at' => $now, 'updated_at' => $now]);
        $username = RouterUserCredentials::username($this->session);
        $r = $this->bridge('/api/radius/post-auth', ['User-Name' => $username, 'Called-Station-Id' => '10.0.0.9', 'NAS-IP-Address' => '10.0.0.9', 'Framed-IP-Address' => '100.64.10.7']);
        $this->assertSame(200, $r->status(), $r->content());
        $session = DB::table('client_sessions')->where('id', $this->session)->first();
        $this->assertSame($router, (int)$session->isp_router_id);
        $this->assertSame('100.64.10.7', $session->ip_address);
        $this->bridge('/api/radius/post-auth', ['User-Name' => 'nb-s777', 'Called-Station-Id' => '10.0.0.9'])->assertStatus(200)->assertJson(['post-auth' => true]);
        $this->bridge('/api/radius/post-auth', [])->assertStatus(200);
    }
}
