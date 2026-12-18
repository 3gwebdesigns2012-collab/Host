<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Full-application Hostinger deployment & HTTP-500 audit suite.
 * Exercises zero closure routes, Sanctum personal_access_tokens, queue tables,
 * Remitova service API surfaces, branded error templates, email views,
 * and every static GET route across public, client, partner, and admin roles.
 */
class HostingerReadinessAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_application_routes_can_be_cached_and_cleared(): void
    {
        $this->assertSame(0, Artisan::call('route:cache'));
        $this->assertSame(0, Artisan::call('route:clear'));
    }

    public function test_sanctum_and_queue_support_tables_exist_and_api_auth_works(): void
    {
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        $this->assertTrue(Schema::hasTable('failed_jobs'));
        $this->assertTrue(Schema::hasTable('job_batches'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertTrue(Schema::hasTable('cache'));
        $this->assertTrue(Schema::hasTable('jobs'));

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Mobile Audit Buyer',
            'email' => 'mobile-audit@example.test',
            'phone' => '+254712345678',
            'password' => 'StrongPass#2026!',
            'password_confirmation' => 'StrongPass#2026!',
            'role' => 'user',
        ]);
        $register->assertStatus(201);
        $token = $register->json('token');
        $this->assertNotEmpty($token, 'Sanctum register should return bearer token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'mobile-audit@example.test',
            'password' => 'StrongPass#2026!',
        ]);
        $login->assertOk();
    }

    public function test_retired_marketplace_http_endpoints_are_replaced_by_it_service_surfaces(): void
    {
        foreach ([
            '/import/start', '/import/request/step-1', '/cars/budget-under-1m', '/cars/luxury',
            '/cars/price/1m-2m', '/cars/price/500k-1.5m', '/cars/make/toyota',
            '/cars/county/nairobi', '/cars/body-type/suv', '/cars/year/2020',
        ] as $legacyPath) {
            $this->get($legacyPath)->assertRedirect('/services');
        }

        foreach (['/api/v1/listings', '/api/v1/import/stages', '/api/v1/auctions/lots'] as $legacyApiPath) {
            $this->getJson($legacyApiPath)->assertStatus(410);
        }
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('platform', 'Remitova');
        $this->getJson('/api/v1/remitova/health')->assertOk();
        $this->getJson('/api/v1/remitova/openapi.json')->assertOk();
    }

    public function test_branded_error_and_email_views_compile_without_database_errors(): void
    {
        foreach (['403', '404', '419', '500', '503'] as $code) {
            $html = view("errors.{$code}", ['exception' => null])->render();
            $this->assertStringContainsString($code, $html);
        }

        foreach ([
            'emails.account-verification-otp',
            'emails.package-expiry',
            'emails.password-reset',
            'emails.trigger-generic',
        ] as $mailView) {
            $this->assertTrue(view()->exists($mailView), "Missing mail view {$mailView}");
        }
    }

    public function test_all_static_get_web_routes_return_zero_http_500_for_guest_and_admin(): void
    {
        $admin = User::query()->where('role', 'admin')->first();
        if (! $admin) {
            $admin = User::query()->create([
                'name' => 'Audit Super Admin',
                'email' => 'audit-admin@example.test',
                'phone' => '+254700000001',
                'password' => Hash::make('AdminPass#2026!'),
                'role' => 'admin',
                'status' => 'active',
                'is_verified' => true,
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'account_verified_at' => now(),
            ]);
        }

        $skipPrefixes = [
            'livewire',
            'sanctum',
            'auth/google',
            'auth/facebook',
            'auth/apple',
            'up',
            'install',
            'logout',
            'admin/settings/export',
            'admin/audit-log/export',
            'admin/leads/export',
        ];

        $guestErrors = [];
        $adminErrors = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = ltrim($route->uri(), '/');
            if (str_contains($uri, '{') || str_starts_with($uri, 'api/') || str_starts_with($uri, '_')) {
                continue;
            }
            $skip = false;
            foreach ($skipPrefixes as $prefix) {
                if ($uri === $prefix || str_starts_with($uri, $prefix.'/')) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            $url = '/'.$uri;

            if (! str_starts_with($uri, 'admin') && ! str_starts_with($uri, 'dealer') && ! str_starts_with($uri, 'buyer')) {
                $res = $this->get($url);
                if ($res->getStatusCode() >= 500) {
                    $ex = $res->exception ? (' ['.$res->exception->getMessage().' @ '.basename($res->exception->getFile()).':'.$res->exception->getLine().']') : '';
                    $guestErrors[] = "{$url} => {$res->getStatusCode()}{$ex}";
                }
            }

            if (str_starts_with($uri, 'admin')) {
                $res = $this->actingAs($admin)->get($url);
                if ($res->getStatusCode() >= 500 || $res->getStatusCode() === 403 || $res->getStatusCode() === 404) {
                    $ex = $res->exception ? (' ['.$res->exception->getMessage().' @ '.basename($res->exception->getFile()).':'.$res->exception->getLine().']') : '';
                    $adminErrors[] = "{$url} => {$res->getStatusCode()}{$ex}";
                }
            }
        }

        $this->assertSame([], $guestErrors, 'Public GET routes returned 5xx: '.implode('; ', $guestErrors));
        $this->assertSame([], $adminErrors, 'Admin GET routes returned 403/404/5xx: '.implode('; ', $adminErrors));
    }

    public function test_organization_and_client_dashboard_routes_return_zero_http_500(): void
    {
        $buyer = User::query()->create([
            'name' => 'Audit Client',
            'email' => 'audit-client@example.test',
            'phone' => '+254700000002',
            'password' => Hash::make('ClientPass#2026!'),
            'role' => 'user',
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $dealer = User::query()->create([
            'name' => 'Audit Organization',
            'email' => 'audit-organization@example.test',
            'phone' => '+254700000003',
            'password' => Hash::make('OrganizationPass#2026!'),
            'role' => 'dealer',
            'organization_name' => 'Audit Technology Organization',
            'slug' => 'audit-technology-organization',
            'status' => 'active',
            'is_verified' => true,
            'kyc_status' => 'verified',
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $errors = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = ltrim($route->uri(), '/');
            if (str_contains($uri, '{')) {
                continue;
            }
            if (str_starts_with($uri, 'buyer')) {
                $res = $this->actingAs($buyer)->get('/'.$uri);
                if ($res->getStatusCode() >= 500 || $res->getStatusCode() === 404) {
                    $ex = $res->exception ? (' ['.$res->exception->getMessage().' @ '.basename($res->exception->getFile()).':'.$res->exception->getLine().']') : '';
                    $errors[] = "BUYER /{$uri} => {$res->getStatusCode()}{$ex}";
                }
            }
            if (str_starts_with($uri, 'dealer/')) {
                $res = $this->actingAs($dealer)->get('/'.$uri);
                if ($res->getStatusCode() >= 500 || $res->getStatusCode() === 404) {
                    $ex = $res->exception ? (' ['.$res->exception->getMessage().' @ '.basename($res->exception->getFile()).':'.$res->exception->getLine().']') : '';
                    $errors[] = "DEALER /{$uri} => {$res->getStatusCode()}{$ex}";
                }
            }
        }

        $this->assertSame([], $errors, 'Client/Organization GET routes failed: '.implode('; ', $errors));
    }
}
