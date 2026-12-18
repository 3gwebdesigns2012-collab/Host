<?php

namespace Tests\Feature;

use App\Models\IntegrationConfig;
use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaSeoResaleAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sets_cost_estimate_markup_and_activates_only_with_provider_and_payment_ready(): void
    {
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $admin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'SEO Admin', 'email' => 'seo-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin', 'county' => 'Nairobi',
        ]);
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'provider-login', 'password' => 'provider-password']),
            'settings' => [], 'is_enabled' => true,
        ]);
        PaymentGateway::query()->create([
            'name' => 'Test USD gateway', 'slug' => 'test-usd', 'provider' => 'test-usd',
            'environment' => 'sandbox', 'is_active' => true, 'supported_currencies' => ['USD'],
            'min_amount' => 0.01, 'max_amount' => 100000,
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.seo-services.products.store'), [
            'name' => 'Keyword SERP report', 'report_type' => 'google_serp', 'description' => 'Live organic report.',
            'provider_cost_estimate' => '1.25', 'markup_percent' => '80', 'currency' => 'usd', 'is_active' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $product = DB::table('remitova_seo_products')->first();
        $this->assertSame(1.25, (float) $product->provider_cost_estimate);
        $this->assertSame(80.0, (float) $product->markup_percent);
        $this->assertSame(2.25, (float) $product->retail_price);
        $this->assertSame('USD', $product->currency);
        $this->assertSame(1, (int) $product->is_active);
    }
}
