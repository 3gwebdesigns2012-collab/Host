<?php
namespace Tests\Feature;

use App\Services\Sms\PlatformSmsProviderSelector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PlatformSmsProvidersTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Platform Administrator', 'email' => 'sms-admin@netbill.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'email_verified_at' => now(),
            'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return \App\Models\User::find($id)->createToken('platform-sms-test')->plainTextToken;
    }

    private function provider(string $scope, string $provider, array $credentials, bool $active): void
    {
        DB::table('sms_provider_settings')->insert([
            'scope_key' => $scope,
            'provider' => $provider,
            'credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            'enabled' => true,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_platform_admin_can_activate_one_or_both_configured_providers(): void
    {
        $token = $this->adminToken();
        $this->provider('platform', 'vertext', ['api_key' => 'vertext-test-key'], true);
        $this->provider('platform', 'africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-test-key'], false);
        $this->provider('reseller:12', 'vertext', ['api_key' => 'reseller-key'], true);

        $this->withToken($token)->postJson('/api/admin/sms/active-sender', [
            'providers' => ['vertext', 'africas_talking'],
        ])->assertOk()->assertJson([
            'active_senders' => ['vertext', 'africas_talking'],
            'active_sender' => null,
            'selection_mode' => 'random',
        ]);

        $this->assertDatabaseHas('sms_provider_settings', ['scope_key' => 'platform', 'provider' => 'vertext', 'is_active' => true]);
        $this->assertDatabaseHas('sms_provider_settings', ['scope_key' => 'platform', 'provider' => 'africas_talking', 'is_active' => true]);
        // Platform routing changes must not alter a reseller's own sender preference.
        $this->assertDatabaseHas('sms_provider_settings', ['scope_key' => 'reseller:12', 'provider' => 'vertext', 'is_active' => true]);

        $this->withToken($token)->postJson('/api/admin/sms/active-sender', [
            'providers' => ['africas_talking'],
        ])->assertOk()->assertJson([
            'active_senders' => ['africas_talking'],
            'active_sender' => 'africas_talking',
            'selection_mode' => 'single',
        ]);

        $this->assertDatabaseHas('sms_provider_settings', ['scope_key' => 'platform', 'provider' => 'vertext', 'is_active' => false]);
        $this->assertDatabaseHas('sms_provider_settings', ['scope_key' => 'platform', 'provider' => 'africas_talking', 'is_active' => true]);
    }

    public function test_platform_provider_selection_randomizes_across_only_active_platform_senders(): void
    {
        $this->provider('platform', 'vertext', ['api_key' => 'vertext-test-key'], true);
        $this->provider('platform', 'africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-test-key'], true);
        $this->provider('reseller:12', 'vertext', ['api_key' => 'reseller-key'], true);

        $selector = app(PlatformSmsProviderSelector::class);
        $selected = [];
        for ($i = 0; $i < 64; $i++) {
            $selected[] = $selector->randomActivePlatformSender()?->provider;
        }

        self::assertEqualsCanonicalizing(['vertext', 'africas_talking'], array_values(array_unique($selected)));

        DB::table('sms_provider_settings')->where('scope_key', 'platform')->where('provider', 'africas_talking')->update(['is_active' => false]);
        for ($i = 0; $i < 10; $i++) {
            self::assertSame('vertext', $selector->randomActivePlatformSender()?->provider);
        }
    }

    public function test_admin_balance_check_returns_clear_results_for_both_configured_providers(): void
    {
        $token = $this->adminToken();
        $this->provider('platform', 'vertext', ['api_key' => 'vertext-test-key'], true);
        $this->provider('platform', 'africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-test-key'], false);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 'KES 42.50'], 200),
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 18.25']], 200),
        ]);

        $this->withToken($token)->getJson('/api/admin/sms/balance')->assertOk()
            ->assertJsonPath('providers.0.provider', 'vertext')
            ->assertJsonPath('providers.0.name', 'Vertext')
            ->assertJsonPath('providers.0.configured', true)
            ->assertJsonPath('providers.0.active', true)
            ->assertJsonPath('providers.0.status', 'success')
            ->assertJsonPath('providers.0.balance', 'KES 42.50')
            ->assertJsonPath('providers.1.provider', 'africas_talking')
            ->assertJsonPath('providers.1.name', "Africa's Talking")
            ->assertJsonPath('providers.1.configured', true)
            ->assertJsonPath('providers.1.active', false)
            ->assertJsonPath('providers.1.status', 'success')
            ->assertJsonPath('providers.1.balance', 'KES 18.25')
            ->assertJsonStructure(['checked_at']);

        Http::assertSentCount(2);
    }

    public function test_balance_failure_for_one_provider_does_not_hide_the_other_balance(): void
    {
        $token = $this->adminToken();
        $this->provider('platform', 'vertext', ['api_key' => 'vertext-test-key'], true);
        $this->provider('platform', 'africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-test-key'], true);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['message' => 'unavailable'], 503),
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 7.00']], 200),
        ]);

        $this->withToken($token)->getJson('/api/admin/sms/balance')->assertOk()
            ->assertJsonPath('providers.0.status', 'error')
            ->assertJsonPath('providers.0.balance', null)
            ->assertJsonPath('providers.1.status', 'success')
            ->assertJsonPath('providers.1.balance', 'KES 7.00');
    }
}
