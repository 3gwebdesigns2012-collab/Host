<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Services\Auth\TotpService;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSettings::flush();
    }

    private function admin(array $attrs = []): int
    {
        return DB::table('users')->insertGetId($attrs + [
            'name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'email_verified_at' => now(),
            'two_factor_enabled' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_admin_login_page_is_separate_from_the_shared_login(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Administrator sign in')->assertSee('/api/admin/login');
        $this->get('/login')->assertOk()->assertDontSee('/api/admin/login');
        $this->get('/admin/mfa')->assertOk()->assertSee('Two-factor');
    }

    public function test_main_admin_is_rejected_on_the_shared_login_and_accepted_on_admin_login(): void
    {
        $this->admin();
        $this->postJson('/api/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(403)->assertJson(['admin_login' => true]);

        // Default: two-factor is the owner's own choice — e-mail + password opens the console directly.
        $response = $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['two_factor_enabled' => false, 'redirect' => '/admin']);
        self::assertArrayHasKey('token', $response->json());
        self::assertArrayNotHasKey('two_factor_enrolment_required', $response->json(), 'no forced enrolment by default');

        // Only when "Require administrator two-factor" is switched on does the same account go through enrolment first.
        PlatformSettings::put('auth', ['admin_2fa_required' => true]);
        $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['two_factor_enrolment_required' => true, 'redirect' => '/admin/mfa']);
    }

    public function test_admin_enables_two_factor_for_the_account_and_then_signs_in_with_a_code(): void
    {
        $id = $this->admin(['two_factor_enabled' => false]);
        $token = $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])->assertStatus(200)->json('token');

        // Self-service from the console's Security page: generate a secret, confirm the authenticator code.
        PlatformSettings::put('brand', ['name' => 'Zuri Networks']);
        $setup = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/auth/2fa/setup')->assertStatus(200)->assertJson(['issuer' => 'Zuri Networks']);
        $this->assertDatabaseHas('users', ['id' => $id, 'two_factor_enabled' => false]);
        $code = app(TotpService::class)->at((string)$setup->json('secret'), intdiv(time(), 30));
        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/auth/2fa/confirm', ['code' => $code])
            ->assertStatus(200)->assertJson(['enabled' => true]);
        $this->assertDatabaseHas('users', ['id' => $id, 'two_factor_enabled' => true]);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $id, 'event' => 'security.2fa_enabled']);
        $this->app['auth']->forgetGuards();

        // From now on this administrator is challenged at sign-in, even though two-factor is not mandatory.
        $login = $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['mfa_required' => true, 'redirect' => '/admin/mfa']);
        $this->postJson('/api/auth/2fa/verify', ['challenge' => $login->json('challenge'), 'code' => $code])
            ->assertStatus(200)->assertJson(['redirect' => '/admin']);

        // Turning it off again needs the current code.
        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/auth/2fa/disable', ['code' => '000000'])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/auth/2fa/disable', ['code' => $code])->assertStatus(200)->assertJson(['enabled' => false]);
        $this->assertDatabaseHas('users', ['id' => $id, 'two_factor_enabled' => false, 'two_factor_secret' => null]);
        $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['redirect' => '/admin']);
    }

    public function test_non_admin_accounts_cannot_use_admin_login(): void
    {
        DB::table('users')->insert(['name' => 'Reseller', 'email' => 'reseller@netbill.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/admin/login', ['email' => 'reseller@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(401)->assertJson(['message' => 'Invalid administrator email or password']);
    }

    public function test_admin_console_apis_require_two_factor_only_when_the_platform_setting_is_on(): void
    {
        // Default (two-factor optional): a freshly bootstrapped admin without 2FA can use the console APIs.
        $id = $this->admin(['two_factor_enabled' => false]);
        $token = \App\Models\User::find($id)->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/summary')->assertStatus(200);

        // Setting on: console APIs must refuse and point to enrolment.
        PlatformSettings::put('auth', ['admin_2fa_required' => true]);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/summary')
            ->assertStatus(403)->assertJson(['two_factor_required' => true]);

        // An admin that has already enrolled 2FA can use the console APIs.
        // (Guards are memoised per application instance inside the test harness; production requests are isolated processes.)
        $this->app['auth']->forgetGuards();
        $enrolled = $this->admin(['email' => 'enrolled@netbill.test', 'two_factor_enabled' => true]);
        $token2 = \App\Models\User::find($enrolled)->createToken('test-2')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token2)->getJson('/api/admin/summary')->assertStatus(200);
    }

    public function test_session_probe_reports_the_redirect_for_both_policies(): void
    {
        $id = $this->admin(['two_factor_enabled' => false]);
        $token = \App\Models\User::find($id)->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/session')
            ->assertStatus(200)->assertJson(['two_factor_enabled' => false, 'two_factor_required' => false, 'redirect' => '/admin']);

        PlatformSettings::put('auth', ['admin_2fa_required' => true]);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/session')
            ->assertStatus(200)->assertJson(['two_factor_enabled' => false, 'two_factor_required' => true, 'redirect' => '/admin/mfa']);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/summary')->assertStatus(403)->assertJson(['two_factor_required' => true]);

        DB::table('users')->where('id', $id)->update(['two_factor_enabled' => true]);
        // Guard instances are memoised per application instance in tests; reset so the next request re-reads the row.
        $this->app['auth']->forgetGuards();
        $token2 = \App\Models\User::find($id)->createToken('test-2')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token2)->getJson('/api/admin/summary')->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token2)->getJson('/api/admin/session')->assertStatus(200)->assertJson(['redirect' => '/admin']);
    }

    public function test_first_login_enrolment_token_can_only_reach_two_factor_endpoints(): void
    {
        PlatformSettings::put('auth', ['admin_2fa_required' => true]); // enrolment tokens only exist while two-factor is mandatory
        $id = $this->admin(['two_factor_enabled' => false]);
        $login = $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])->assertStatus(200)->json();
        $enrolToken = $login['token'];
        self::assertTrue($login['two_factor_enrolment_required']);

        // Allowed: session probe (reports enrolment state) and 2FA setup.
        $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->getJson('/api/admin/session')->assertStatus(200)->assertJson(['two_factor_enabled' => false]);
        $setup = $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->postJson('/api/auth/2fa/setup');
        $setup->assertStatus(200);

        // Blocked: console data, account password/tokens, reseller APIs.
        $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->getJson('/api/admin/summary')->assertStatus(403);
        $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->postJson('/api/account/password', ['current_password' => 'x', 'password' => 'yyyyyyyyyyyy', 'password_confirmation' => 'yyyyyyyyyyyy'])->assertStatus(403);
        $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->getJson('/api/account/tokens')->assertStatus(403);
        $this->withHeader('Authorization', 'Bearer ' . $enrolToken)->getJson('/api/reseller/workspaces')->assertStatus(403);
        unset($id);
    }

    public function test_reseller_tokens_are_forbidden_on_admin_console_apis(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'Reseller', 'email' => 'reseller2@netbill.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $token = \App\Models\User::find($id)->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/summary')->assertStatus(403);
    }
}
