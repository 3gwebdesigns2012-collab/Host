<?php

namespace Tests\Feature;

use App\Jobs\ApplyHostingPlanChange;
use App\Models\User;
use App\Services\Remitova\BillingService;
use App\Services\Remitova\HostingProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaHostingPlanChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_plan_change_requires_catalog_mapping_and_updates_recurring_product_after_provider_success(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hosting Admin', 'email' => 'plan-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'WHM', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'whm-secret'])),
            'settings' => json_encode(['whm_port' => 2087]), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'Starter Hosting', 'slug' => 'plan-change-starter', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'starter', 'description' => 'Starter',
            'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly', 'features' => json_encode([]),
            'limits' => json_encode([]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'Business Hosting', 'slug' => 'plan-change-business', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'business', 'description' => 'Business',
            'price' => 25, 'currency' => 'USD', 'billing_cycle' => 'monthly', 'features' => json_encode([]),
            'limits' => json_encode(['disk_gb' => 100]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $admin->id, 'package_id' => $oldPackageId, 'server_id' => $serverId,
            'name' => 'Starter Hosting', 'domain' => 'plan-change.example.test', 'username' => 'planchange',
            'status' => 'active', 'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
            'configuration' => json_encode(['product_type' => 'hosting', 'cpanel_plan' => 'starter']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['https://whm.example.test:2087/json-api/changepackage*' => Http::response([
            'data' => ['result' => [['status' => 1, 'statusmsg' => 'Plan updated']]],
        ])]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.instances.hosting-action', $instanceId), [
            'action' => 'change_package', 'package_id' => $newPackageId, 'value' => 'business',
        ])->assertRedirect()->assertSessionHas('success');

        $instance = DB::table('remitova_service_instances')->where('id', $instanceId)->first();
        $this->assertSame((int) $newPackageId, (int) $instance->package_id);
        $this->assertSame('Business Hosting', $instance->name);
        $this->assertSame(25.0, (float) $instance->amount);
        $this->assertSame('USD', $instance->currency);
        $this->assertSame('monthly', $instance->billing_cycle);
        $this->assertSame('business', json_decode((string) $instance->configuration, true)['cpanel_plan']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/json-api/changepackage')
            && str_contains($request->url(), 'pkg=business'));
    }

    public function test_customer_upgrade_creates_prorated_invoice_and_does_not_change_plan_before_payment(): void
    {
        $customer = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hosting Customer', 'email' => 'plan-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'WHM', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'whm-secret'])),
            'settings' => json_encode(['whm_port' => 2087]), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'Starter Hosting', 'slug' => 'customer-plan-starter', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'starter', 'description' => 'Starter',
            'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly', 'features' => json_encode([]),
            'limits' => json_encode([]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'Business Hosting', 'slug' => 'customer-plan-business', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'business', 'description' => 'Business',
            'price' => 25, 'currency' => 'USD', 'billing_cycle' => 'monthly', 'features' => json_encode([]),
            'limits' => json_encode([]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $customer->id, 'package_id' => $oldPackageId, 'server_id' => $serverId,
            'name' => 'Starter Hosting', 'domain' => 'customer-plan.example.test', 'username' => 'customerplan',
            'status' => 'active', 'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
            'next_due_at' => now()->addDays(15), 'configuration' => json_encode(['product_type' => 'hosting', 'cpanel_plan' => 'starter']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($customer)->post(route('remitova.hosting.plan-change', $instanceId), [
            'target_package_id' => $newPackageId,
        ])->assertRedirect(route('remitova.portal.hosting', ['tab' => 'billing']))->assertSessionHas('success');

        $change = DB::table('remitova_hosting_plan_changes')->where('service_instance_id', $instanceId)->first();
        $this->assertNotNull($change);
        $this->assertSame('pending_payment', $change->status);
        $this->assertGreaterThan(0, (float) $change->amount_due);
        $invoice = DB::table('remitova_invoices')->where('id', $change->invoice_id)->first();
        $this->assertSame('due', $invoice->status);
        $this->assertSame($change->currency, $invoice->currency);
        $this->assertSame((int) $oldPackageId, (int) DB::table('remitova_service_instances')->where('id', $instanceId)->value('package_id'));

        $otherCustomer = User::query()->create([
            'tenant_id' => 1, 'name' => 'Other Customer', 'email' => 'other-plan-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $this->actingAs($otherCustomer)->post(route('remitova.hosting.plan-change.cancel', $change->id))->assertNotFound();
        $this->actingAs($customer)->post(route('remitova.hosting.plan-change', $instanceId), [
            'target_package_id' => $newPackageId,
        ])->assertStatus(409);

        $this->post(route('remitova.hosting.plan-change.cancel', $change->id))
            ->assertRedirect(route('remitova.portal.hosting', ['tab' => 'billing']))
            ->assertSessionHas('success');
        $this->assertSame('cancelled', DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->value('status'));
        $this->assertSame('void', DB::table('remitova_invoices')->where('id', $invoice->id)->value('status'));

        $this->post(route('remitova.hosting.plan-change', $instanceId), ['target_package_id' => $newPackageId])->assertRedirect();
        $paidChange = DB::table('remitova_hosting_plan_changes')->where('service_instance_id', $instanceId)
            ->where('status', 'pending_payment')->first();
        $paidInvoice = DB::table('remitova_invoices')->where('id', $paidChange->invoice_id)->first();
        Bus::fake();
        app(BillingService::class)->recordPayment((int) $paidInvoice->id, (float) $paidInvoice->total,
            'test_gateway', 'plan-payment-reference');
        $this->assertSame('queued', DB::table('remitova_hosting_plan_changes')->where('id', $paidChange->id)->value('status'));
        Bus::assertDispatched(ApplyHostingPlanChange::class, fn ($job) => $job->planChangeId === (int) $paidChange->id);

        DB::table('remitova_hosting_plan_changes')->where('id', $paidChange->id)->update(['updated_at' => now()->subMinutes(20)]);
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hosting Admin', 'email' => 'plan-retry-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $this->actingAs($admin)->post(route('admin.remitova.operations.hosting-plan-changes.retry', $paidChange->id))
            ->assertRedirect()->assertSessionHas('success');
        Bus::assertDispatchedTimes(ApplyHostingPlanChange::class, 2);
    }

    public function test_plan_change_job_keeps_service_unchanged_until_invoice_is_fully_paid(): void
    {
        $customer = User::query()->create([
            'tenant_id' => 1, 'name' => 'Plan Job Customer', 'email' => 'plan-job@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'Custom API', 'module' => 'custom_api', 'hostname' => 'api.example.test',
            'credentials' => Crypt::encryptString(json_encode(['api_key' => 'unused'])),
            'settings' => json_encode(['api_base_url' => 'https://api.example.test']), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'Old VPS', 'slug' => 'plan-job-old', 'package_type' => 'vps', 'hosting_server_id' => $serverId,
            'provisioning_plan' => 'old', 'description' => 'Old', 'price' => 10, 'currency' => 'USD',
            'billing_cycle' => 'monthly', 'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $newPackageId = DB::table('service_packages')->insertGetId([
            'name' => 'New VPS', 'slug' => 'plan-job-new', 'package_type' => 'vps', 'hosting_server_id' => $serverId,
            'provisioning_plan' => 'new', 'description' => 'New', 'price' => 20, 'currency' => 'USD',
            'billing_cycle' => 'monthly', 'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $customer->id, 'package_id' => $oldPackageId, 'server_id' => $serverId,
            'name' => 'Old VPS', 'domain' => 'plan-job.example.test', 'status' => 'active', 'billing_cycle' => 'monthly',
            'amount' => 10, 'currency' => 'USD', 'configuration' => json_encode(['product_type' => 'vps', 'reseller_plan' => 'old']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-PLAN-JOB', 'user_id' => $customer->id, 'tenant_id' => 1, 'service_instance_id' => $instanceId,
            'status' => 'due', 'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'amount_paid' => 0,
            'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $changeId = DB::table('remitova_hosting_plan_changes')->insertGetId([
            'service_instance_id' => $instanceId, 'user_id' => $customer->id, 'tenant_id' => 1,
            'from_package_id' => $oldPackageId, 'to_package_id' => $newPackageId, 'invoice_id' => $invoiceId,
            'status' => 'queued', 'amount_due' => 10, 'currency' => 'USD',
            'metadata' => json_encode(['target_cycle_amount' => 20, 'target_currency' => 'USD', 'billing_cycle' => 'monthly', 'provider_plan' => 'new', 'target_limits' => []]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $unpaidProvider = \Mockery::mock(HostingProvisioner::class);
        $unpaidProvider->shouldNotReceive('manage');
        app(ApplyHostingPlanChange::class, ['planChangeId' => $changeId])->handle($unpaidProvider);
        $this->assertSame('queued', DB::table('remitova_hosting_plan_changes')->where('id', $changeId)->value('status'));
        $this->assertSame((int) $oldPackageId, (int) DB::table('remitova_service_instances')->where('id', $instanceId)->value('package_id'));

        DB::table('remitova_invoices')->where('id', $invoiceId)->update(['status' => 'paid', 'amount_paid' => 10]);
        $failingProvider = \Mockery::mock(HostingProvisioner::class);
        $failingProvider->shouldReceive('manage')->once()->andThrow(new \RuntimeException('Provider is offline'));
        app(ApplyHostingPlanChange::class, ['planChangeId' => $changeId])->handle($failingProvider);
        $this->assertSame('failed', DB::table('remitova_hosting_plan_changes')->where('id', $changeId)->value('status'));
        $this->assertSame((int) $oldPackageId, (int) DB::table('remitova_service_instances')->where('id', $instanceId)->value('package_id'));
        $this->assertSame(10.0, (float) DB::table('remitova_service_instances')->where('id', $instanceId)->value('amount'));

        $successfulProvider = \Mockery::mock(HostingProvisioner::class);
        $successfulProvider->shouldReceive('manage')->once()->withArgs(function ($server, $providerInstance, $action, $value, $idempotencyKey) use ($instanceId, $changeId) {
            return (int) $providerInstance->id === $instanceId && $action === 'change_package' && $value === 'new'
                && $idempotencyKey === hash('sha256', 'remitova-hosting-plan-change-'.$changeId);
        })->andReturn(['message' => 'Plan changed']);
        app(ApplyHostingPlanChange::class, ['planChangeId' => $changeId])->handle($successfulProvider);
        $this->assertSame('applied', DB::table('remitova_hosting_plan_changes')->where('id', $changeId)->value('status'));
        $this->assertSame((int) $newPackageId, (int) DB::table('remitova_service_instances')->where('id', $instanceId)->value('package_id'));
        $this->assertSame(20.0, (float) DB::table('remitova_service_instances')->where('id', $instanceId)->value('amount'));
    }

}
