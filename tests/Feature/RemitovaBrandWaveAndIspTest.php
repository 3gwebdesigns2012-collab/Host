<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Brand wave (TLD-aware footer), logo redesign assets and the ISP control
 * centre's self-service integration settings.
 */
class RemitovaBrandWaveAndIspTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::query()->create([
            'tenant_id' => 1, 'name' => 'Wave Admin', 'email' => 'wave-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
    }

    public function test_footer_wave_renders_kenya_flag_colours_on_co_ke(): void
    {
        config(['app.url' => 'https://remitova.co.ke']);

        // Wave-unique markers: theme-head also prints #bb0000 for the country bar,
        // so assert the footer wave's own path data and band fills.
        $this->get('/')->assertOk()
            ->assertSee('q180,-22')
            ->assertSee('fill="#bb0000"', false); // escape=false: attribute quotes must match literally
    }

    public function test_footer_wave_renders_general_brand_colours_on_other_tlds(): void
    {
        config(['app.url' => 'https://remitova.example.com']);
        // Explicit admin override wins over the automatic TLD/country detection.
        Setting::setValue('brand.footer_wave', 'general', 'brand', 'string');
        Setting::clearCache();

        $this->get('/')->assertOk()
            ->assertSee('q180,-22')
            ->assertSee('fill="#211d4c"', false)
            ->assertDontSee('fill="#bb0000"', false);
    }

    public function test_footer_wave_override_forces_kenya_colours_off_the_ke_tld(): void
    {
        config(['app.url' => 'https://remitova.example.com']);
        Setting::setValue('brand.footer_wave', 'kenya', 'brand', 'string');
        Setting::clearCache();

        $this->get('/')->assertOk()
            ->assertSee('q180,-22')
            ->assertSee('fill="#bb0000"', false);
    }

    public function test_redesigned_logo_assets_exist_and_are_referenced(): void
    {
        $assets = [
            'public/images/logos/remitova-logo.png',
            'public/images/logos/remitova-logo-dark.png',
            'public/images/logos/remitova-logo.svg',
            'public/images/logos/remitova-favicon.svg',
        ];
        foreach ($assets as $asset) {
            $this->assertFileExists($asset);
            $this->assertGreaterThan(400, (int) filesize($asset), $asset.' should not be an empty stub');
        }

        $this->get('/')->assertOk()
            ->assertSee('/images/logos/remitova-logo.png')
            ->assertSee('/images/logos/remitova-favicon.svg');
    }

    public function test_isp_integration_settings_save_and_drive_the_service_client(): void
    {
        $secret = str_repeat('isp-secret-', 5);
        $this->actingAs($this->makeAdmin())
            ->post('/admin/remitova/isp/settings', [
                'base_url' => 'https://isp.example.test/isp',
                'shared_secret' => $secret,
            ])
            ->assertRedirect(route('admin.remitova.isp'));

        $this->assertDatabaseHas('settings', ['key' => 'isp.base_url']);
        $this->assertDatabaseHas('settings', ['key' => 'isp.shared_secret']);

        $client = app(RemitovaIspClient::class);
        $this->assertSame('https://isp.example.test/isp', $client->baseUrl());
        $this->assertSame($secret, $client->sharedSecret());
        $this->assertTrue($client->isConfigured());
    }

    public function test_isp_client_defaults_to_the_same_host_isp_mount_without_environment(): void
    {
        config([
            'app.url' => 'https://remitova.co.ke',
            'services.remitova_isp.base_url' => null,
            'services.remitova_isp.shared_secret' => null,
        ]);

        $client = app(RemitovaIspClient::class);
        $this->assertSame('https://remitova.co.ke/isp', $client->baseUrl());
        $this->assertFalse($client->isConfigured(), 'a shared secret is mandatory before any service call');
        $this->assertSame('', $client->sharedSecret());
    }

    public function test_isp_control_centre_offers_the_connect_form_when_the_service_is_unreachable(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get('/admin/remitova/isp')
            ->assertOk()
            ->assertSee('Connect the ISP platform')
            ->assertSee('shared secret');
    }
}
