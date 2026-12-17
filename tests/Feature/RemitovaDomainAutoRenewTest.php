<?php

namespace Tests\Feature;

use App\Jobs\RenewPaidDomain;
use App\Models\User;
use App\Services\Remitova\BillingService;
use App\Services\Remitova\CustomApiRegistrar;
use App\Services\Remitova\DomainRenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class RemitovaDomainAutoRenewTest extends TestCase
{
    use RefreshDatabase;

    public function test_opted_in_domain_gets_one_renewal_invoice_and_paid_invoice_renews_through_registrar(): void
    {
        Queue::fake();
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $user = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Domain Renewal Owner', 'email' => 'domain-renewal@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-DOM-RENEW-1', 'user_id' => $user->id, 'tenant_id' => $tenantId,
            'status' => 'active', 'currency' => 'KES', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $user->id, 'order_id' => $orderId,
            'name' => 'Renewal example.com', 'domain' => 'example.com', 'status' => 'active',
            'billing_cycle' => 'annually', 'amount' => 1000, 'currency' => 'KES',
            'next_due_at' => now()->addDays(5), 'configuration' => json_encode(['type' => 'domain_registration', 'renewal_amount' => 1000]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $expiresAt = now()->addDays(5)->toDateString();
        $domainId = DB::table('remitova_domains')->insertGetId([
            'tenant_id' => $tenantId, 'order_id' => $orderId, 'service_instance_id' => $instanceId,
            'user_id' => $user->id, 'domain' => 'example.com', 'registrar' => 'Custom API',
            'registrar_reference' => 'REG-123', 'status' => 'active', 'registered_at' => now()->subYear()->toDateString(),
            'expires_at' => $expiresAt, 'auto_renew' => true, 'locked' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_integrations')->insert([
            'tenant_id' => $tenantId, 'provider' => 'custom_registrar', 'secrets' => json_encode(['api_key' => 'test-only']),
            'settings' => json_encode(['base_url' => 'https://registrar.example.test/api']), 'is_enabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'KES', 'registration_price' => 1500,
            'renewal_price' => 1000, 'transfer_price' => 1000, 'min_years' => 1,
            'registrar_provider' => 'custom_api', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $renewals = app(DomainRenewalService::class);
        $this->assertSame(1, $renewals->createDueInvoices());
        $this->assertSame(0, $renewals->createDueInvoices());
        $run = DB::table('remitova_domain_renewal_runs')->where('domain_id', $domainId)->first();
        $this->assertNotNull($run);
        $this->assertDatabaseHas('remitova_invoices', ['id' => $run->invoice_id, 'status' => 'due', 'currency' => 'KES', 'total' => 1000]);

        app(BillingService::class)->recordPayment((int) $run->invoice_id, 1000, 'test', 'DOMAIN-RENEWAL-PAYMENT-1');
        $this->assertDatabaseHas('remitova_domain_renewal_runs', ['id' => $run->id, 'status' => 'queued']);
        Queue::assertPushed(RenewPaidDomain::class, fn (RenewPaidDomain $job): bool => $job->renewalRunId === (int) $run->id);

        $registrar = Mockery::mock(CustomApiRegistrar::class);
        $registrar->shouldReceive('call')->once()->with('RenewDomain', Mockery::type('array'), $tenantId)->andReturn([
            'data' => ['expires_at' => now()->addYear()->toDateString(), 'registrar_reference' => 'REG-123'],
            'message' => 'Domain renewed',
        ]);
        (new RenewPaidDomain((int) $run->id))->handle($registrar);
        $this->assertDatabaseHas('remitova_domain_renewal_runs', ['id' => $run->id, 'status' => 'completed']);
        $this->assertDatabaseHas('remitova_domains', ['id' => $domainId, 'expires_at' => now()->addYear()->toDateString()]);
    }

    public function test_non_opted_in_domains_do_not_receive_automatic_renewal_invoices(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $user = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Manual Renewal Owner', 'email' => 'manual-renewal@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $user->id, 'name' => 'Manual renewal domain',
            'domain' => 'manual.example.com', 'status' => 'active', 'billing_cycle' => 'annually',
            'amount' => 1000, 'currency' => 'KES', 'next_due_at' => now()->addDays(3),
            'configuration' => json_encode(['type' => 'domain_registration']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_domains')->insert([
            'tenant_id' => $tenantId, 'service_instance_id' => $instanceId, 'user_id' => $user->id,
            'domain' => 'manual.example.com', 'status' => 'active', 'expires_at' => now()->addDays(3)->toDateString(),
            'auto_renew' => false, 'locked' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'KES', 'registration_price' => 1500,
            'renewal_price' => 1000, 'transfer_price' => 1000, 'min_years' => 1,
            'registrar_provider' => 'custom_api', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, app(DomainRenewalService::class)->createDueInvoices());
        $this->assertDatabaseCount('remitova_domain_renewal_runs', 0);
        $this->assertDatabaseCount('remitova_invoices', 0);
    }
}
