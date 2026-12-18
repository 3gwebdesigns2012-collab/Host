<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Support\SecurityQuestions;
use Tests\TestCase;

/**
 * Platform settings (brand/contact/copy/policy) and the sign-in fixes that depend on them:
 * - a stored hash from another algorithm (bcrypt from the admin bootstrap) must sign in, not 500;
 * - account verification uses the active platform SMS sender and falls back to e-mail when SMS cannot be handed off.
 */
final class PlatformSettingsAndAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon']);
        \App\Services\Platform\PlatformSettings::flush();
    }

    private function adminToken(bool $enrolled = true): string
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'email_verified_at' => now(),
            'two_factor_enabled' => $enrolled, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return \App\Models\User::find($id)->createToken('test')->plainTextToken;
    }

    public function test_admin_signs_in_with_a_foreign_algorithm_hash_and_it_is_upgraded(): void
    {
        $bcrypt = password_hash('correct-horse-battery', PASSWORD_BCRYPT, ['cost' => 12]);
        $id = DB::table('users')->insertGetId([
            'name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin',
            'password' => $bcrypt, 'verified_at' => now(), 'email_verified_at' => now(),
            'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // The application's own verifier refuses a bcrypt hash under argon2i (what produced the live 500) …
        try { Hash::check('correct-horse-battery', $bcrypt); $this->fail('Hash::check should refuse a foreign algorithm'); }
        catch (\RuntimeException) { $this->assertTrue(true); }
        // … while the sign-in surface accepts it and transparently upgrades the stored hash.
        $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['mfa_required' => true]);
        $stored = (string)DB::table('users')->where('id', $id)->value('password');
        self::assertStringStartsWith('$argon2i$', $stored);
        self::assertTrue(Hash::check('correct-horse-battery', $stored));
        $this->postJson('/api/admin/login', ['email' => 'owner@netbill.test', 'password' => 'wrong-password'])
            ->assertStatus(401);
    }

    public function test_verification_is_required_by_default_and_registration_delivers_code_without_a_queue_worker(): void
    {
        self::assertTrue(\App\Services\Platform\PlatformSettings::verificationRequired());
        self::assertFalse(\App\Services\Platform\PlatformSettings::value('auth', 'otp_sms_enabled', true));
        config(['queue.default' => 'database', 'services.vertext.key' => 'legacy-vertext-test-key']);
        Http::fake();
        Mail::shouldReceive('raw')->once();
        $response = $this->postJson('/api/register', [
            'name' => 'Umoja Hotspots', 'email' => 'umoja@netbill.test', 'phone' => '+254712345678',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
            'security_question' => 'first_school', 'security_answer' => 'Mangu Primary',
        ])->assertStatus(201)->assertJson(['verification_required' => true, 'redirect' => '/dashboard']);
        self::assertEmpty($response->json('token'));
        $user = DB::table('users')->where('email', 'umoja@netbill.test')->first();
        self::assertNull($user->verified_at);
        self::assertSame('first_school', $user->security_question_key);
        self::assertSame(SecurityQuestions::answerHash((int) $user->id, 'Mangu Primary'), $user->security_answer_hash);
        self::assertNotSame('Mangu Primary', $user->security_answer_hash);
        $this->assertDatabaseCount('verification_codes', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $user->id, 'event' => 'account.otp_sent']);
        Http::assertSentCount(0);
    }

    public function test_registration_sends_otp_through_the_active_africas_talking_sender(): void
    {
        \App\Services\Platform\PlatformSettings::put('auth', ['otp_sms_enabled' => true]);
        config(['queue.default' => 'database', 'services.vertext.key' => '']);
        DB::table('sms_provider_settings')->insert([
            'scope_key' => 'platform', 'provider' => 'africas_talking',
            'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'active-at-key'], JSON_THROW_ON_ERROR)),
            'enabled' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake([
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 10']], 200),
            'https://api.africastalking.com/version1/messaging' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '+254712345678', 'statusCode' => 101]]]], 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $this->postJson('/api/register', [
            'name' => 'Nairobi Hotspots', 'email' => 'nairobi@netbill.test', 'phone' => '0712 345 678',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
            'security_question' => 'first_school', 'security_answer' => 'Mangu Primary',
        ])->assertStatus(201)->assertJson(['verification_required' => true]);

        Http::assertSentCount(2);
        Http::assertSent(static fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/version1/messaging')
            && ($request['to'] ?? null) === '+254712345678');
        $this->assertDatabaseHas('sms_logs', ['provider' => 'africas_talking', 'recipient' => '+254712345678', 'status' => 'sent']);
        $this->assertDatabaseHas('audit_events', ['event' => 'account.otp_sent']);
    }

    public function test_registration_reports_when_synchronous_code_delivery_fails(): void
    {
        config(['queue.default' => 'database', 'services.vertext.key' => '']);
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('SMTP connection refused'));
        $response = $this->postJson('/api/register', [
            'name' => 'Umoja Hotspots', 'email' => 'umoja@netbill.test', 'phone' => '+254712345678',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
            'security_question' => 'first_school', 'security_answer' => 'Mangu Primary',
        ])->assertStatus(503)->assertJson(['verification_required' => true]);
        self::assertStringContainsString('could not be delivered', $response->json('message'));
        $user = DB::table('users')->where('email', 'umoja@netbill.test')->first();
        self::assertNotNull($user);
        self::assertNull($user->verified_at);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $user->id, 'event' => 'account.otp_delivery_failed']);
        self::assertSame(1, DB::table('audit_events')->where('actor_id', $user->id)->where('event', 'account.otp_delivery_failed')->count());
        $code = DB::table('verification_codes')->where('user_id', $user->id)->latest('id')->first();
        self::assertNotNull($code);
        self::assertLessThanOrEqual(time(), strtotime((string) $code->expires_at));
    }

    public function test_resend_can_retry_immediately_after_a_delivery_failure(): void
    {
        config(['queue.default' => 'database', 'services.vertext.key' => '']);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Retry owner', 'email' => 'retry@netbill.test', 'phone' => '+254712345678', 'role' => 'reseller',
            'password' => Hash::make('correct-horse-battery'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailCalls = 0;
        Mail::shouldReceive('raw')->twice()->andReturnUsing(function (...$arguments) use (&$mailCalls) {
            $mailCalls++;
            if ($mailCalls === 1) { throw new \RuntimeException('SMTP connection refused'); }
        });

        try {
            app(\App\Services\Auth\UnifiedOtpService::class)->send($userId);
            self::fail('The first delivery should fail so the resend path can be exercised.');
        } catch (\RuntimeException $error) {
            self::assertSame('SMTP connection refused', $error->getMessage());
        }

        $this->postJson('/api/otp/send', ['user_id' => $userId])->assertAccepted();

        $codes = DB::table('verification_codes')->where('user_id', $userId)->orderBy('id')->get();
        self::assertCount(2, $codes);
        self::assertLessThanOrEqual(time(), strtotime((string) $codes[0]->expires_at));
        self::assertGreaterThan(time(), strtotime((string) $codes[1]->expires_at));
        self::assertSame(2, $mailCalls);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $userId, 'event' => 'account.otp_delivery_failed']);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $userId, 'event' => 'account.otp_sent']);
    }

    public function test_admin_can_disable_registration_verification_and_new_accounts_sign_in_directly(): void
    {
        \App\Services\Platform\PlatformSettings::put('auth', ['verification_required' => false]);
        $response = $this->postJson('/api/register', [
            'name' => 'Umoja Hotspots', 'email' => 'umoja@netbill.test', 'phone' => '+254712345678',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
            'security_question' => 'first_school', 'security_answer' => 'Mangu Primary',
        ])->assertStatus(201)->assertJson(['verification_required' => false, 'redirect' => '/dashboard']);
        self::assertNotEmpty($response->json('token'));
        $user = DB::table('users')->where('email', 'umoja@netbill.test')->first();
        self::assertNotNull($user->verified_at);
        $this->postJson('/api/login', ['email' => 'umoja@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200)->assertJson(['redirect' => '/dashboard']);
    }

    public function test_verification_codes_are_enforced_only_when_the_admin_turns_them_on(): void
    {
        \App\Services\Platform\PlatformSettings::put('auth', ['verification_required' => false]);
        $userId = DB::table('users')->insertGetId(['name' => 'Legacy', 'email' => 'legacy@netbill.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/login', ['email' => 'legacy@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(200);
        \App\Services\Platform\PlatformSettings::put('auth', ['verification_required' => true]);
        config(['queue.default' => 'database', 'services.vertext.key' => '']);
        Mail::shouldReceive('raw')->once();
        $this->postJson('/api/login', ['email' => 'legacy@netbill.test', 'password' => 'correct-horse-battery'])
            ->assertStatus(403)->assertJson(['verification_required' => true]);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $userId, 'event' => 'account.otp_sent']);
    }

    public function test_settings_api_is_main_admin_only_and_validates_by_schema(): void
    {
        $this->getJson('/api/admin/settings')->assertStatus(401);
        $reseller = DB::table('users')->insertGetId(['name' => 'R', 'email' => 'r@netbill.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $resellerToken = \App\Models\User::find($reseller)->createToken('r')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $resellerToken)->getJson('/api/admin/settings')->assertStatus(403);
        // The sanctum RequestGuard memoises the resolved user inside one application instance (tests only).
        $this->app['auth']->forgetGuards();

        $token = $this->adminToken();
        $shown = $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/admin/settings')
            ->assertStatus(200)->assertJsonStructure(['settings' => ['brand', 'contact', 'auth', 'lifecycle', 'content'], 'schema', 'logo_url']);
        self::assertSame('RemitOva', $shown->json('settings.brand.name'));
        self::assertFalse($shown->json('settings.auth.otp_sms_enabled'));
        self::assertSame('boolean', $shown->json('schema.auth.otp_sms_enabled.type'));

        $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/nope', ['x' => 1])->assertStatus(404);
        $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/lifecycle', ['grace_hours' => 'soon'])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/brand', ['logo_path' => 'branding/evil.svg'])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/auth', ['otp_sms_enabled' => 'not-a-boolean'])->assertStatus(422);
        $smsEnabled = $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/auth', ['otp_sms_enabled' => true])
            ->assertStatus(200);
        self::assertTrue($smsEnabled->json('settings.auth.otp_sms_enabled'));
        self::assertTrue(\App\Services\Platform\PlatformSettings::value('auth', 'otp_sms_enabled'));

        $updated = $this->withHeader('Authorization', 'Bearer ' . $token)->putJson('/api/admin/settings/contact', ['phone' => '+254 733 000 111', 'email' => 'billing@netbill.test', 'unknown_key' => 'dropped'])
            ->assertStatus(200);
        self::assertSame('+254 733 000 111', $updated->json('settings.contact.phone'));
        self::assertSame('billing@netbill.test', \App\Services\Platform\PlatformSettings::value('contact', 'email'));
        self::assertArrayNotHasKey('unknown_key', \App\Services\Platform\PlatformSettings::get('contact'));
        self::assertSame(72, \App\Services\Platform\PlatformSettings::graceHours());
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.settings_updated', 'subject_id' => 'contact']);
    }

    public function test_public_site_logo_route_serves_the_builtin_mark_and_an_uploaded_logo(): void
    {
        $this->get('/branding/site-logo')->assertStatus(200)->assertHeader('Content-Type', 'image/svg+xml');
        $token = $this->adminToken();
        \Illuminate\Support\Facades\Storage::fake('public');
        // A real 1x1 PNG so the MIME sniff in validation passes without needing GD on the runner.
        $png = \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $this->withHeader('Authorization', 'Bearer ' . $token)->post('/api/admin/settings/logo', ['logo' => $png])
            ->assertStatus(201);
        self::assertStringStartsWith('branding/', (string)\App\Services\Platform\PlatformSettings::value('brand', 'logo_path', ''));
        $this->get('/branding/site-logo')->assertStatus(200)->assertHeader('Content-Type', 'image/png');
        // Scripted SVGs are neutralised before they are stored.
        $svg = \Illuminate\Http\UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="4" height="4"/></svg>');
        $this->withHeader('Authorization', 'Bearer ' . $token)->post('/api/admin/settings/logo', ['logo' => $svg])->assertStatus(201);
        $stored = \Illuminate\Support\Facades\Storage::disk('public')->get((string)\App\Services\Platform\PlatformSettings::value('brand', 'logo_path', ''));
        self::assertStringNotContainsString('<script', $stored);
        self::assertStringNotContainsString('onload', $stored);
        $this->withHeader('Authorization', 'Bearer ' . $token)->deleteJson('/api/admin/settings/logo')->assertStatus(200);
        self::assertSame('', \App\Services\Platform\PlatformSettings::value('brand', 'logo_path', ''));
    }
}
