<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\FraudRiskList;
use App\Models\NotificationTrigger;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\SupportTemplate;
use App\Models\User;
use App\Support\UniqueEditorialWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformBasicsTest extends TestCase
{
    use RefreshDatabase;

    private function makeClient(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'Remitova Test Client',
            'email' => 'client-'.uniqid().'@example.test',
            'phone' => '+254711'.random_int(100000, 999999),
            'password' => bcrypt('StrongClientPass#2026'),
            'role' => 'user',
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ], $overrides));
    }

    private function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Remitova Test Admin',
            'email' => 'admin-'.uniqid().'@example.test',
            'phone' => '+254700'.random_int(100000, 999999),
            'password' => bcrypt('StrongAdminPass#2026'),
            'role' => 'admin',
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);
    }

    public function test_public_homepage_renders_remitova_branding(): void
    {
        $this->get('/')->assertOk()->assertSee('Remitova')->assertSee('Innovate. Develop. Dominate.');
    }

    public function test_organization_registration_uses_it_company_language(): void
    {
        $this->get('/register?role=organization')
            ->assertOk()
            ->assertSee('Register an Organization Account')
            ->assertSee('Organization account')
            ->assertDontSee('Dealership');
    }

    public function test_it_specialist_directory_and_admin_review_workflows_remain_available(): void
    {
        $this->get('/professionals')
            ->assertOk()
            ->assertSee('Find Verified IT & Digital Specialists');

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get('/admin/settings/professionals')
            ->assertOk()
            ->assertSee('IT specialist profiles')
            ->assertSee('Recent specialist profiles')
            ->assertDontSee('listing_fee_kes');
    }

    public function test_public_document_verification_portal_uses_remitova_service_copy(): void
    {
        $this->get('/verify-document')
            ->assertOk()
            ->assertSee('Official Remitova Document Registry')
            ->assertSee('Verify a Remitova Document')
            ->assertDontSee('spare parts agreement')
            ->assertDontSee('pre-purchase inspection');
    }

    public function test_remitova_security_console_uses_domains_and_service_messages_not_vehicle_identifiers(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/fraud-ops')
            ->assertOk()
            ->assertSee('Client Message, Project Brief')
            ->assertSee('Domain')
            ->assertDontSee('VIN / Chassis')
            ->assertDontSee('Plate Number');
    }

    public function test_vehicle_identifiers_are_removed_from_active_security_risk_lists(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post('/admin/fraud-ops/risk-list', [
            'list_type' => 'blacklist', 'entity_type' => 'plate', 'entity_value' => 'KAA 123A', 'reason' => 'Old vehicle report',
        ])->assertSessionHasErrors('entity_type');

        $legacy = FraudRiskList::query()->create([
            'list_type' => 'watchlist', 'entity_type' => 'vin', 'entity_value' => 'LEGACY-VEHICLE-ID',
            'reason' => 'Historical record', 'is_active' => true, 'added_by' => $admin->id,
        ]);
        $this->seed(\Database\Seeders\FraudRulesSeeder::class);

        $this->assertFalse($legacy->fresh()->is_active);
        $this->actingAs($admin)->get('/admin/fraud-ops')->assertDontSee('LEGACY-VEHICLE-ID');
    }

    public function test_retired_automotive_routes_do_not_reach_legacy_controllers(): void
    {
        $this->get('/cars/used')->assertRedirect('/services');
        $this->get('/dealers')->assertRedirect('/services');
        $this->get('/finance/calculator')->assertRedirect('/services');
        $this->post('/cars/example/flag')->assertStatus(410);
        $this->post('/dealer/listings')->assertStatus(410);
    }

    public function test_legacy_customer_portal_pages_redirect_to_remitova_workspace(): void
    {
        foreach ([
            '/dealer/dashboard' => '/portal',
            '/dealer/listings' => '/portal',
            '/buyer/dashboard' => '/portal',
        ] as $path => $destination) {
            $this->get($path)->assertRedirect($destination);
        }

        foreach ([
            '/account/wishlist', '/account/messages', '/account/orders', '/account/invoices',
        ] as $protectedLegacyPath) {
            $this->get($protectedLegacyPath)->assertRedirect('/login');
        }
    }

    public function test_retired_automotive_admin_screens_redirect_to_remitova_operations(): void
    {
        foreach (['/admin/listings', '/admin/auctions', '/admin/imports', '/admin/parts', '/admin/mechanics', '/admin/dealers', '/admin/marketplace-ops', '/admin/seo', '/admin/settings/packages', '/admin/fraud', '/admin/payouts', '/admin/remitova/operations'] as $legacyAdminPath) {
            $response = $this->get($legacyAdminPath)->assertRedirect();
            $this->assertContains(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH), ['/admin/login', '/admin/remitova/operations', '/admin/remitova/catalog', '/admin/fraud-ops', '/admin/affiliates']);
        }

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get('/admin/listings')->assertRedirect('/admin/remitova/operations');
        $this->actingAs($admin)->get('/admin/subscriptions')->assertOk()->assertSee('Service Orders');
        $this->actingAs($admin)->get('/admin/transactions')->assertOk()->assertSee('Service Transactions');
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Remitova Service Operations & Billing Reports');
        $this->actingAs($admin)->get('/admin/testimonials')->assertOk()->assertSee('Testimonials Manager');
        $this->actingAs($admin)->get('/admin/fraud')->assertRedirect('/admin/fraud-ops');
        $this->actingAs($admin)->get('/admin/payouts')->assertRedirect('/admin/affiliates');
        $this->actingAs($admin)->get('/admin/seo')->assertRedirect('/admin/settings/seo');
        $this->actingAs($admin)->get('/admin/settings/packages')->assertRedirect('/admin/remitova/catalog');
        $this->actingAs($admin)->get('/admin/remitova/operations')->assertOk();
        $this->actingAs($admin)->post('/admin/escrow/legacy-code/release')->assertStatus(410);
        $this->actingAs($admin)->post('/admin/listings')->assertStatus(410);
    }

    public function test_retired_automotive_sitemaps_redirect_to_service_catalogue(): void
    {
        foreach (['/sitemap-cars.xml', '/sitemap-dealers-2.xml'] as $legacyPath) {
            $response = $this->get($legacyPath)->assertRedirect();
            $this->assertSame('/sitemap.xml', parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
        }
    }

    public function test_legacy_editorial_compatibility_writer_generates_it_copy_without_repeating_old_marketplace_terms(): void
    {
        $copy = UniqueEditorialWriter::composeForTopic(
            title: 'Toyota vehicle import guide',
            category: 'Automotive Buying Guides',
            tags: ['Toyota', 'vehicle imports', 'Kenya'],
            seed: 42,
            brand: 'voitures.co.ke',
        );

        $this->assertStringContainsString('digital', strtolower($copy));
        $this->assertStringNotContainsString('Toyota', $copy);
        $this->assertDoesNotMatchRegularExpression('/\\b(automotive|vehicles?|cars?|dealership|showroom|NTSA|auction|spare parts|mechanic|salvage|voitures)\\b/i', $copy);
    }

    public function test_legacy_retirement_scrubs_old_blog_copy_and_preserves_its_reference_slug(): void
    {
        DB::table('blog_posts')->insert([
            'title' => 'Vehicle import guide for Kenya',
            'slug' => 'vehicle-import-guide-kenya',
            'excerpt' => 'A guide to KRA and NTSA vehicle imports.',
            'content' => '<p>Learn about vehicle import duty and dealership documents.</p>',
            'category' => 'Imports',
            'meta_title' => 'Vehicle Import Guide',
            'meta_description' => 'Vehicle import guidance for Kenya.',
            'is_published' => true,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\LegacyAutomotiveRetirementSeeder::class);

        $archivedPost = DB::table('blog_posts')->where('slug', 'vehicle-import-guide-kenya')->orderByDesc('id')->first();
        $this->assertNotNull($archivedPost);
        $this->assertStringStartsWith('Archived legacy record #', $archivedPost->title);
        $this->assertSame('archived', $archivedPost->category);
        $this->assertSame('<p>Archived during the Remitova digital-services transformation; this legacy marketplace content is not current service information.</p>', $archivedPost->content);
        $this->assertFalse((bool) $archivedPost->is_published);
    }

    public function test_advertisement_seeder_deactivates_and_scrubs_legacy_marketplace_creatives(): void
    {
        DB::table('advertisements')->insert([
            'name' => 'Vehicle Import Promotion',
            'slug' => 'old-vehicle-import-promo',
            'slot' => 'home_mid',
            'ad_type' => 'html',
            'headline' => 'Find your imported car',
            'cta_text' => 'Browse vehicles',
            'target_url' => '/cars',
            'code_snippet' => '<script>legacy vehicle inventory ad</script>',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\AdvertisementsSeeder::class);

        $this->assertDatabaseHas('advertisements', [
            'slug' => 'old-vehicle-import-promo',
            'name' => 'Archived legacy advertisement',
            'headline' => 'This legacy advertisement has been retired.',
            'cta_text' => 'Explore Remitova services',
            'target_url' => '/services',
            'code_snippet' => '',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('advertisements', [
            'slug' => 'remitova-digital-services',
            'is_active' => true,
        ]);
    }

    public function test_notification_trigger_seeder_retires_marketplace_alerts_and_seeds_it_support_copy(): void
    {
        NotificationTrigger::query()->updateOrCreate(
            ['event_key' => 'wishlist_added'], [

            'name' => 'Vehicle wishlist alert',
            'description' => 'A buyer saved a car.',
            'is_active' => true,
            'send_email' => true,
            'send_sms' => true,
            'send_whatsapp' => true,
            'send_push' => false,
            'email_subject' => 'A vehicle was saved',
            'email_body' => 'The buyer saved a car listing.',
            'sms_body' => 'Vehicle saved.',
            'whatsapp_body' => 'Car saved.',
            'available_placeholders' => '{car_title}',
        ]);

        $this->seed(\Database\Seeders\NotificationTriggersSeeder::class);

        $this->assertDatabaseHas('notification_triggers', [
            'event_key' => 'wishlist_added',
            'name' => 'Legacy workflow disabled',
            'is_active' => false,
        ]);
        $retired = NotificationTrigger::query()->where('event_key', 'wishlist_added')->firstOrFail();
        $this->assertStringContainsString('This legacy workflow is no longer active', $retired->email_body);
        $this->assertStringNotContainsString('vehicle', strtolower($retired->email_body));

        $trigger = NotificationTrigger::query()->where('event_key', 'support_ticket_received')->firstOrFail();
        $this->assertTrue($trigger->is_active);
        $this->assertStringContainsString('{category}', $trigger->email_body);
        $this->assertStringContainsString('{category}', $trigger->sms_body);
        $this->assertStringContainsString('{category}', $trigger->whatsapp_body);

        foreach (['project_brief_received', 'service_order_updated', 'domain_request_received', 'support_ticket_replied', 'contact_message_received'] as $eventKey) {
            $activeTrigger = NotificationTrigger::query()->where('event_key', $eventKey)->first();
            $this->assertNotNull($activeTrigger, "Missing Remitova notification trigger: {$eventKey}");
            $this->assertTrue((bool) $activeTrigger->is_active, "Remitova notification trigger is inactive: {$eventKey}");
        }

        foreach (NotificationTrigger::query()->where('is_active', true)->get() as $activeTrigger) {
            $copy = implode(' ', [(string) $activeTrigger->name, (string) $activeTrigger->description, (string) $activeTrigger->email_subject, (string) $activeTrigger->email_body, (string) $activeTrigger->sms_body, (string) $activeTrigger->whatsapp_body]);
            $this->assertDoesNotMatchRegularExpression('/\\b(?:automotive|vehicles?|cars?|dealerships?|showrooms?|auctions?|NTSA|KRA import|spare parts)\\b/i', $copy, "Active legacy copy in trigger {$activeTrigger->event_key}");
        }
    }

    public function test_testimonial_seeder_scrubs_legacy_marketplace_endorsements_without_inventing_new_ones(): void
    {
        DB::table('testimonials')->insert([
            'name' => 'Sample Buyer',
            'role_or_city' => 'Nairobi car owner',
            'vehicle_purchased' => '2019 Toyota sample',
            'avatar' => null,
            'quote' => 'The dealership helped me buy a car.',
            'rating' => 5,
            'is_featured' => true,
            'is_published' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\TestimonialsSeeder::class);

        $this->assertDatabaseHas('testimonials', [
            'name' => 'Archived legacy testimonial',
            'role_or_city' => 'Retired during the Remitova transformation',
            'vehicle_purchased' => null,
            'quote' => 'This legacy marketplace testimonial has been retired. It is not a Remitova customer endorsement.',
            'is_featured' => false,
            'is_published' => false,
        ]);
    }

    public function test_subscription_seeder_scrubs_and_disables_legacy_marketplace_package_copy(): void
    {
        DB::table('subscription_packages')->insert([
            'name' => 'Premium Vehicle Dealer Plan',
            'slug' => 'premium-vehicle-dealer',
            'package_type' => 'subscription',
            'price_kes' => 2500,
            'duration_days' => 30,
            'max_listings' => 50,
            'description' => 'Publish vehicle inventory and dealership profile.',
            'features_json' => json_encode(['Unlimited car listings']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\SubscriptionPackagesSeeder::class);

        $this->assertDatabaseHas('subscription_packages', [
            'slug' => 'premium-vehicle-dealer',
            'name' => 'Retired legacy plan',
            'description' => 'This legacy marketplace subscription is retired. Remitova services and USD-base pricing are listed in the current service catalogue.',
            'features_json' => '[]',
            'is_active' => false,
        ]);
    }

    public function test_support_template_seeder_retires_and_scrubs_old_marketplace_replies(): void
    {
        SupportTemplate::query()->create([
            'slug' => 'tpl-import-legacy-quote',
            'category' => 'imports',
            'title' => 'Vehicle import duty quote',
            'subject_line' => 'Your car import estimate',
            'body' => 'We are calculating NTSA registration and import duty.',
            'default_sla_hours' => 24,
            'is_active' => true,
        ]);

        $this->seed(\Database\Seeders\SupportTemplatesSeeder::class);

        $this->assertDatabaseHas('support_templates', [
            'slug' => 'tpl-import-legacy-quote',
            'category' => 'archived',
            'title' => 'Retired legacy reply',
            'body' => 'This legacy marketplace reply is retired. For current Remitova services or assistance, use the service workspace and approved support templates.',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('support_templates', [
            'slug' => 'tpl-domain-dns-setup',
            'category' => 'domains',
            'is_active' => true,
        ]);
    }

    public function test_customer_support_categories_are_remitova_service_categories(): void
    {
        $client = $this->makeClient();

        $this->actingAs($client)->get('/support-tickets')
            ->assertOk()
            ->assertSee('Hosting & domains')
            ->assertSee('Project delivery')
            ->assertDontSee('Auctions')
            ->assertDontSee('Direct Imports');

        $this->actingAs($client)->post('/support-tickets', [
            'category' => 'hosting_domains',
            'priority' => 'normal',
            'subject' => 'Domain DNS setup',
            'message' => 'Please help us review the DNS records for our new website.',
        ])->assertRedirect();

        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $client->id,
            'category' => 'hosting_domains',
            'subject' => 'Domain DNS setup',
        ]);
    }

    public function test_health_endpoint_is_public_and_reports_platform_status(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok', 'platform' => 'Remitova']);
    }

    public function test_digital_services_assistant_endpoint_remains_available(): void
    {
        $this->postJson('/ai/chat',['message'=>'I need help with website hosting'])
            ->assertOk()->assertJsonPath('assistant','Remitova');
    }

    public function test_project_brief_is_validated_and_saved(): void
    {
        $this->post('/projects/brief',['project_type'=>'Website or ecommerce','title'=>'Client portal','goals'=>['Improve operations'],'timeline'=>'Flexible','budget'=>'Help me estimate','email'=>'client@example.com','requirements'=>'A secure customer portal with billing and project status.'])
            ->assertRedirect('/projects')->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_briefs',['project_type'=>'Website or ecommerce','title'=>'Client portal','status'=>'submitted']);
    }

    public function test_projects_page_compares_active_development_packages_and_snapshots_selected_preference(): void
    {
        $package = ServicePackage::query()->create([
            'name' => 'Website Launch Example', 'slug' => 'website-launch-'.uniqid(), 'package_type' => 'website',
            'description' => 'Published starter package.', 'price' => 499, 'currency' => 'USD', 'billing_cycle' => 'one_time',
            'features' => ['Up to five pages', 'Responsive design'], 'limits' => [], 'regional_prices' => [],
            'is_featured' => true, 'is_active' => true,
        ]);
        $inactivePackage = ServicePackage::query()->create([
            'name' => 'Hidden App Package', 'slug' => 'hidden-app-'.uniqid(), 'package_type' => 'mobile-app',
            'description' => 'Inactive package.', 'price' => 1000, 'currency' => 'USD', 'billing_cycle' => 'one_time',
            'features' => [], 'limits' => [], 'regional_prices' => [], 'is_featured' => false, 'is_active' => false,
        ]);
        ServicePackage::query()->create([
            'name' => 'Hosting Must Not Compare Here', 'slug' => 'hosting-not-project-'.uniqid(), 'package_type' => 'hosting',
            'description' => 'Hosting package.', 'price' => 50, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => [], 'limits' => [], 'regional_prices' => [], 'is_featured' => false, 'is_active' => true,
        ]);

        $this->get('/projects?package='.$package->slug)
            ->assertOk()->assertSee('Compare project starting packages')->assertSee('Website Launch Example')
            ->assertSee('Selected for brief')->assertSee('Starting point selected');
        $this->get('/projects')->assertOk()->assertDontSee('Hidden App Package')->assertDontSee('Hosting Must Not Compare Here');

        $this->post('/projects/brief', [
            'project_type' => 'Website or ecommerce', 'title' => 'Package-led project',
            'requirements' => 'Use the package as an initial scope reference.', 'email' => 'package-client@example.test',
            'package_slug' => $package->slug,
        ])->assertRedirect('/projects')->assertSessionHas('success');
        $brief = DB::table('remitova_project_briefs')->where('title', 'Package-led project')->first();
        $this->assertNotNull($brief);
        $payload = json_decode((string) $brief->brief, true);
        $this->assertSame($package->id, $payload['selected_package']['id']);
        $this->assertSame('Website Launch Example', $payload['selected_package']['name']);
        $this->assertGreaterThan(0, (float) $payload['selected_package']['price']);
        $this->assertNotSame('', $payload['selected_package']['currency']);
        $this->assertNull($brief->estimated_budget);
        $this->assertSame('submitted', $brief->status);
        $this->assertDatabaseCount('remitova_orders', 0);

        $this->from('/projects')->post('/projects/brief', [
            'project_type' => 'Mobile application', 'requirements' => 'Need an app.',
            'email' => 'other-package-client@example.test', 'package_slug' => $inactivePackage->slug,
        ])->assertSessionHasErrors('package_slug');
        $this->assertSame(1, DB::table('remitova_project_briefs')->count());
    }

    public function test_co_ke_storefront_forces_kes_even_if_usd_is_selected(): void
    {
        $this->app->instance('tenant', null);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.co.ke/'));
        session()->start();
        session()->put('currency', 'USD');
        $this->assertSame('KES', tenant_currency());
    }

    public function test_kenya_region_config_uses_usd_base_kes_display_and_has_no_legacy_pricing(): void
    {
        $this->assertSame('USD', config('kenya.base_currency'));
        $this->assertSame('KES', config('kenya.display_currency'));
        $this->assertSame([], config('kenya.subscription_plans'));
        $this->assertSame([], config('kenya.promotion_packages'));
        $this->assertSame([], config('kenya.crsp_presets'));
        $this->assertSame([], config('kenya.insurance'));
    }

    public function test_global_storefront_defaults_to_usd(): void
    {
        $this->app->instance('tenant', null);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.com/'));
        $this->assertSame('USD', tenant_currency());
    }

    public function test_usd_prices_keep_cents_when_no_tenant_is_resolved(): void
    {
        $this->app->instance('tenant', null);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.com/'));

        $this->assertSame('$ 12.50', tenant_money(12.5, 'USD'));
    }

    public function test_unknown_geo_uses_usd_even_when_active_tenant_has_a_local_accounting_currency(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $kenyaTenant = \App\Models\Tenant::query()->where('slug', 'kenya')->firstOrFail();
        $this->app->instance('tenant', $kenyaTenant);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.com/'));

        $this->assertSame('USD', tenant_currency());
    }

    public function test_trusted_geolocation_selects_a_supported_local_currency(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $this->assertDatabaseHas('countries', ['code' => 'CA', 'currency_code' => 'CAD']);
        $this->assertDatabaseHas('currencies', ['code' => 'CAD', 'is_active' => true]);
        $request = \Illuminate\Http\Request::create('https://remitova.com/');
        $request->headers->set('CF-IPCountry', 'GB');
        $this->app->instance('tenant', null);
        $this->app->instance('request', $request);

        $this->assertSame('GBP', tenant_currency());
        $this->assertStringStartsWith('£ ', tenant_money(10, 'USD'));

        $request->headers->set('CF-IPCountry', 'CA');
        $this->assertSame('CAD', tenant_currency());
        $this->assertStringStartsWith('C$ ', tenant_money(10, 'USD'));
    }

    public function test_geo_currency_overrides_a_stale_saved_currency_preference(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $request = \Illuminate\Http\Request::create('https://remitova.com/');
        $request->headers->set('CF-IPCountry', 'KE');
        $this->app->instance('tenant', null);
        $this->app->instance('request', $request);
        session()->start();
        session()->put('remitova_currency', 'GBP');

        $this->assertSame('KES', tenant_currency());
    }

    public function test_usd_catalog_prices_convert_to_kes_using_kes_per_usd_rate(): void
    {
        Currency::query()->create(['code'=>'KES','name'=>'Kenyan Shilling','symbol'=>'KSh','rate_to_kes'=>1,'is_base'=>false]);
        Currency::query()->create(['code'=>'USD','name'=>'US Dollar','symbol'=>'$','rate_to_kes'=>129,'is_base'=>true]);
        Currency::clearCache();

        $converted=Currency::convert(10,'USD','KES');
        $this->assertSame('KES',$converted['currency']);
        $this->assertEquals(1290,$converted['amount']);
        Currency::clearCache();
    }

    public function test_seeded_service_package_uses_usd_base_and_co_ke_display_uses_kes(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $package = ServicePackage::query()->where('slug', 'launch')->firstOrFail();

        $this->assertSame('USD', $package->currency);
        $this->assertEquals(499, (float) $package->price);
        $this->assertSame('/images/remitova/website-development.jpg', $package->image_path);
        $this->assertFileExists(public_path(ltrim($package->image_path, '/')));

        $websiteService = Service::query()->where('slug', 'corporate-websites')->firstOrFail();
        $this->assertSame('/images/remitova/website-development.jpg', $websiteService->image_path);
        $this->assertFileExists(public_path(ltrim($websiteService->image_path, '/')));
        $this->assertSame('/images/remitova/cloud-hosting.jpg', Service::query()->where('slug', 'managed-vps')->value('image_path'));
        $this->assertSame('/images/remitova/cybersecurity.jpg', Service::query()->where('slug', 'penetration-testing')->value('image_path'));

        $service = Service::query()->where('is_published', true)->firstOrFail();
        $this->assertSame('USD', $service->currency);
        $this->assertGreaterThan(0, (float) $service->starting_price);

        $this->app->instance('tenant', null);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.co.ke/'));
        $this->assertSame('KES', tenant_currency());
        $this->assertStringStartsWith('KSh ', tenant_money((float) $package->price, $package->currency));
    }

    public function test_co_ke_order_creates_a_kes_invoice_from_the_usd_catalog_price(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $package = ServicePackage::query()->where('slug', 'launch')->firstOrFail();
        $tenantId = (int) DB::table('tenants')->where('slug', 'kenya')->value('id');
        $client = $this->makeClient(['tenant_id' => $tenantId]);

        $this->withServerVariables(['HTTP_HOST' => 'remitova.co.ke'])
            ->actingAs($client)
            ->post('/orders', ['package_id' => $package->id])
            ->assertRedirect('/invoices');

        $order = DB::table('remitova_orders')->where('user_id', $client->id)->latest('id')->first();
        $invoice = DB::table('remitova_invoices')->where('user_id', $client->id)->latest('id')->first();
        $instance = DB::table('remitova_service_instances')->where('user_id', $client->id)->latest('id')->first();

        $this->assertSame('KES', $order->currency);
        $this->assertSame('KES', $invoice->currency);
        $this->assertSame('KES', $instance->currency);
        $this->assertEquals(499 * 129, (float) $invoice->subtotal);
        $this->assertSame('USD', $package->fresh()->currency);
        $this->assertEquals(499, (float) $package->fresh()->price);
    }

    public function test_referral_commission_matrix_uses_service_events_and_disables_automotive_keys(): void
    {
        DB::table('sales_agent_commission_matrices')->insert([
            'event_key' => 'signup_dealer',
            'label' => 'Old dealer signup',
            'description' => 'Legacy',
            'commission_type' => 'fixed',
            'bronze_value' => 1,
            'silver_value' => 1,
            'gold_value' => 1,
            'platinum_value' => 1,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\CommissionMatrixSeeder::class);

        $this->assertDatabaseHas('sales_agent_commission_matrices', [
            'event_key' => 'service_package_first_purchase',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('sales_agent_commission_matrices', [
            'event_key' => 'signup_dealer',
            'is_active' => false,
        ]);
    }

    public function test_public_contact_form_records_a_digital_service_enquiry(): void
    {
        $this->post(route('contact.submit'), [
            'name' => 'Amina Client',
            'email' => 'amina@example.com',
            'phone' => '+254700000000',
            'subject' => 'Managed IT Support',
            'message' => 'We need support for our distributed team.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'amina@example.com',
            'subject' => 'Managed IT Support',
            'status' => 'new',
        ]);
    }

    public function test_admin_root_and_operations_require_sign_in_on_remitova_surfaces(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/remitova')->assertRedirect('/admin/login');
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/remitova');
        $this->actingAs($admin)->get('/admin/remitova')->assertOk();
    }

    public function test_remitova_integrations_hub_is_available_to_administrators(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/remitova')
            ->assertOk()
            ->assertSee('Operations health')
            ->assertSee('Core platform areas');
    }

    public function test_legacy_booking_and_account_message_routes_redirect_to_remitova_workflows(): void
    {
        $this->get('/booking/legacy-reference')->assertRedirect('/projects');
        $this->get('/request/step-1')->assertRedirect('/projects');
        $this->get('/account/messages')->assertRedirect('/login');
    }

    public function test_legacy_automotive_public_pages_are_retired_from_the_remitova_surface(): void
    {
        foreach ([
            '/cars',
            '/sell-your-car',
            '/import',
            '/financing',
            '/world-first',
            '/store/demo-showroom',
        ] as $path) {
            $this->get($path)->assertRedirect('/services');
        }

        $this->get('/services/inspections')->assertRedirect('/services');
        $this->get('/faq/financing')->assertRedirect('/knowledgebase');
        $this->getJson('/api/v1/listings')->assertStatus(410)->assertJsonPath('message', 'This legacy marketplace API has been retired. Use the Remitova service API.');
    }

    public function test_legacy_route_guard_does_not_block_transactional_email_tracking(): void
    {
        $this->get('/track/welcome/test-token.gif')
            ->assertOk()
            ->assertHeader('content-type', 'image/gif');
    }

    public function test_admin_api_credentials_vault_hides_retired_automotive_providers(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/settings/api-keys')
            ->assertOk()
            ->assertDontSee('TheCarApi')
            ->assertDontSee('Peleza');
    }

    public function test_admin_communications_targets_clients_and_it_service_providers(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/communications/bulk')
            ->assertOk()
            ->assertSee('Service Providers')
            ->assertSee('Verified Service Providers')
            ->assertDontSee('Verified Dealers');

        $this->actingAs($admin)->get('/admin/sms')
            ->assertOk()
            ->assertSee('Verified Service Providers')
            ->assertSee('Recent 200 Client Accounts')
            ->assertDontSee('All Dealers');
    }
}
