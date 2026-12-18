<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\SnapCashPayGateway;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr18ImagesSecurityPaystackChannelsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'dealer', ?string $phone = null): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::query()->create([
            'name' => ucfirst($role).' '.$suffix,
            'email' => "{$role}-{$suffix}@example.com",
            'phone' => $phone ?? '+254712'.random_int(100000, 999999),
            'password' => Hash::make('StrongPass#2026!'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'county' => 'Nairobi',
        ]);
    }

    public function test_env_and_htaccess_security_hardening_blocks_sensitive_files(): void
    {
        // Application-layer WAF guard blocks sensitive probes even on non-Apache hosts
        foreach ([
            '/.env',
            '/.env.production',
            '/.env.backup',
            '/.git/config',
            '/composer.json',
            '/artisan',
            '/dump.sql',
            '/laravel.log',
        ] as $probe) {
            $this->get($probe)->assertForbidden();
        }

        // Defense-in-depth .htaccess files exist and enforce denial rules
        foreach ([
            '.htaccess',
            'public/.htaccess',
            'public/uploads/.htaccess',
            'storage/.htaccess',
            'storage/app/public/.htaccess',
            'storage/app/private/.htaccess',
            'storage/logs/.htaccess',
            'bootstrap/cache/.htaccess',
        ] as $rel) {
            $this->assertFileExists(base_path($rel), "Missing hardened {$rel}");
        }

        $rootHt = file_get_contents(base_path('.htaccess')) ?: '';
        $this->assertStringContainsString('Require all denied', $rootHt);
        $this->assertStringContainsString('Deny from all', $rootHt);
        $this->assertStringContainsString('storage/(app|framework|logs|installed\\.lock)', $rootHt);
        $this->assertStringNotContainsString('|storage|vendor|', $rootHt);

        $deploy = file_get_contents(base_path('deploy-hostinger.sh')) ?: '';
        $this->assertStringContainsString('chmod 600 .env', $deploy);
    }

    public function test_snapcashpay_uses_resolvable_api_host_and_allows_clearing_base_url(): void
    {
        $this->seed([PaymentGatewaysSeeder::class]);
        $snap = PaymentGateway::query()->where('slug', 'snapcashpay')->firstOrFail();
        $driver = new SnapCashPayGateway();

        // Official Snap Pay API v1 hosts: sandbox -> uat.snapcashpay.com, live -> snapcashpay.com
        // (and key prefix sk_test_ / sk_live_ always selects its matching host automatically).
        $snap->environment = 'sandbox';
        $this->assertSame('https://uat.snapcashpay.com/api/v1', $driver->resolvedBaseUrl($snap));
        $snap->environment = 'production';
        $this->assertSame('https://snapcashpay.com/api/v1', $driver->resolvedBaseUrl($snap));

        // Key prefix takes priority over environment toggle (sk_test_ -> uat, sk_live_ -> live)
        $snap->setEncryptedCredentials(['api_key' => 'sk_test_demo_123', 'base_url' => '']);
        $snap->environment = 'production';
        $this->assertSame('https://uat.snapcashpay.com/api/v1', $driver->resolvedBaseUrl($snap));

        // Custom base_url overrides default and can be cleared back via Admin form
        $snap->setEncryptedCredentials(['api_key' => 'sk_live_abc', 'base_url' => 'https://custom.snapcashpay.com/api/v1']);
        $snap->save();
        $this->assertSame('https://custom.snapcashpay.com/api/v1', $driver->resolvedBaseUrl($snap->fresh()));

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(route('admin.settings.payments.gateway', $snap), [
            'name' => $snap->name,
            'environment' => 'production',
            'supported_currencies' => 'KES',
            'min_amount' => 100,
            'max_amount' => 5000000,
            'fee_percent' => 0,
            'fee_fixed_kes' => 0,
            'sort_order' => 2,
            'is_active' => 1,
            'creds' => [
                'api_key' => '', // secret stays preserved!
                'base_url' => '', // non-secret cleared!
            ],
        ])->assertRedirect();

        $fresh = $snap->fresh();
        $this->assertSame('sk_live_abc', $fresh->credential('api_key'));
        $this->assertSame('', $fresh->credential('base_url'));
        $this->assertSame('https://snapcashpay.com/api/v1', $driver->resolvedBaseUrl($fresh));
    }

}
