<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaInvoiceCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_csv_export_is_tenant_scoped_and_neutralizes_formula_cells(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'CSV Other Tenant', 'slug' => 'csv-other-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'csv-other.example.test', 'status' => 'active',
        ]);
        $admin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Billing Admin', 'email' => 'billing-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $client = User::query()->create([
            'tenant_id' => $tenantId, 'name' => '=HYPERLINK("https://example.test","Click")',
            'email' => 'csv-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $otherClient = User::query()->create([
            'tenant_id' => $otherTenant->id, 'name' => 'Other Tenant Client',
            'email' => 'other-csv@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $invoice = function (string $number, int $userId, int $ownerTenantId): void {
            DB::table('remitova_invoices')->insert([
                'number' => $number, 'user_id' => $userId, 'tenant_id' => $ownerTenantId,
                'status' => 'partial', 'issued_at' => '2026-12-01', 'due_at' => '2026-12-15',
                'subtotal' => 100, 'tax_total' => 16, 'total' => 116, 'amount_paid' => 20,
                'currency' => 'KES', 'lines' => json_encode([['description' => 'Managed hosting', 'amount' => 100]]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $invoice('INV-EXPORT-001', $client->id, $tenantId);
        $invoice('INV-OTHER-TENANT', $otherClient->id, $otherTenant->id);

        $response = $this->actingAs($admin)->get(route('admin.remitova.operations.invoices.export'));
        $response->assertOk()->assertDownload();
        $content = $response->streamedContent();

        $this->assertStringContainsString('"Invoice number","Client name","Client email"', $content);
        $this->assertStringContainsString('INV-EXPORT-001', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString('96.00', $content);
        $this->assertStringNotContainsString('INV-OTHER-TENANT', $content);
        $this->assertStringNotContainsString('Other Tenant Client', $content);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'user_id' => $admin->id, 'tenant_id' => $tenantId, 'action' => 'invoice.csv_export_requested',
        ]);
    }

    public function test_non_admin_cannot_export_invoice_records(): void
    {
        $client = User::query()->create([
            'name' => 'Regular Client', 'email' => 'regular-export@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);

        $this->actingAs($client)->get(route('admin.remitova.operations.invoices.export'))->assertForbidden();
    }
}
