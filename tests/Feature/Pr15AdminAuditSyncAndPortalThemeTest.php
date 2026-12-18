<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\DeploymentUpgradeService;
use Database\Seeders\PaymentGatewaysSeeder;
use Database\Seeders\SettingsAndCmsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Pr15AdminAuditSyncAndPortalThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role = 'admin', array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => ucfirst($role).' Tester',
            'email' => $role.'-'.uniqid().'@remitova.test',
            'password' => bcrypt('Secret#12345'),
            'role' => $role,
            'phone' => '+254712000111',
            'county' => 'Nairobi',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ], $overrides));
    }

    public function test_payment_gateways_console_includes_snapcashpay_and_sync_preserves_existing_keys(): void
    {
        $admin = $this->makeUser('admin');
        $this->seed(PaymentGatewaysSeeder::class);

        // Simulate an older live DB missing SnapCashPay while M-Pesa already has live credentials saved
        $mpesa = PaymentGateway::query()->where('slug', 'mpesa')->firstOrFail();
        $mpesa->setEncryptedCredentials(['consumer_key' => 'LIVE_SECRET_KEY_KEEP_ME']);
        $mpesa->save();

        PaymentGateway::query()->where('slug', 'snapcashpay')->delete();
        $this->assertDatabaseMissing('payment_gateways', ['slug' => 'snapcashpay']);

        $this->actingAs($admin)
            ->post(route('admin.system-health.sync-all'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payment_gateways', ['slug' => 'snapcashpay']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'mpesa']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'intasend']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'paystack']);

        // Confirm existing M-Pesa secret was NOT overwritten
        $mpesa->refresh();
        $this->assertSame('LIVE_SECRET_KEY_KEEP_ME', $mpesa->getDecryptedCredentials()['consumer_key'] ?? null);

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'payments']))
            ->assertOk()
            ->assertSee('SnapCashPay')
            ->assertSee('M-Pesa')
            ->assertSee('IntaSend')
            ->assertSee('Paystack');
    }

    public function test_legacy_ai_providers_route_renders_full_26_plus_core_and_143_total_models(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->post(route('admin.settings.ai.sync'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $coreCount = AiProvider::query()->where('slug', 'not like', 'p7-%')->count();
        $totalCount = AiProvider::query()->count();

        $this->assertGreaterThanOrEqual(26, $coreCount);
        $this->assertGreaterThanOrEqual(140, $totalCount);

        // Legacy /admin/settings/ai-providers MUST now show full 26+ core providers (not legacy 5!)
        $this->actingAs($admin)
            ->get(route('admin.settings.ai'))
            ->assertOk()
            ->assertDontSee('15-Provider')
            ->assertSee($coreCount.' Core Providers')
            ->assertSee('DeepSeek')
            ->assertSee('Groq')
            ->assertSee('OpenRouter')
            ->assertSee('Ollama');

        // Primary hub route + search & scope filters
        $this->actingAs($admin)
            ->get(route('admin.settings.ai.hub', ['scope' => 'core', 'q' => 'deepseek']))
            ->assertOk()
            ->assertSee('DeepSeek');

        $this->actingAs($admin)
            ->get(route('admin.settings.ai.hub', ['scope' => 'part7']))
            ->assertOk()
            ->assertSee('Part 7 Catalog');
    }

    public function test_legacy_settings_tabs_show_modern_console_bridges(): void
    {
        $this->seed(SettingsAndCmsSeeder::class);
        $this->seed(PaymentGatewaysSeeder::class);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'payments']))
            ->assertOk()
            ->assertSee('Open Payments &amp; SnapCashPay', false)
            ->assertSee('SnapCashPay Ready');

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'ai_providers']))
            ->assertOk()
            ->assertSee('Open 26+ AI Providers')
            ->assertSee('143 Model Catalog');

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'integrations']))
            ->assertOk()
            ->assertSee('Open 155+ Integrations');

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'feature_toggles']))
            ->assertOk()
            ->assertSee('Flags &amp; Kill Switches', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'api_credentials']))
            ->assertOk()
            ->assertSee('API Scopes');
    }

    public function test_deployment_upgrade_service_backfills_partial_tables_non_destructively(): void
    {
        $admin = $this->makeUser('admin');

        // Simulate partially populated production DB with an admin-customized package price
        DB::table('subscription_packages')->insert([
            'name' => 'Legacy Marketplace Plan',
            'slug' => 'bronze',
            'package_type' => 'subscription',
            'price_kes' => 9999,
            'description' => 'Legacy marketplace subscription for vehicle listings.',
            'features_json' => json_encode(['vehicle listings']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Only 1 AI provider present (legacy partial table)
        AiProvider::query()->create([
            'slug' => 'openai',
            'name' => 'OpenAI Custom Label',
            'driver' => 'openai_compatible',
            'base_url' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
            'priority' => 1,
            'is_active' => true,
            'is_default' => true,
        ]);

        $hash = DeploymentUpgradeService::computeMigrationsHash();
        $this->assertSame(40, strlen($hash));

        $this->actingAs($admin)
            ->post(route('admin.system-health.sync-all'))
            ->assertRedirect()
            ->assertSessionHas('success');

        // Backfilled gateways (incl. SnapCashPay)
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'snapcashpay']);
        $this->assertGreaterThanOrEqual(4, PaymentGateway::query()->count());

        // Backfilled 26 core + 117 Part 7 AI models, preserving admin's OpenAI row
        $this->assertGreaterThanOrEqual(140, AiProvider::query()->count());
        $this->assertSame('OpenAI Custom Label', AiProvider::query()->where('slug', 'openai')->value('name'));

        // Legacy automotive plan rows are archived, while the USD-base IT catalog stays active.
        $this->assertDatabaseHas('subscription_packages', [
            'slug' => 'bronze', 'name' => 'Retired legacy plan', 'is_active' => 0,
        ]);
        $this->assertGreaterThanOrEqual(12, DB::table('service_packages')->where('currency', 'USD')->where('is_active', true)->count());

        // Public partner API-client records are retired; Remitova API credentials use scoped secrets.
        $this->assertTrue(Schema::hasTable('remitova_api_credentials'));
        $this->assertDatabaseCount('remitova_api_credentials', 0);
        $this->assertGreaterThanOrEqual(150, DB::table('integration_clients')->count());
        $this->assertGreaterThanOrEqual(21, DB::table('api_scopes')->where('is_active', true)->count());
        $this->assertGreaterThanOrEqual(22, DB::table('feature_flags')->count());
        // Automotive search metadata is intentionally not generated for the IT services platform.
        $this->assertDatabaseCount('listing_field_definitions', 0);
        $this->assertDatabaseCount('search_synonyms', 0);
    }

    public function test_system_health_shows_live_table_audit_matrix(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.system-health.index'))
            ->assertOk()
            ->assertSee('Core Feature &amp; Reference Table Audit', false)
            ->assertSee('payment_gateways')
            ->assertSee('ai_providers')
            ->assertSee('service_packages')
            ->assertDontSee('subscription_packages')
            ->assertSee('integration_clients')
            ->assertSee('Migrate &amp; Sync All Missing Reference Data', false);
    }

    public function test_legacy_package_console_redirects_to_the_it_service_catalog(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get('/admin/settings/packages')
            ->assertRedirect('/admin/remitova/catalog');
    }

    public function test_public_admin_and_client_workspaces_use_remitova_service_content(): void
    {
        $this->seed(SettingsAndCmsSeeder::class);
        $admin = $this->makeUser('admin');
        $client = $this->makeUser('user');
        $organization = $this->makeUser('dealer'); // preserved storage alias for organization accounts

        $this->get('/')
            ->assertOk()
            ->assertSee('Remitova')
            ->assertSee('Digital Services');

        $this->actingAs($admin)
            ->get('/admin/remitova')
            ->assertOk()
            ->assertSee('Operations health');

        $this->actingAs($client)
            ->get(route('remitova.dashboard'))
            ->assertOk()
            ->assertSee('Secure client workspace')
            ->assertSee('My services');

        $this->actingAs($client)
            ->get(route('remitova.portal.services'))
            ->assertOk()
            ->assertSee('Find the right expertise.');

        // Organization accounts use the same digital-service workspace, not a dealer portal.
        $this->actingAs($organization)
            ->get(route('remitova.dashboard'))
            ->assertOk()
            ->assertSee('Secure client workspace')
            ->assertSee('My services');
    }
}
