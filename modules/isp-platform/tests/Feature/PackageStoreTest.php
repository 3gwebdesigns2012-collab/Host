<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Package store (13.05): the public packages page shows price-first cards with period tabs,
 * badge, descriptor and network tag, and a reseller gets the same look for their own bundles by
 * picking the "Bundle store" portal layout — with per-bundle badge, promo note and category tabs.
 */
final class PackageStoreTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '';
    private int $reseller = 0;
    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon']);
        $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $user = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $user, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->token = \App\Models\User::find($user)->createToken('owner')->plainTextToken;
        $this->point = DB::table('sales_points')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json']);
    }

    public function test_the_package_form_saves_a_blank_type_as_time(): void
    {
        // The editor's "Time (default)" option posts an empty package_type; storage is NOT NULL, so blank means time.
        $created = $this->as()->postJson('/api/reseller/packages', ['name' => 'Blank type', 'speed_mbps' => 5, 'price_minor' => 500, 'currency' => 'KES', 'validity_minutes' => 60, 'package_type' => '', 'billing_period' => '', 'auto_renew' => false]);
        $created->assertStatus(201)->assertJsonPath('package_type', 'time')->assertJsonPath('billing_period', null);
        $this->as()->putJson('/api/reseller/packages/'.$created->json('id'), ['package_type' => null, 'name' => 'Blank type 2'])->assertOk()->assertJsonPath('package_type', 'time')->assertJsonPath('name', 'Blank type 2');
    }

    public function test_reseller_bundles_carry_badge_promo_note_and_category_and_the_public_portal_returns_them(): void
    {
        $base = ['speed_mbps' => 20, 'price_minor' => 28000, 'currency' => 'KES', 'validity_minutes' => 10080];
        $weekly = $this->as()->postJson('/api/reseller/packages', $base + ['name' => 'Weekly Solo', 'badge' => 'Best Value', 'promo_note' => 'Get 26 hours in the app', 'category' => 'Konnect WiFi']);
        $weekly->assertStatus(201)->assertJsonPath('badge', 'Best Value')->assertJsonPath('promo_note', 'Get 26 hours in the app')->assertJsonPath('category', 'Konnect WiFi');
        $this->as()->postJson('/api/reseller/packages', ['name' => 'Fibre 10M', 'speed_mbps' => 10, 'price_minor' => 250000, 'currency' => 'KES', 'validity_minutes' => 43200, 'category' => 'Fibre'])->assertStatus(201);
        $this->as()->postJson('/api/reseller/packages', $base + ['name' => 'No extras'])->assertStatus(201);
        $this->assertSame(422, $this->as()->postJson('/api/reseller/packages', $base + ['name' => 'Bad badge', 'badge' => str_repeat('x', 41)])->status());

        $update = $this->as()->putJson('/api/reseller/packages/'.$weekly->json('id'), ['badge' => 'Most popular']);
        $update->assertOk()->assertJsonPath('badge', 'Most popular')->assertJsonPath('promo_note', 'Get 26 hours in the app');
        $this->as()->putJson('/api/reseller/packages/'.$weekly->json('id'), ['promo_note' => null])->assertJsonPath('promo_note', null);

        $public = $this->getJson('/api/portal/kahawa-wifi/packages');
        $public->assertOk();
        $rows = collect($public->json('packages'))->keyBy('name');
        $this->assertSame('Most popular', $rows['Weekly Solo']['badge']);
        $this->assertNull($rows['Weekly Solo']['promo_note']);
        $this->assertSame('Konnect WiFi', $rows['Weekly Solo']['category']);
        $this->assertSame('Fibre', $rows['Fibre 10M']['category']);
        $this->assertNull($rows['No extras']['badge']);
    }

    public function test_store_layout_renders_for_a_reseller_sales_point_and_in_the_template_preview(): void
    {
        $this->as()->putJson("/api/reseller/sales-points/{$this->point}/branding", ['branding' => ['template' => 'store-emerald', 'business_name' => 'Kahawa WiFi', 'phone' => '+254700123456']])
            ->assertOk()->assertJsonPath('branding.template', 'store-emerald');

        $html = (string) $this->get('/connect/kahawa-stage')->assertOk()->getContent();
        $this->assertStringContainsString('tpl-store', $html);
        $this->assertStringContainsString('id="storeTabs"', $html);
        // Every layout now shares the centred headline band (brand field "Portal headline", default "Get Online")
        // instead of the store-only "Choose an internet package" heading.
        $this->assertStringContainsString('class="hs-title"', $html);
        $this->assertStringContainsString('Get Online', $html);
        $this->assertStringContainsString('Kahawa WiFi', $html);
        $this->assertStringNotContainsString('onclick=', $html);

        $preview = (string) $this->get('/hotspot/preview/store-blue')->assertOk()->getContent();
        $this->assertStringContainsString('tpl-store', $preview);
        $this->assertStringContainsString('id="storeTabs"', $preview);
    }

    public function test_public_packages_page_renders_the_price_first_store_with_period_tabs(): void
    {
        $html = (string) $this->get('/packages')->assertOk()->getContent();
        $this->assertStringContainsString('class="package-section inner-packages store"', $html);
        $this->assertStringContainsString('CHOOSE A PACKAGE', $html);
        $this->assertStringContainsString('data-store-tab="monthly"', $html);
        $this->assertStringContainsString('data-store-panel="monthly"', $html);
        $this->assertStringContainsString('class="store-card', $html);
        $this->assertStringContainsString('class="plan-price store-price"', $html);
        $this->assertStringContainsString('store-tag', $html);
        $this->assertStringContainsString('[data-store-tab]', $html, 'the tabs toggle without a page reload');
        $this->assertMatchesRegularExpression('/<div class="store-tag">REMITOVA · billed monthly<\/div>/', $html);
        $this->assertStringContainsString('/assets/pages.css', $html);
    }
}
