<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaInvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(int $tenantId, string $name, string $role = 'user'): User
    {
        return User::query()->create([
            'tenant_id' => $tenantId, 'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(6)).'@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => $role,
            'is_global_super_admin' => false, 'status' => 'active',
        ]);
    }

    private function makeInvoice(int $tenantId, User $owner, string $number): int
    {
        $lines = [
            ['description' => 'Web hosting service', 'quantity' => 1, 'unit_price' => 2500, 'amount' => 2500],
            ['description' => 'VAT', 'quantity' => 1, 'unit_price' => 400, 'amount' => 400],
        ];
        return DB::table('remitova_invoices')->insertGetId([
            'number' => $number, 'user_id' => $owner->id, 'tenant_id' => $tenantId,
            'status' => 'due', 'issued_at' => '2026-12-01', 'due_at' => '2026-12-31',
            'subtotal' => '2500.00', 'tax_total' => '400.00', 'total' => '2900.00', 'amount_paid' => '500.00',
            'currency' => 'KES', 'lines' => json_encode($lines), 'immutable_hash' => hash('sha256', json_encode($lines)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_customer_and_same_tenant_admin_can_download_invoice_pdf(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $customer = $this->makeUser($tenantId, 'Invoice PDF Customer');
        $admin = $this->makeUser($tenantId, 'Invoice PDF Admin', 'admin');
        $invoiceId = $this->makeInvoice($tenantId, $customer, 'INV-PDF-TEST-001');

        $customerResponse = $this->actingAs($customer)->get('/portal/invoices/'.$invoiceId.'/pdf')->assertOk();
        $this->assertSame('application/pdf', $customerResponse->headers->get('content-type'));
        $this->assertStringContainsString('INV-PDF-TEST-001.pdf', (string) $customerResponse->headers->get('content-disposition'));

        $adminResponse = $this->actingAs($admin)->get('/admin/remitova/operations/invoices/'.$invoiceId.'/pdf')->assertOk();
        $this->assertSame('application/pdf', $adminResponse->headers->get('content-type'));
    }

    public function test_invoice_pdf_is_not_disclosed_across_owners_or_tenants(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'Invoice PDF Remote Tenant', 'slug' => 'invoice-pdf-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom',
            'primary_domain' => 'invoice-pdf-'.Str::lower(Str::random(8)).'.example.test', 'status' => 'active',
        ]);
        $owner = $this->makeUser((int) $otherTenant->id, 'Remote Invoice Owner');
        $localCustomer = $this->makeUser($tenantId, 'Local Invoice Customer');
        $localAdmin = $this->makeUser($tenantId, 'Local Invoice Admin', 'admin');
        $invoiceId = $this->makeInvoice((int) $otherTenant->id, $owner, 'INV-PDF-REMOTE-001');

        $this->actingAs($localCustomer)->get('/portal/invoices/'.$invoiceId.'/pdf')->assertNotFound();
        $this->actingAs($localAdmin)->get('/admin/remitova/operations/invoices/'.$invoiceId.'/pdf')->assertNotFound();
    }
}
