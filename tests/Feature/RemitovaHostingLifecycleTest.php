<?php

namespace Tests\Feature;

use App\Services\Remitova\HostingProvisioner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaHostingLifecycleTest extends TestCase
{
    public function test_cpanel_provisioner_rejects_non_shared_hosting_product_types(): void
    {
        $server = (object) ['module' => 'cpanel', 'hostname' => 'whm.example.test'];
        $instance = (object) [
            'id' => 5, 'domain' => null,
            'configuration' => json_encode(['product_type' => 'vps', 'cpanel_plan' => 'vps-large']),
        ];

        $this->expectException(\RuntimeException::class);
        app(HostingProvisioner::class)->provision($server, $instance, 'client@example.test');
    }

    public function test_provisioning_rejects_products_without_an_exact_provider_plan_mapping(): void
    {
        $server = (object) ['module' => 'custom_api', 'hostname' => 'api.example.test'];
        $instance = (object) [
            'id' => 6, 'domain' => null,
            'configuration' => json_encode(['product_type' => 'vps']),
        ];

        $this->expectException(\RuntimeException::class);
        app(HostingProvisioner::class)->provision($server, $instance, 'client@example.test');
    }

    public function test_custom_reseller_api_connection_and_paid_account_creation_use_idempotent_json_contract(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'panel.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api/v1']),
        ];
        $instance = (object) [
            'id' => 44, 'order_id' => 19, 'domain' => 'client.example.test',
            'configuration' => json_encode(['product_type' => 'hosting', 'reseller_plan' => 'managed_wordpress', 'hosting_limits' => ['disk_mb' => 10240, 'domains' => 3]]),
        ];
        Http::fake(['https://reseller.example.test/api/v1' => Http::sequence()
            ->push(['status' => 'success', 'message' => 'Connected', 'data' => ['account' => 'ok']])
            ->push(['status' => 'success', 'message' => 'Site created', 'data' => [
                'site_id' => 'site-191', 'panel_username' => 'client191', 'sso_url' => 'https://panel.example.test/one-time/abc',
            ]])]);

        $provisioner = app(HostingProvisioner::class);
        $this->assertTrue($provisioner->test($server)['ok']);
        $created = $provisioner->provision($server, $instance, 'client@example.test');
        $this->assertSame('client191', $created['username']);
        $this->assertSame('site-191', $created['response']['site_id']);
        $panelAccess = json_decode(Crypt::decryptString($created['credential_ciphertext']), true);
        $this->assertSame('https://panel.example.test/one-time/abc', $panelAccess['panel_url']);
        Http::assertSent(fn ($outbound) => $outbound['action'] === 'CreateAccount'
            && $outbound['api_key'] === 'reseller-secret'
            && $outbound['params']['plan'] === 'managed_wordpress'
            && $outbound['params']['limits']['disk_mb'] === 10240
            && isset($outbound['params']['idempotency_key']));
    }

    public function test_whm_account_inventory_import_sanitizes_provider_fields(): void
    {
        $server = (object) [
            'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'secret-token'])),
            'settings' => json_encode(['whm_port' => 2087]),
        ];
        Http::fake(['https://whm.example.test:2087/json-api/listaccts*' => Http::response([
            'data' => ['acct' => [[
                'username' => 'existinguser', 'domain' => 'existing.example.test', 'plan' => 'shared_plus',
                'diskused' => '12M', 'email' => 'existing@example.test', 'password' => 'must-not-sync',
                'api_token' => 'must-not-sync-either', 'suspended' => '0',
            ]]],
        ])]);

        $accounts = app(HostingProvisioner::class)->accounts($server);

        $this->assertCount(1, $accounts);
        $this->assertSame('existinguser', $accounts[0]['provider_account_id']);
        $this->assertSame('existing.example.test', $accounts[0]['domain']);
        $this->assertSame('shared_plus', $accounts[0]['package_name']);
        $this->assertSame(['diskused' => '12M', 'email' => 'existing@example.test'], $accounts[0]['metadata']);
        $this->assertSame('active', $accounts[0]['provider_status']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/listaccts'));
    }

    public function test_custom_api_provisions_vps_products_without_a_domain_and_passes_package_limits(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'cloud.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'cloud-reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://cloud.example.test/api']),
        ];
        $instance = (object) [
            'id' => 201, 'order_id' => 301, 'domain' => null,
            'configuration' => json_encode([
                'product_type' => 'vps', 'reseller_plan' => 'vps-2vcpu-4gb',
                'hosting_limits' => ['cpu_cores' => 2, 'ram_mb' => 4096, 'disk_gb' => 80, 'os_template' => 'ubuntu-24.04'],
            ]),
        ];
        Http::fake(['https://cloud.example.test/api' => Http::response([
            'status' => 'success', 'data' => ['service_id' => 'vm-201', 'username' => 'root'],
        ])]);

        $result = app(HostingProvisioner::class)->provision($server, $instance, 'vps-client@example.test');

        $this->assertSame('root', $result['username']);
        $this->assertNotEmpty($result['credential_ciphertext']);
        $access = json_decode(Crypt::decryptString($result['credential_ciphertext']), true);
        $this->assertSame('root', $access['username']);
        $this->assertNull($access['password']);
        Http::assertSent(fn ($request) => $request['action'] === 'CreateAccount'
            && $request['params']['product_type'] === 'vps'
            && $request['params']['domain'] === null
            && $request['params']['plan'] === 'vps-2vcpu-4gb'
            && $request['params']['limits']['cpu_cores'] === 2
            && $request['params']['idempotency_key'] === hash('sha256', 'remitova-hosting-create-201'));
    }

    public function test_custom_reseller_sso_requests_a_fresh_url_and_restricts_redirect_host(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'panel.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api/v1']),
        ];
        $instance = (object) [
            'id' => 44, 'domain' => 'client.example.test', 'username' => 'client191',
            'configuration' => json_encode(['site_id' => 'site-191']),
        ];
        Http::fake(['https://reseller.example.test/api/v1' => Http::response([
            'status' => 'success', 'data' => ['sso_url' => 'https://panel.example.test/sso/one-time-token'],
        ])]);

        $url = app(HostingProvisioner::class)->singleSignOn($server, $instance);

        $this->assertSame('https://panel.example.test/sso/one-time-token', $url);
        Http::assertSent(fn ($request) => $request['action'] === 'GetSSOUrl'
            && $request['params']['upstream_id'] === 'site-191'
            && $request['api_key'] === 'reseller-secret');
    }

    public function test_custom_api_package_catalog_import_is_bounded_and_excludes_secrets(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'panel.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api/v1']),
        ];
        Http::fake(['https://reseller.example.test/api/v1' => Http::response([
            'status' => 'success', 'data' => ['packages' => [
                ['id' => 'managed_wp_plus', 'name' => 'Managed WordPress Plus', 'limits' => ['disk_mb' => 10000, 'api_token' => 'should-not-import']],
                ['id' => 'starter', 'name' => 'Starter'],
            ]],
        ])]);

        $plans = app(HostingProvisioner::class)->packages($server);

        $this->assertCount(2, $plans);
        $this->assertSame('managed_wp_plus', $plans[0]['provider_plan_id']);
        $this->assertSame('Managed WordPress Plus', $plans[0]['name']);
        $this->assertSame(['disk_mb' => 10000], $plans[0]['limits']);
        Http::assertSent(fn ($request) => $request['action'] === 'ListPackages');
    }

    public function test_custom_api_can_change_provider_package_and_return_sanitized_usage_metrics(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'panel.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api/v1']),
        ];
        $instance = (object) [
            'id' => 71, 'domain' => 'metrics.example.test', 'order_id' => 29, 'username' => null,
            'configuration' => json_encode(['site_id' => 'upstream-71']),
        ];
        Http::fake(function ($request) {
            return Http::response(match ($request['action']) {
                'ChangePackage' => ['status' => 'success', 'message' => 'Plan changed'],
                'UsageUpdate' => ['status' => 'success', 'data' => ['metrics' => [
                    'disk_used_mb' => 512, 'disk_limit_mb' => 2048, 'bandwidth_used_mb' => 1300,
                    'credential' => 'must-not-be-recorded', 'provider_password' => 'must-not-be-recorded-either', 'nested' => ['unexpected'],
                ]]],
                default => ['status' => 'error', 'message' => 'Unexpected action'],
            });
        });

        $provisioner = app(HostingProvisioner::class);
        $changed = $provisioner->manage($server, $instance, 'change_package', 'managed_plus');
        $metrics = $provisioner->usage($server, $instance);

        $this->assertSame('change_package', $changed['action']);
        $this->assertSame(512, $metrics['disk_used_mb']);
        $this->assertArrayNotHasKey('credential', $metrics);
        $this->assertArrayNotHasKey('provider_password', $metrics);
        $this->assertArrayNotHasKey('nested', $metrics);
        Http::assertSent(fn ($request) => $request['action'] === 'ChangePackage'
            && $request['params']['package'] === 'managed_plus'
            && $request['params']['upstream_id'] === 'upstream-71');
        Http::assertSent(fn ($request) => $request['action'] === 'UsageUpdate'
            && $request['params']['service_id'] === 71);
    }

    public function test_whm_package_import_preserves_exact_package_names_and_resource_quotas(): void
    {
        $server = (object) [
            'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'secret-token'])),
            'settings' => json_encode(['whm_port' => 2087]),
        ];
        Http::fake(['https://whm.example.test:2087/json-api/listpkgs*' => Http::response([
            'data' => ['pkg' => [
                ['name' => 'business_plus', 'quota' => '20480', 'bwlimit' => '512000'],
                ['name' => 'starter', 'quota' => '5120', 'bwlimit' => '102400'],
            ]],
        ])]);

        $plans = app(HostingProvisioner::class)->packages($server);

        $this->assertSame('business_plus', $plans[0]['provider_plan_id']);
        $this->assertSame('20480', $plans[0]['limits']['quota']);
        $this->assertCount(2, $plans);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/listpkgs'));
    }

    public function test_whm_package_change_and_usage_snapshot_are_normalized(): void
    {
        $server = (object) [
            'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'secret-token'])),
            'settings' => json_encode(['whm_port' => 2087]),
        ];
        $instance = (object) [
            'id' => 72, 'username' => 'metricuser', 'domain' => 'metrics.example.test',
            'configuration' => json_encode(['cpanel_plan' => 'starter']),
        ];
        Http::fake([
            'https://whm.example.test:2087/json-api/changepackage*' => Http::response([
                'data' => ['result' => [['status' => 1, 'statusmsg' => 'Package changed']]],
            ]),
            'https://whm.example.test:2087/json-api/accountsummary*' => Http::response([
                'data' => ['acct' => [[
                    'diskused' => '512M', 'disklimit' => '2048M', 'bwused' => '1300M',
                    'password' => 'must-not-be-stored', 'api_token' => 'also-secret',
                ]]],
            ]),
        ]);

        $provisioner = app(HostingProvisioner::class);
        $changed = $provisioner->manage($server, $instance, 'change_package', 'business_plus');
        $metrics = $provisioner->usage($server, $instance);

        $this->assertSame('change_package', $changed['action']);
        $this->assertSame('512M', $metrics['diskused']);
        $this->assertArrayNotHasKey('password', $metrics);
        $this->assertArrayNotHasKey('api_token', $metrics);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/changepackage') && str_contains($request->url(), 'pkg=business_plus'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/accountsummary') && str_contains($request->url(), 'user=metricuser'));
    }

    public function test_custom_reseller_sso_rejects_a_panel_host_not_configured_on_the_server(): void
    {
        $server = (object) [
            'module' => 'custom_api', 'hostname' => 'panel.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'reseller-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api/v1']),
        ];
        $instance = (object) ['id' => 45, 'domain' => 'client.example.test', 'username' => 'client191', 'configuration' => '{}'];
        Http::fake(['https://reseller.example.test/api/v1' => Http::response([
            'status' => 'success', 'data' => ['sso_url' => 'https://attacker.example.test/fake-login'],
        ])]);

        $this->expectException(\RuntimeException::class);
        app(HostingProvisioner::class)->singleSignOn($server, $instance);
    }

    public function test_whm_create_account_uses_stable_username_and_keeps_password_out_of_query_string(): void
    {
        $server = (object) [
            'id' => 8, 'tenant_id' => 1, 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'secret-token'])),
            'settings' => json_encode(['whm_port' => 2087]),
        ];
        $instance = (object) [
            'id' => 91, 'tenant_id' => 1, 'domain' => 'buyer.example.test',
            'configuration' => json_encode(['product_type' => 'hosting', 'cpanel_plan' => 'business_plus']),
        ];
        Http::fake([
            'https://whm.example.test:2087/json-api/version*' => Http::response(['data' => ['version' => '11.120']]),
            'https://whm.example.test:2087/json-api/createacct*' => Http::response([
                'data' => ['result' => [['status' => 1, 'statusmsg' => 'Account created']]],
            ]),
        ]);

        $result = app(HostingProvisioner::class)->provision($server, $instance, 'buyer@example.test');

        $this->assertLessThanOrEqual(15, strlen($result['username']));
        $access = json_decode(Crypt::decryptString($result['credential_ciphertext']), true);
        $this->assertSame($result['username'], $access['username']);
        $this->assertNotEmpty($access['password']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/createacct')
            && $request->method() === 'POST'
            && $request['plan'] === 'business_plus'
            && ! str_contains($request->url(), 'password='));
    }

    public function test_whm_suspend_and_password_rotation_are_credential_safe(): void
    {
        $server = (object) [
            'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'secret-token'])),
            'settings' => json_encode(['whm_port' => 2087]),
        ];
        $instance = (object) ['username' => 'client123', 'domain' => 'client.example.test'];
        Http::fake([
            'https://whm.example.test:2087/json-api/suspendacct*' => Http::response(['data' => ['result' => [['status' => 1, 'statusmsg' => 'Account suspended']]]]),
            'https://whm.example.test:2087/json-api/passwd*' => Http::response(['data' => ['result' => [['status' => 1, 'statusmsg' => 'Password changed']]]]),
        ]);

        $provisioner = app(HostingProvisioner::class);
        $suspend = $provisioner->manage($server, $instance, 'suspend');
        $password = $provisioner->manage($server, $instance, 'change_password');

        $this->assertSame('suspend', $suspend['action']);
        $rotated = json_decode(Crypt::decryptString($password['credential_ciphertext']), true);
        $this->assertSame('client123', $rotated['username']);
        $this->assertSame('whm.example.test', $rotated['hostname']);
        $this->assertNotEmpty($rotated['password']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/suspendacct') && $request->hasHeader('Authorization'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/passwd') && $request->hasHeader('Authorization'));
    }
}
