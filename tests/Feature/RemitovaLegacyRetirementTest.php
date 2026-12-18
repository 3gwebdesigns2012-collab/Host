<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemitovaLegacyRetirementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_database_explorer_excludes_retired_tables_but_keeps_it_catalog_tables(): void
    {
        $retiredTables = (new \ReflectionClass(\App\Http\Controllers\Admin\AdminSystemToolsController::class))
            ->getConstant('RETIRED_MARKETPLACE_TABLES');

        $this->assertIsArray($retiredTables);
        foreach (['listings', 'marketplace_auctions', 'import_requests', 'vehicle_offers', 'mechanic_bookings', 'agent_accompaniment_requests', 'features', 'leads', 'media', 'messages', 'reviews'] as $retiredTable) {
            $this->assertContains($retiredTable, $retiredTables);
        }
        foreach (['services', 'service_categories', 'service_packages', 'remitova_orders', 'remitova_tickets'] as $activeTable) {
            $this->assertNotContains($activeTable, $retiredTables);
        }
    }

    public function test_user_model_does_not_expose_retired_marketplace_fields(): void
    {
        $user = new \App\Models\User();
        $fillable = $user->getFillable();

        foreach ([
            'parent_dealer_id', 'loyalty_points', 'is_vip_buyer', 'trial_used_at', 'pro_trial_used_at',
            'package_override_max_listings', 'package_override_max_images', 'package_override_max_videos',
            'contacts_gated_override', 'subscription_tier',
        ] as $retiredField) {
            $this->assertNotContains($retiredField, $fillable);
        }

        $user->role = 'organization';
        $this->assertTrue($user->isOrganization());
        $user->role = 'dealer'; // legacy storage alias from existing client accounts
        $this->assertTrue($user->isOrganization());
    }

    public function test_admin_user_creation_model_excludes_retired_dealer_plan_fields(): void
    {
        $fillable = (new \App\Models\AdminUserCreation())->getFillable();

        $this->assertNotContains('dealer_tier', $fillable);
        $this->assertNotContains('package_slug', $fillable);
        $this->assertContains('user_type', $fillable);
        $this->assertContains('notes', $fillable);
    }

    public function test_country_model_no_longer_exposes_automotive_metadata(): void
    {
        $fillable = (new \App\Models\Country())->getFillable();

        foreach ([
            'plate_regex', 'drive_side', 'max_vehicle_age_years', 'emission_standard',
            'transport_authority_name', 'main_port', 'insurers_json', 'import_duty_formula_json',
        ] as $retiredField) {
            $this->assertNotContains($retiredField, $fillable);
            $this->assertArrayNotHasKey($retiredField, (new \App\Models\Country())->getCasts());
        }
    }

    public function test_country_catalog_excludes_retired_automotive_metadata(): void
    {
        $country = \App\Services\CountryContentSeederService::countriesCatalog()[0];

        foreach ([
            'plate_regex', 'drive_side', 'max_vehicle_age_years', 'emission_standard',
            'transport_authority_name', 'main_port', 'insurers_json', 'import_duty_formula_json',
        ] as $retiredField) {
            $this->assertArrayNotHasKey($retiredField, $country);
        }
    }

    public function test_country_seeder_does_not_populate_automotive_metadata(): void
    {
        $this->seed(\Database\Seeders\CountriesSeeder::class);

        $countries = \Illuminate\Support\Facades\DB::table('countries')->get([
            'plate_regex', 'drive_side', 'max_vehicle_age_years', 'emission_standard',
            'transport_authority_name', 'main_port', 'insurers_json', 'import_duty_formula_json',
        ]);
        $this->assertGreaterThan(20, $countries->count());

        foreach ($countries as $country) {
            $this->assertNull($country->plate_regex);
            $this->assertSame('', $country->drive_side);
            $this->assertSame(0, (int) $country->max_vehicle_age_years);
            $this->assertSame('', $country->emission_standard);
            $this->assertNull($country->transport_authority_name);
            $this->assertNull($country->main_port);
            $this->assertSame([], json_decode((string) $country->insurers_json, true) ?? []);
            $this->assertSame([], json_decode((string) $country->import_duty_formula_json, true) ?? []);
        }
    }

    public function test_user_types_seeder_rekeys_legacy_client_and_mechanic_roles(): void
    {
        $legacy = \App\Models\User::query()->create([
            'name' => 'Legacy IT Specialist',
            'email' => 'legacy.technical@example.com',
            'password' => bcrypt('SecurePass#2026'),
            'role' => 'mechanic',
            'county' => 'Nairobi',
            'status' => 'active',
        ]);

        $legacyOrganization = \App\Models\User::query()->create([
            'name' => 'Legacy Business Client',
            'email' => 'legacy.organization@example.com',
            'password' => bcrypt('SecurePass#2026'),
            'role' => 'dealer',
            'county' => 'Nairobi',
            'status' => 'active',
        ]);

        $legacyAssessor = \App\Models\User::query()->create([
            'name' => 'Legacy Technology Assessor',
            'email' => 'legacy.assessor@example.com',
            'password' => bcrypt('SecurePass#2026'),
            'role' => 'valuer',
            'county' => 'Nairobi',
            'status' => 'active',
        ]);
        $legacySolutionsPartner = \App\Models\User::query()->create([
            'name' => 'Legacy Solutions Partner',
            'email' => 'legacy.solutions@example.com',
            'password' => bcrypt('SecurePass#2026'),
            'role' => 'insurance_agent',
            'county' => 'Nairobi',
            'status' => 'active',
        ]);

        $this->seed(\Database\Seeders\UserTypesSeeder::class);

        $this->assertSame('technical_specialist', $legacy->fresh()->role);
        $this->assertSame('organization', $legacyOrganization->fresh()->role);
        $this->assertSame('technology_assessor', $legacyAssessor->fresh()->role);
        $this->assertSame('solutions_partner', $legacySolutionsPartner->fresh()->role);
        $this->assertDatabaseHas('user_types', ['slug' => 'technology-specialist', 'role' => 'technical_specialist']);
        $this->assertDatabaseHas('user_types', ['slug' => 'business-client', 'role' => 'organization']);
        $this->assertDatabaseHas('user_types', ['slug' => 'technology-assessor', 'role' => 'technology_assessor']);
        $this->assertDatabaseHas('user_types', ['slug' => 'solutions-partner', 'role' => 'solutions_partner']);
    }

    public function test_api_registration_creates_the_forward_facing_organization_role(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Northstar Systems',
            'email' => 'missing-org-name@example.com',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'role' => 'organization',
        ])->assertStatus(422)->assertJsonValidationErrors('organization_name');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Northstar Systems',
            'email' => 'northstar@example.com',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'role' => 'organization',
            'organization_name' => 'Northstar Systems',
        ])->assertCreated()->assertJsonPath('user.role', 'organization');

        $this->assertDatabaseHas('users', [
            'email' => 'northstar@example.com',
            'role' => 'organization',
            'organization_name' => 'Northstar Systems',
        ]);
    }

    public function test_customer_portal_routes_are_registered_under_remitova_names(): void
    {
        $this->assertTrue(Route::has('remitova.dashboard'));
        $this->assertTrue(Route::has('remitova.portal.services'));
        $this->assertTrue(Route::has('remitova.portal.projects'));
        $this->assertSame('/portal/services', route('remitova.portal.services', [], false));
    }

    public function test_replaced_demo_portal_views_are_removed_in_favor_of_remitova_workspaces(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/portal/home.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/portal/section.blade.php'));
        $this->assertFileExists(resource_path('views/remitova/dashboard.blade.php'));
        $this->assertFileExists(resource_path('views/remitova/section.blade.php'));
    }

    public function test_legacy_automotive_reads_redirect_and_writes_are_gone(): void
    {
        $this->get('/cars')->assertRedirect('/services');
        $this->post('/import')->assertStatus(410);

        // Static-hosting fallbacks must remain harmless redirects rather than stale pages.
        $carsPage = (string) file_get_contents(public_path('cars.html'));
        $importPage = (string) file_get_contents(public_path('import.html'));
        $this->assertStringContainsString('window.location.replace(\'/services\')', $carsPage);
        $this->assertStringContainsString('window.location.replace(\'/projects\')', $importPage);
        $this->assertDoesNotMatchRegularExpression('/automotive|cars for sale|vehicle importer/i', $carsPage.$importPage);
    }

    public function test_remitova_seeder_rewrites_obsolete_crawl_rules_to_the_client_portal(): void
    {
        \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(
            ['key' => 'seo.robots_txt'],
            [
                'group' => 'seo',
                'value' => "User-agent: *\nAllow: /\nDisallow: /dealer/\nDisallow: /buyer/\nSitemap: {url}/sitemap.xml\n",
                'type' => 'text',
                'is_encrypted' => false,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        app(\Database\Seeders\RemitovaSeeder::class)->normalizeRobotsRules();
        $robots = (string) \Illuminate\Support\Facades\DB::table('settings')->where('key', 'seo.robots_txt')->value('value');

        $this->assertStringContainsString('Disallow: /portal/', $robots);
        $this->assertStringNotContainsString('Disallow: /dealer/', $robots);
        $this->assertStringNotContainsString('Disallow: /buyer/', $robots);
        $this->assertStringContainsString('Sitemap: {url}/sitemap.xml', $robots);
        $this->get('/robots.txt')->assertOk()->assertDontSee('Disallow: /dealer/')->assertDontSee('Disallow: /buyer/')->assertSee('Disallow: /portal/');
    }

    public function test_adapted_it_marketing_and_trust_routes_are_not_caught_by_legacy_redirects(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);

        $this->get('/how-it-works')->assertOk()->assertSee('How Remitova Works');
        $this->get('/why-choose-us')->assertOk()->assertSee('Why Choose Remitova');
        $this->get('/testimonials')->assertOk()->assertSee('Customer feedback');
        $this->get('/press')->assertOk()->assertSee('Press & Media Kit');
    }

    public function test_legacy_affiliate_hub_routes_into_the_it_service_referral_workspace(): void
    {
        $user = \App\Models\User::query()->create([
            'name' => 'Referral Partner',
            'email' => 'referral-partner@example.com',
            'password' => bcrypt('SecurePass#2026'),
            'role' => 'organization',
            'county' => 'Nairobi',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get('/affiliate-hub')
            ->assertRedirect(route('sales-agent.dashboard'));
        $this->actingAs($user)
            ->post('/affiliate-hub/payout', ['amount_kes' => 500, 'method' => 'mpesa', 'destination' => '0712345678'])
            ->assertStatus(410);
    }

    public function test_adapted_partner_company_and_package_routes_remain_reachable(): void
    {
        $this->get('/partners')->assertOk()->assertSee('Cloud & Infrastructure');
        $this->get('/about/story')->assertOk();
        $this->get('/about/team')->assertOk();
        $this->get('/about/mission')->assertOk();
        $this->get('/contact/sales')->assertOk();
        $this->get('/contact/support')->assertOk();
        $this->get('/contact/offices')->assertOk();
        $this->get('/pricing')->assertRedirect('/packages');
        $this->get('/advertise')->assertRedirect('/services');
    }

    public function test_journey_seeder_retires_unlisted_legacy_automotive_journeys(): void
    {
        $knownLegacyId = \Illuminate\Support\Facades\DB::table('journey_templates')->insertGetId([
            'slug' => 'buyer-welcome-to-purchase',
            'name' => 'Buyer welcome and next purchase',
            'audience' => 'buyers',
            'entry_trigger' => 'user_registered',
            'supported_triggers_json' => json_encode(['vehicle_purchased']),
            'steps_json' => json_encode([['action' => 'Browse more listings']]),
            'goal_metric' => 'vehicle_sold',
            'is_active' => true,
            'enrolled_count' => 3,
            'converted_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacyId = \Illuminate\Support\Facades\DB::table('journey_templates')->insertGetId([
            'slug' => 'vehicle-buyer-nurture',
            'name' => 'Vehicle Buyer Follow-up',
            'audience' => 'buyers',
            'entry_trigger' => 'vehicle_purchased',
            'supported_triggers_json' => json_encode(['auction_won']),
            'steps_json' => json_encode([['action' => 'Ask about the car']]),
            'goal_metric' => 'vehicle_sold',
            'is_active' => true,
            'enrolled_count' => 17,
            'converted_count' => 4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\JourneyTemplatesSeeder::class);

        $this->assertDatabaseHas('journey_templates', [
            'id' => $legacyId,
            'slug' => 'retired-legacy-journey-'.$legacyId,
            'name' => 'Retired legacy journey',
            'audience' => 'retired',
            'is_active' => false,
            'enrolled_count' => 17,
            'converted_count' => 4,
        ]);
        $this->assertDatabaseHas('journey_templates', [
            'id' => $knownLegacyId,
            'slug' => 'retired-legacy-journey-'.$knownLegacyId,
            'name' => 'Retired legacy journey',
            'audience' => 'retired',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('journey_templates', [
            'slug' => 'client-welcome-to-first-service-order',
            'is_active' => true,
        ]);
    }

    public function test_automation_seeder_scrubs_legacy_rules_without_disabling_it_workflows(): void
    {
        $legacyId = \Illuminate\Support\Facades\DB::table('automation_rules')->insertGetId([
            'slug' => 'auto-custom-vehicle-follow-up',
            'name' => 'Custom vehicle buyer follow-up',
            'trigger_event' => 'auction_won',
            'conditions_json' => json_encode(['vehicle_type' => 'car']),
            'actions_json' => json_encode(['send_vehicle_listing']),
            'agent_slug' => 'dealer-churn-save',
            'priority' => 1,
            'is_active' => true,
            'executions_count' => 23,
            'last_executed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\AutomationRulesSeeder::class);

        $this->assertDatabaseHas('automation_rules', [
            'id' => $legacyId,
            'slug' => 'retired-legacy-automation-'.$legacyId,
            'name' => 'Retired legacy automation',
            'trigger_event' => 'legacy_workflow_retired',
            'is_active' => false,
            'executions_count' => 23,
        ]);
        $this->assertDatabaseHas('automation_rules', [
            'slug' => 'client-project-brief-follow-up',
            'is_active' => true,
        ]);
    }

    public function test_custom_code_snippet_seeder_retargets_compatible_scopes_and_disables_automotive_code(): void
    {
        $this->seed(\Database\Seeders\RemitovaSeeder::class);
        $db = \Illuminate\Support\Facades\DB::table('custom_code_snippets');
        $legacyId = $db->insertGetId([
            'slug' => 'legacy-car-promo',
            'name' => 'Car sale conversion tracking',
            'provider_template' => 'custom',
            'placement' => 'head',
            'page_scope' => 'listings',
            'code' => '<!-- vehicle sales pixel -->',
            'history_json' => json_encode([]),
            'sort_order' => 40,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $genericId = $db->insertGetId([
            'slug' => 'generic-listing-analytics',
            'name' => 'Analytics for service pages',
            'provider_template' => 'custom',
            'placement' => 'head',
            'page_scope' => 'listings',
            'code' => '<!-- generic analytics tag -->',
            'history_json' => json_encode([]),
            'sort_order' => 41,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(\Database\Seeders\CustomCodeSnippetsSeeder::class);

        $this->assertDatabaseHas('custom_code_snippets', [
            'id' => $legacyId,
            'name' => 'Archived legacy code snippet',
            'page_scope' => 'services',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('custom_code_snippets', [
            'id' => $genericId,
            'page_scope' => 'services',
            'is_active' => true,
        ]);
        $genericSnippet = \App\Models\CustomCodeSnippet::withoutGlobalScopes()->findOrFail($genericId);
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.com/services'));
        $this->assertTrue($genericSnippet->matchesCurrentRequest());
        $this->app->instance('request', \Illuminate\Http\Request::create('https://remitova.com/cars'));
        $this->assertFalse($genericSnippet->matchesCurrentRequest());
    }

    public function test_customer_email_sms_and_whatsapp_templates_cover_it_services(): void
    {
        $definitions = [
            \Database\Seeders\EmailTemplatesSeeder::definitions(),
            \Database\Seeders\SmsTemplatesSeeder::definitions(),
            \Database\Seeders\WhatsappTemplatesSeeder::definitions(),
        ];
        $expectedKeys = [
            ['service_order_received', 'project_brief_received', 'hosting_service_ready', 'domain_request_received'],
            ['sms_service_order', 'sms_project_brief', 'sms_hosting_ready', 'sms_domain_request'],
            ['wa_service_order', 'wa_project_brief', 'wa_hosting_ready', 'wa_domain_request'],
        ];
        $legacyCopy = '/\\b(?:automotive|vehicles?|cars?|dealerships?|showrooms?|auctions?|NTSA|KRA import|spare parts)\\b/i';

        foreach ($definitions as $index => $templates) {
            $keys = array_column($templates, 0);
            foreach ($expectedKeys[$index] as $key) {
                $this->assertContains($key, $keys);
            }
            foreach ($templates as $template) {
                $this->assertDoesNotMatchRegularExpression($legacyCopy, implode(' ', array_map('strval', $template)));
            }
        }
    }

    public function test_social_autopost_database_templates_are_rebranded_without_losing_account_credentials(): void
    {
        \App\Models\SocialAutopostSetting::createSchemaTables();
        $settingsId = \Illuminate\Support\Facades\DB::table('social_autopost_settings')->insertGetId([
            'tenant_id' => 1,
            'default_caption_template' => 'Cars for sale — {title} {url}',
            'default_hashtags' => '#KenyaCars #AutoImport',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $accountId = \Illuminate\Support\Facades\DB::table('social_autopost_accounts')->insertGetId([
            'tenant_id' => 1,
            'platform' => 'linkedin',
            'label' => 'Remitova Company Page',
            'caption_template' => 'Vehicle import offers: {title}',
            'extra_hashtags' => '#VehicleMarket #KRAImport',
            'credentials_encrypted' => 'preserve-this-secret',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        (new \Database\Seeders\RemitovaSeeder())->retireLegacyPublicContent();

        $this->assertDatabaseHas('social_autopost_settings', [
            'id' => $settingsId,
            'default_hashtags' => '#ITServices #Software #Cloud #Cybersecurity #Remitova',
        ]);
        $account = \Illuminate\Support\Facades\DB::table('social_autopost_accounts')->where('id', $accountId)->first();
        $this->assertSame('#ITServices #Software #Cloud #Cybersecurity #Remitova', $account->extra_hashtags);
        $this->assertSame('preserve-this-secret', $account->credentials_encrypted);
        $this->assertStringNotContainsString('vehicle', strtolower($account->caption_template));
    }

    public function test_existing_referral_verification_copy_is_rewritten_for_it_services(): void
    {
        $settings = \App\Models\AgentPayoutSetting::forCurrentTenant(true);
        $this->assertNotNull($settings);
        $settings->verification_fee_description_html = 'Wallet credit can buy featured listings and vehicle packages.';
        $settings->save();

        $refreshed = \App\Models\AgentPayoutSetting::forCurrentTenant(false);

        $this->assertSame(\App\Models\AgentPayoutSetting::DEFAULT_VERIFICATION_HTML, $refreshed?->verification_fee_description_html);
        $this->assertStringContainsString('digital-service promotions', strtolower((string) $refreshed?->verification_fee_description_html));
    }

    public function test_stale_factory_automotive_seo_copy_is_not_rendered(): void
    {
        $this->assertSame(
            '',
            \App\Support\SeoMetaResolver::sanitizeText('Kenya Auto Deals — Find Your Perfect Car in Kenya', 'Remitova')
        );
        $this->assertSame(
            '',
            \App\Support\SeoMetaResolver::sanitizeText('Buy, sell, compare and finance verified new, foreign-used & locally used cars across all 47 Kenyan counties with M-Pesa & KRA import duty tools.', 'Remitova')
        );
        $this->assertSame(
            'Software, cloud and cybersecurity for growing teams.',
            \App\Support\SeoMetaResolver::sanitizeText('Software, cloud and cybersecurity for growing teams.', 'Remitova')
        );
    }

    public function test_retired_legacy_domain_models_are_removed_from_runtime_code(): void
    {
        foreach ([
            'CarModel', 'Feature', 'FinancingPartner', 'ImportAuditLog', 'ImportBooking', 'ImportContract', 'ImportDocument',
            'ImportDocumentVerification', 'ImportKycCheck', 'ImportMessage', 'ImportPartner', 'ImportPayment',
            'ImportRequest', 'ImportSanctionsScreening', 'ImportSignature', 'ImportSupplier',
            'ImportTrackingEvent', 'MarketplaceAuction', 'MarketplaceAuctionBid', 'Mechanic',
            'MechanicBooking', 'MechanicReview', 'PartCompatibility', 'PartReview', 'PartsCategory',
            'PartsListing', 'PartsSupplier', 'RentalBooking', 'RentalListing', 'TradeInRequest',
            'Listing', 'Make', 'Media', 'Message', 'Lead', 'Wishlist', 'Review',
            'MultiLenderApplication', 'DealerDomain', 'DealerTheme', 'ProfessionalBooking', 'InspectionProvider', 'SavedSearch',
            'AddonSetting', 'ProfessionalSubscription', 'ProfessionalPackage', 'SubscriptionPackage', 'LoyaltyPoint', 'JobFeeWaiverCode',
        ] as $legacyModel) {
            $this->assertFileDoesNotExist(app_path('Models/'.$legacyModel.'.php'));
        }
    }

    public function test_reusable_legacy_professional_routes_redirect_to_live_it_categories(): void
    {
        $this->get('/mechanics')->assertRedirect('/professionals/type/managed-it-support');
        $this->get('/inspection')->assertRedirect('/professionals/type/quality-assurance');
        $this->get('/insurance')->assertRedirect('/professionals/type/cybersecurity');
    }

    public function test_reusable_video_categories_are_migrated_to_it_campaigns(): void
    {
        \Illuminate\Support\Facades\DB::table('video_template_categories')->updateOrInsert(
            ['slug' => 'mechanic-pro'],
            ['name' => 'Mechanic Pro', 'icon' => '🔧', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
        );

        $this->seed(\Database\Seeders\VideoTemplateCategoriesSeeder::class);

        $this->assertDatabaseHas('video_template_categories', [
            'slug' => 'managed-it-professionals',
            'name' => 'Managed IT Professionals',
            'is_active' => true,
        ]);
    }

    public function test_api_enumeration_waf_rule_replaces_the_legacy_car_scraper_rule(): void
    {
        \Illuminate\Support\Facades\DB::table('waf_custom_rules')->updateOrInsert(
            ['tenant_id' => null, 'code' => 'WAF-RATE-001'],
            [
                'name' => 'Bulk Listing Scraper Pattern',
                'category' => 'ratelimit',
                'target_field' => 'uri',
                'pattern' => '/\\/cars\\?page=[5-9]\\d{2,}/i',
                'action' => 'challenge',
                'severity' => 'warning',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->seed(\Database\Seeders\WafRulesSeeder::class);

        $rule = \Illuminate\Support\Facades\DB::table('waf_custom_rules')->whereNull('tenant_id')->where('code', 'WAF-RATE-001')->first();
        $this->assertNotNull($rule);
        $this->assertSame('High-Volume API Enumeration Pattern', $rule->name);
        $this->assertStringContainsString('api', $rule->pattern);
        $this->assertStringNotContainsString('/cars', $rule->pattern);
    }

    public function test_remitova_admin_search_destinations_exist(): void
    {
        $this->assertTrue(Route::has('admin.remitova.catalog'));
        $this->assertTrue(Route::has('admin.remitova.operations'));
    }

    public function test_seeded_it_catalog_uses_usd_base_prices(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(100, \Illuminate\Support\Facades\DB::table('services')->where('currency', 'USD')->where('is_published', true)->count());
        $this->assertGreaterThanOrEqual(12, \Illuminate\Support\Facades\DB::table('service_packages')->where('currency', 'USD')->where('is_active', true)->count());
        $this->assertGreaterThan(0, (float) \Illuminate\Support\Facades\DB::table('service_packages')->where('slug', 'business-hosting')->value('price'));

        foreach ([
            ['email', 'service_order_received'],
            ['sms', 'sms_service_order'],
            ['whatsapp', 'wa_service_order'],
        ] as [$channel, $key]) {
            $this->assertTrue(\Illuminate\Support\Facades\DB::table('career_comm_templates')->where('channel', $channel)->where('template_key', $key)->where('is_active', true)->exists(), "Expected active IT service notification {$channel}:{$key}");
        }
        foreach ([
            ['email', 'application_fee_receipt'], ['email', 'application_fee_waived'], ['email', 'application_fee_refunded'],
            ['sms', 'sms_fee_paid'], ['sms', 'sms_fee_waived'], ['sms', 'sms_fee_refunded'],
            ['whatsapp', 'wa_fee_receipt'], ['whatsapp', 'wa_fee_waived'], ['whatsapp', 'wa_fee_refunded'],
        ] as [$channel, $key]) {
            $this->assertFalse(\Illuminate\Support\Facades\DB::table('career_comm_templates')->where('channel', $channel)->where('template_key', $key)->where('is_active', true)->exists(), "Applicant-fee notification must remain disabled {$channel}:{$key}");
        }

        foreach (['application_fee_paid', 'application_fee_waived', 'application_fee_receipt', 'job_application_fee_paid', 'job_application_fee_received', 'job_application_payment_required'] as $eventKey) {
            $this->assertDatabaseMissing('notification_triggers', ['event_key' => $eventKey, 'is_active' => true]);
        }
    }

    public function test_co_ke_storefront_uses_kes_currency(): void
    {
        request()->server->set('HTTP_HOST', 'services.remitova.co.ke');
        $this->assertSame('KES', tenant_currency());
    }

    public function test_active_notification_triggers_are_it_service_oriented(): void
    {
        $this->seed(\Database\Seeders\NotificationTriggersSeeder::class);
        $serviceNotice = \Illuminate\Support\Facades\DB::table('notification_triggers')
            ->where('event_key', 'service_order_received')->first();
        $this->assertNotNull($serviceNotice);
        $this->assertTrue((bool) $serviceNotice->is_active);
        $this->assertStringContainsString('service', strtolower($serviceNotice->email_body));
        $this->assertStringContainsString('service', strtolower($serviceNotice->whatsapp_body));

        $legacyNotice = \Illuminate\Support\Facades\DB::table('notification_triggers')
            ->where('event_key', 'listing_sold')->first();
        $this->assertNotNull($legacyNotice);
        $this->assertFalse((bool) $legacyNotice->is_active);
    }

    public function test_banner_seeder_archives_old_automotive_template_slugs_and_copy(): void
    {
        $legacy = \App\Models\SalesAgentBannerTemplate::query()->create([
            'name' => 'Car Deals Promotion',
            'slug' => 'ig-square-cars',
            'theme' => 'car_deals',
            'platform' => 'instagram',
            'size_key' => '1080x1080',
            'width' => 1080,
            'height' => 1080,
            'headline' => 'Find your next car',
            'subheadline' => 'Verified vehicle deals',
            'is_active' => true,
        ]);

        $this->seed(\Database\Seeders\BannerTemplatesSeeder::class);

        $this->assertDatabaseHas('sales_agent_banner_templates', [
            'id' => $legacy->id,
            'slug' => 'retired-legacy-banner-'.$legacy->id,
            'name' => 'Archived Digital Services Creative',
            'headline' => 'Digital Services for Your Team',
            'is_active' => false,
        ]);
        $this->assertDatabaseMissing('sales_agent_banner_templates', ['slug' => 'ig-square-cars']);
    }

    public function test_fraud_rules_use_service_scoped_identifiers_and_retire_marketplace_keys(): void
    {
        $this->seed(\Database\Seeders\FraudRulesSeeder::class);

        $this->assertDatabaseHas('fraud_rules', ['code' => 'SCAM_FAKE_SERVICE_INVOICE', 'is_active' => true]);
        $this->assertDatabaseHas('fraud_rules', ['code' => 'SCAM_SUSPICIOUS_EXTERNAL_LINK', 'is_active' => true]);
        $this->assertDatabaseMissing('fraud_rules', ['code' => 'SCAM_FAKE_AUCTION_DUTY', 'is_active' => true]);
        $this->assertDatabaseMissing('fraud_rules', ['code' => 'SCAM_FAKE_ESCROW_LINK', 'is_active' => true]);
    }

    public function test_retired_personal_budget_and_partner_api_records_are_archived(): void
    {
        $this->assertFalse(Schema::hasTable('user_budgets'));
        $this->assertTrue(Schema::hasTable('retired_user_budgets'));
        $this->assertFalse(Schema::hasTable('api_clients'));
        $this->assertTrue(Schema::hasTable('retired_api_clients'));
    }
}
