<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeploymentUpgradeService;
use App\Services\Payments\PaymentGatewayManager;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr16ComprehensiveFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'buyer'): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::query()->create([
            'name' => ucfirst($role).' User '.$suffix,
            'email' => "{$role}-{$suffix}@example.com",
            'phone' => '+254712'.random_int(100000, 999999),
            'password' => Hash::make('StrongPass#2026!'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'county' => 'Nairobi',
        ]);
    }

    public function test_admin_dashboard_redirects_to_remitova_and_client_portal_shows_it_services(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('user');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect('/admin/remitova');
        $this->actingAs($admin)->get('/admin/remitova')->assertOk()->assertSee('Operations health');

        $this->actingAs($buyer)->get(route('remitova.dashboard'))
            ->assertOk()
            ->assertSee('Secure client workspace')
            ->assertSee('My services');
    }

    public function test_status_page_is_public_and_available_to_clients_and_admins(): void
    {
        $buyer = $this->makeUser('user');
        $admin = $this->makeUser('admin');

        // Public status is intentionally available without exposing operational controls.
        $this->get('/status')->assertOk();
        $this->get('/Status')->assertRedirect('/status');
        $this->actingAs($buyer)->get('/status')->assertOk();
        $this->actingAs($admin)->get('/status')->assertOk();
    }

    public function test_ai_assistant_and_security_checkboxes_persist_checked_state_after_save(): void
    {
        $admin = $this->makeUser('admin');

        // 1. Save AI Assistant global policy with BOTH checkboxes ticked
        $this->actingAs($admin)->post(route('admin.settings.ai.global'), [
            'assistant_name' => 'Remitova Digital Assistant',
            'budget_alert_percent' => 80,
            'rate_limit_per_min' => 30,
            'assistant_enabled' => '1',
            'auto_fallback_enabled' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue(Setting::getBool('ai.assistant_enabled', false));
        $this->assertTrue(Setting::getBool('ai.auto_fallback_enabled', false));

        $aiHtmlChecked = $this->actingAs($admin)->get(route('admin.settings.ai'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="assistant_enabled"[^>]*checked/', $aiHtmlChecked);
        $this->assertMatchesRegularExpression('/name="auto_fallback_enabled"[^>]*checked/', $aiHtmlChecked);

        // 2. Untick assistant_enabled, keep auto_fallback_enabled ticked
        $this->actingAs($admin)->post(route('admin.settings.ai.global'), [
            'assistant_name' => 'Remitova Digital Assistant',
            'budget_alert_percent' => 80,
            'rate_limit_per_min' => 30,
            'auto_fallback_enabled' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertFalse(Setting::getBool('ai.assistant_enabled', true));
        $this->assertTrue(Setting::getBool('ai.auto_fallback_enabled', false));

        $aiHtmlMixed = $this->actingAs($admin)->get(route('admin.settings.ai'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="assistant_enabled"[^>]*checked/', $aiHtmlMixed);
        $this->assertMatchesRegularExpression('/name="auto_fallback_enabled"[^>]*checked/', $aiHtmlMixed);

        // 3. Same boolean persistence check on Admin Security settings page
        Setting::setValue('security.require_2fa_admin', '1', 'security', 'boolean');
        Setting::setValue('security.password_require_symbol', '1', 'security', 'boolean');
        Setting::setValue('security.waf_enabled', '0', 'security', 'boolean');

        $secHtml = $this->actingAs($admin)->get(route('admin.settings.security'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="require_2fa_admin"[^>]*checked/', $secHtml);
        $this->assertMatchesRegularExpression('/name="password_require_symbol"[^>]*checked/', $secHtml);
        $this->assertDoesNotMatchRegularExpression('/name="waf_enabled"[^>]*checked/', $secHtml);
    }

}
