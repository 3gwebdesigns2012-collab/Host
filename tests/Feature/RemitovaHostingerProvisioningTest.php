<?php

namespace Tests\Feature;

use App\Services\Remitova\HostingProvisioner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaHostingerProvisioningTest extends TestCase
{
    private function server(): object
    {
        return (object) [
            'id' => 41,
            'module' => 'hostinger',
            'hostname' => 'developers.hostinger.com',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'hostinger-test-token'])),
            'settings' => json_encode(['datacenter_code' => 'us-east-1']),
        ];
    }

    public function test_connection_and_order_import_use_authenticated_read_only_hostinger_api(): void
    {
        Http::fake([
            'developers.hostinger.com/api/hosting/v1/orders*' => Http::response([
                'data' => [[
                    'id' => 7654321, 'status' => 'active', 'subscription_id' => 'sub-safe-test',
                    'plan' => ['name' => 'Business Web Hosting'],
                ]],
                'meta' => ['total' => 1],
            ], 200),
        ]);
        $provisioner = new HostingProvisioner();

        $this->assertTrue($provisioner->test($this->server())['ok']);
        $plans = $provisioner->packages($this->server());
        $this->assertCount(1, $plans);
        $this->assertSame('7654321', $plans[0]['provider_plan_id']);
        $this->assertSame('active', $plans[0]['limits']['status']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer hostinger-test-token'));
    }

    public function test_hostinger_reuses_a_previously_accepted_setup_instead_of_posting_a_duplicate(): void
    {
        Http::fake([
            'developers.hostinger.com/api/hosting/v1/onboardings*' => Http::response([[
                'domain' => 'example.test', 'username' => 'u12345678', 'status' => 'running', 'type' => null,
            ]], 200),
        ]);
        $instance = (object) [
            'id' => 303, 'tenant_id' => 5, 'domain' => 'example.test',
            'configuration' => json_encode(['product_type' => 'hosting', 'reseller_plan' => '7654321']),
        ];

        $result = (new HostingProvisioner())->provision($this->server(), $instance, 'owner@example.test');

        $this->assertSame('provisioning', $result['response']['status']);
        $this->assertSame('u12345678', $result['username']);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_hostinger_website_setup_is_started_and_polled_without_passwords(): void
    {
        $existingChecks = 0;
        Http::fake(function ($request) use (&$existingChecks) {
            if ($request->url() === 'https://developers.hostinger.com/api/hosting/v1/onboardings?domain=example.test&order_id=7654321') {
                $existingChecks++;
                if ($existingChecks === 1) {
                    return Http::response([], 200);
                }
                return Http::response([[
                    'domain' => 'example.test', 'username' => 'u12345678',
                    'status' => 'completed', 'type' => null,
                ]], 200);
            }
            if ($request->url() === 'https://developers.hostinger.com/api/hosting/v1/orders/7654321/onboardings') {
                return Http::response([
                    'domain' => 'example.test', 'username' => 'u12345678',
                    'status' => 'running', 'type' => 'null',
                ], 201);
            }
            if (str_starts_with($request->url(), 'https://developers.hostinger.com/api/hosting/v1/onboardings?')) {
                return Http::response([[
                    'domain' => 'example.test', 'username' => 'u12345678',
                    'status' => 'completed', 'type' => null,
                ]], 200);
            }
            return Http::response(['message' => 'unexpected request'], 404);
        });
        $server = $this->server();
        $instance = (object) [
            'id' => 303, 'tenant_id' => 5, 'domain' => 'example.test',
            'configuration' => json_encode(['product_type' => 'hosting', 'reseller_plan' => '7654321']),
        ];
        $provisioner = new HostingProvisioner();

        $started = $provisioner->provision($server, $instance, 'owner@example.test');
        $this->assertSame('provisioning', $started['response']['status']);
        $this->assertSame('running', $started['response']['hostinger_setup_status']);
        $this->assertSame('u12345678', $started['username']);
        $this->assertNull($started['credential_ciphertext']);
        $this->assertStringNotContainsString('hostinger-test-token', json_encode($started));

        $completed = $provisioner->hostingerSetup($server, 'example.test', '7654321');
        $this->assertSame('completed', $completed['status']);
        $this->assertSame('u12345678', $completed['username']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer hostinger-test-token'));
    }
}
