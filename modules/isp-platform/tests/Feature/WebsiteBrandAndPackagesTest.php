<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The public website is RemitOva (brand, logo, contacts and copy from the admin settings) and sells
 * internet billing packages that the admin controls (platform_plans rows) — not internet bundles.
 */
final class WebsiteBrandAndPackagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Services\Platform\PlatformSettings::flush();
    }

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'owner@netbill.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        return \App\Models\User::find($id)->createToken('test')->plainTextToken;
    }

    public function test_home_page_is_remitova_with_admin_contacts_and_database_packages(): void
    {
        \App\Services\Platform\PlatformSettings::put('contact', ['phone' => '+254 733 000 111', 'email' => 'hello@netbill.test', 'address' => 'Westlands, Nairobi']);
        $html = $this->get('/')->assertStatus(200)->getContent();
        self::assertStringContainsString('<title>RemitOva — Internet billing for hotspots', $html);
        self::assertStringNotContainsString('NetConnect', $html);
        self::assertStringContainsString('+254 733 000 111', $html);
        self::assertStringContainsString('hello@netbill.test', $html);
        self::assertStringContainsString('/branding/site-logo', $html);
        self::assertStringContainsString('SnapCashPay', $html);
        self::assertStringContainsString('INTERNET BILLING PACKAGES', $html);
        // Packages come from the database (seeded by the migration back-fill).
        self::assertStringContainsString('KES 1,999', $html);
        self::assertStringContainsString('/packages/starter', $html);
        self::assertStringContainsString('Why operators choose RemitOva', $html);
    }

    public function test_every_billing_service_page_renders_with_payment_methods(): void
    {
        foreach (\App\Support\SiteMenu::SERVICES as $service) {
            // Titles contain "&" (escaped as &amp; in HTML), so assert on the rendered page with assertSee.
            $this->get('/services/'.$service['slug'])->assertOk()->assertSee($service['title'])->assertSee('SnapCashPay')->assertSee('id="faq"', false);
        }
        $this->get('/services/not-a-service')->assertStatus(404);
        $this->get('/services/fiber-internet')->assertStatus(301)->assertRedirect('/services');
        $this->get('/services')->assertStatus(200)->assertSee('Hotspot Billing');
    }

    public function test_packages_pages_render_database_packages_and_hide_ones_flagged_off_the_website(): void
    {
        DB::table('platform_plans')->where('slug', 'enterprise')->update(['show_on_website' => false]);
        $list = $this->get('/packages')->assertStatus(200)->getContent();
        self::assertStringContainsString('Starter', $list);
        self::assertStringContainsString('Growth', $list);
        self::assertStringContainsString('KES 4,999', $list);
        self::assertStringNotContainsString('/packages/enterprise"', $list);
        $detail = $this->get('/packages/growth')->assertStatus(200)->getContent();
        self::assertStringContainsString('MOST POPULAR', $detail);
        self::assertStringContainsString('72-hour grace period', $detail);
        $this->get('/packages/enterprise')->assertStatus(404);
        $this->get('/packages/does-not-exist')->assertStatus(404);
        $this->get('/packages/hotspot')->assertStatus(301)->assertRedirect('/packages');
        $pricing = $this->get('/pricing')->assertStatus(200)->getContent();
        self::assertStringContainsString('M-Pesa, SnapCashPay, Airtel Money, cards, bank', $pricing);
        $this->get('/features')->assertStatus(200)->assertSee('SnapCashPay');
        $this->get('/billing')->assertStatus(200)->assertSee('SnapCashPay');
        $this->get('/about')->assertStatus(200)->assertSee('RemitOva bills internet');
        $this->get('/support')->assertStatus(200)->assertSee('What is RemitOva?');
        $this->get('/contact')->assertStatus(200)->assertSee('Talk to the team');
    }

    public function test_admin_can_add_edit_and_delete_billing_packages_and_the_website_follows(): void
    {
        $reseller = DB::table('users')->insertGetId(['name' => 'R', 'email' => 'r@netbill.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->withHeader('Authorization', 'Bearer '.\App\Models\User::find($reseller)->createToken('r')->plainTextToken)->postJson('/api/admin/plans', [])->assertStatus(403);
        $this->app['auth']->forgetGuards();

        $token = $this->adminToken();
        $created = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/admin/plans', [
            'code' => 'kiosk', 'slug' => 'kiosk', 'name' => 'Kiosk', 'icon' => '◫', 'headline' => 'One small hotspot', 'summary' => 'For a single router in a shop.',
            'price_minor' => 99900, 'currency' => 'KES', 'billing_period' => 'monthly', 'featured' => true, 'sort_order' => 0,
            'features' => ['1 router', 'M-Pesa and SnapCashPay', 'Vouchers'], 'limits' => ['routers' => 1, 'clients' => 100],
        ])->assertStatus(201);
        $planId = (int)$created->json('id');
        $this->assertDatabaseHas('platform_plans', ['id' => $planId, 'slug' => 'kiosk', 'featured' => true]);
        $html = $this->get('/packages')->assertStatus(200)->getContent();
        self::assertStringContainsString('Kiosk', $html);
        self::assertStringContainsString('KES 999', $html);
        self::assertStringContainsString('/packages/kiosk', $html);
        $this->get('/packages/kiosk')->assertStatus(200)->assertSee('One small hotspot');

        // Edit: new headline + hide from the website.
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/plans/'.$planId, ['headline' => 'One counter-top router', 'show_on_website' => false, 'features' => ['1 router', 'SnapCashPay']])->assertStatus(200);
        $this->assertStringNotContainsString('Kiosk', $this->get('/packages')->getContent());
        $this->get('/packages/kiosk')->assertStatus(404);
        $this->assertDatabaseHas('platform_plans', ['id' => $planId, 'headline' => 'One counter-top router']);

        // Delete an unreferenced package; a referenced one is refused with guidance.
        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/api/admin/plans/'.$planId)->assertStatus(200);
        $this->assertDatabaseMissing('platform_plans', ['id' => $planId]);
        $growth = (int)DB::table('platform_plans')->where('code', 'growth')->value('id');
        DB::table('resellers')->insert(['name' => 'R Reseller', 'slug' => 'r-reseller', 'status' => 'trial', 'created_at' => now(), 'updated_at' => now()]);
        $resellerId = (int)DB::table('resellers')->where('slug', 'r-reseller')->value('id');
        DB::table('platform_subscriptions')->insert(['reseller_id' => $resellerId, 'platform_plan_id' => $growth, 'status' => 'trial', 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'trial_ends_at' => now()->addDays(14), 'created_at' => now(), 'updated_at' => now()]);
        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/api/admin/plans/'.$growth)->assertStatus(409);
        $this->assertDatabaseHas('platform_plans', ['id' => $growth]);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.plan_created', 'subject_id' => (string)$planId]);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.plan_deleted', 'subject_id' => (string)$planId]);
    }
}
