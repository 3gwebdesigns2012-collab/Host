<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\Social\AppleProvider;
use App\Services\Auth\Social\Jwt;
use App\Services\Auth\SocialLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Social sign-in (Google, Facebook, Apple): the administrator's keys are stored encrypted and never returned, an
 * identity is keyed on the provider's own account id, an e-mail the provider has not verified never connects an
 * existing account, a state is single-use, a bearer token never travels in a URL, and two-factor is never skipped.
 */
final class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon', 'app.url' => 'https://netbill.test']);
        Cache::forget(AppleProvider::JWKS_CACHE_KEY);
        // No test may depend on a live provider: a request that none of the fakes below matches is an error, never a
        // silent call to Google, Meta or Apple.
        Http::preventStrayRequests();
    }

    // ------------------------------------------------------------------------------------------- helpers

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId(['name' => 'Platform Administrator', 'email' => 'admin@platform.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        return User::find($id)->createToken('test')->plainTextToken;
    }

    private function reseller(string $email, array $extra = []): int
    {
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-'.Str::lower(Str::random(6)), 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(30), 'created_at' => $now, 'updated_at' => $now]);
        $user = DB::table('users')->insertGetId(['name' => 'Eva Julius', 'email' => $email, 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now] + $extra);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $user, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        return $user;
    }

    private function connect(int $userId, string $provider, string $subject, ?string $email = null): void
    {
        DB::table('social_identities')->insert(['user_id' => $userId, 'provider' => $provider, 'provider_user_id' => $subject, 'email' => $email, 'email_verified' => true, 'display_name' => 'Eva Julius', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function switchOn(string $provider, array $fields, array $extra = []): void
    {
        app(SocialLoginService::class)->save($provider, array_merge(['enabled' => true, 'allow_registration' => true], $fields, $extra));
    }

    private function googleKeys(): array
    {
        return ['client_id' => '123.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-secret'];
    }

    private function fakeGoogle(array $profile): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token', 'token_type' => 'Bearer', 'expires_in' => 3599]),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response($profile),
        ]);
    }

    private function googleProfile(array $overrides = []): array
    {
        return array_merge(['sub' => '1087654321', 'email' => 'eva.julius@example.com', 'email_verified' => true, 'name' => 'Eva Julius', 'picture' => 'https://lh3.example/pic.jpg'], $overrides);
    }

    /** Start a sign-in and return the state the provider will echo. */
    private function beginSignIn(string $provider = 'google', string $query = ''): string
    {
        $response = $this->get('/api/auth/social/'.$provider.'/redirect'.$query);
        $response->assertStatus(302);
        parse_str((string)parse_url((string)$response->headers->get('Location'), PHP_URL_QUERY), $query);
        self::assertArrayHasKey('state', $query);
        return (string)$query['state'];
    }

    private function stateRow(string $state): object
    {
        $row = DB::table('social_auth_states')->where('token_hash', hash('sha256', $state))->first();
        self::assertNotNull($row);
        return $row;
    }

    /** Follow the callback's redirect to the page that exchanges the ticket, and return the ticket. */
    private function ticketFrom(string $location): string
    {
        self::assertStringContainsString('/auth/social/finish?ticket=', $location);
        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        return (string)$query['ticket'];
    }

    /** @return array{ec:string,ecPublic:string,rsa:resource,jwk:array<string,string>} */
    private function appleKeys(): array
    {
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($ec, 'this PHP can generate a P-256 key');
        self::assertTrue(openssl_pkey_export($ec, $ecPem));
        $rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($rsa, 'this PHP can generate an RSA key');
        $details = openssl_pkey_get_details($rsa);
        return [
            'ec' => $ecPem,
            'ecPublic' => openssl_pkey_get_details($ec)['key'],   // the public half of the P-256 key above, not the RSA one
            'rsa' => $rsa,
            'jwk' => ['kty' => 'RSA', 'kid' => 'APPLEKEY1', 'use' => 'sig', 'alg' => 'RS256', 'n' => Jwt::base64UrlEncode($details['rsa']['n']), 'e' => Jwt::base64UrlEncode($details['rsa']['e'])],
        ];
    }

    private function appleIdToken(array $keys, array $claims): string
    {
        $input = Jwt::base64UrlEncode((string)json_encode(['alg' => 'RS256', 'kid' => 'APPLEKEY1', 'typ' => 'JWT'])).'.'.Jwt::base64UrlEncode((string)json_encode($claims));
        self::assertTrue(openssl_sign($input, $signature, $keys['rsa'], OPENSSL_ALGO_SHA256));
        return $input.'.'.Jwt::base64UrlEncode($signature);
    }

    // ------------------------------------------------------------------------------------------- administrator

    public function test_nothing_is_offered_until_the_administrator_switches_a_provider_on(): void
    {
        $this->getJson('/api/auth/social/providers')->assertOk()->assertJson(['providers' => []]);
        $this->get('/login')->assertOk()->assertDontSee('Continue with Google', false);

        // Switched on without keys is still "not available": a half-configured provider must never start a sign-in.
        app(SocialLoginService::class)->save('google', ['enabled' => true, 'allow_registration' => true, 'client_id' => '', 'client_secret' => '']);
        $this->getJson('/api/auth/social/providers')->assertOk()->assertJson(['providers' => []]);
        $this->get('/api/auth/social/google/redirect')->assertRedirect('/login?social_error=unavailable');
        $this->assertSame(0, DB::table('social_auth_states')->count());
        $this->get('/api/auth/social/github/redirect')->assertStatus(404);
    }

    public function test_the_administrator_stores_the_keys_encrypted_and_they_are_never_returned(): void
    {
        $this->getJson('/api/admin/social-login')->assertStatus(401);
        $token = $this->adminToken();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/social-login/google', ['enabled' => true, 'allow_registration' => true] + $this->googleKeys());
        $response->assertOk();
        $google = collect($response->json('providers'))->keyBy('key')['google'];
        self::assertTrue($google['enabled']);
        self::assertTrue($google['configured']);
        self::assertSame('123.apps.googleusercontent.com', $google['fields'][0]['value']);
        self::assertSame('', $google['fields'][1]['value'], 'the secret is never sent back');
        self::assertTrue($google['fields'][1]['stored']);
        self::assertSame('https://netbill.test/api/auth/social/google/callback', $google['callback_url']);
        self::assertStringNotContainsString('GOCSPX-secret', $response->getContent());

        $stored = DB::table('social_providers')->where('provider', 'google')->value('secrets');
        self::assertStringNotContainsString('GOCSPX-secret', (string)$stored);
        self::assertSame(['client_secret' => 'GOCSPX-secret'], json_decode(Crypt::decryptString($stored), true));
        self::assertTrue(DB::table('audit_events')->where('event', 'platform.social_login_updated')->exists());
        self::assertStringNotContainsString('GOCSPX-secret', (string)DB::table('audit_events')->where('event', 'platform.social_login_updated')->value('metadata'));

        // An empty secret keeps the stored one; clear_secrets removes it.
        $this->putJson('/api/admin/social-login/google', ['enabled' => true, 'allow_registration' => true, 'client_id' => '123.apps.googleusercontent.com', 'client_secret' => ''])->assertOk();
        self::assertSame(['client_secret' => 'GOCSPX-secret'], json_decode(Crypt::decryptString(DB::table('social_providers')->where('provider', 'google')->value('secrets')), true));
        $this->putJson('/api/admin/social-login/google', ['enabled' => false, 'allow_registration' => true, 'client_id' => '123.apps.googleusercontent.com', 'client_secret' => '', 'clear_secrets' => true])->assertOk();
        self::assertNull(DB::table('social_providers')->where('provider', 'google')->value('secrets'));

        // A reseller token cannot read or write the keys. The token guard keeps the administrator of the requests above
        // for the rest of the test, so it has to be forgotten before another user's token is sent.
        $this->app['auth']->forgetGuards();
        $reseller = User::find($this->reseller('eva@example.com'))->createToken('web-login')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$reseller)->getJson('/api/admin/social-login')->assertStatus(403);
        $this->putJson('/api/admin/social-login/google', ['enabled' => true, 'allow_registration' => true])->assertStatus(403);
    }

    public function test_the_sign_in_page_offers_the_provider_and_the_redirect_carries_state_and_pkce(): void
    {
        $this->switchOn('google', $this->googleKeys());

        $this->get('/login')->assertOk()->assertSee('Continue with Google', false)->assertSee('/api/auth/social/google/redirect', false);
        $this->getJson('/api/auth/social/providers')->assertOk()->assertJson(['providers' => [['key' => 'google', 'label' => 'Google', 'url' => '/api/auth/social/google/redirect']]]);

        $response = $this->get('/api/auth/social/google/redirect?return_to='.rawurlencode('/reseller/billing'));
        $response->assertStatus(302);
        $location = (string)$response->headers->get('Location');
        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame('123.apps.googleusercontent.com', $query['client_id']);
        self::assertSame('https://netbill.test/api/auth/social/google/callback', $query['redirect_uri']);
        self::assertSame('openid email profile', $query['scope']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertNotEmpty($query['code_challenge']);
        self::assertNotEmpty($query['nonce']);

        $row = $this->stateRow((string)$query['state']);
        self::assertSame('state', $row->kind);
        self::assertSame('google', $row->provider);
        self::assertSame('/reseller/billing', $row->return_to);
        self::assertNull($row->consumed_at);
        // The state is stored hashed and the PKCE verifier never leaves the server.
        self::assertStringNotContainsString(json_decode((string)$row->payload, true)['code_verifier'], $location);
    }

    // ------------------------------------------------------------------------------------------- sign-in

    public function test_a_first_google_sign_in_creates_the_reseller_account_and_signs_in(): void
    {
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile());

        $state = $this->beginSignIn();
        $location = (string)$this->get('/api/auth/social/google/callback?code=4/0abc&state='.$state)->headers->get('Location');
        $ticket = $this->ticketFrom($location);

        $user = DB::table('users')->where('email', 'eva.julius@example.com')->first();
        self::assertNotNull($user);
        self::assertSame('reseller', $user->role);
        self::assertSame('Eva Julius', $user->name);
        self::assertNotNull($user->email_verified_at);
        $resellerId = (int)DB::table('reseller_members')->where('user_id', $user->id)->where('role', 'owner')->value('reseller_id');
        self::assertSame('trial', DB::table('resellers')->where('id', $resellerId)->value('status'));
        $identity = DB::table('social_identities')->where('provider', 'google')->where('provider_user_id', '1087654321')->first();
        self::assertSame((int)$user->id, (int)$identity->user_id);
        self::assertTrue((bool)$identity->email_verified);

        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['code'] === '4/0abc'
            && $request['code_verifier'] !== ''
            && $request['redirect_uri'] === 'https://netbill.test/api/auth/social/google/callback'
            && $request['client_secret'] === 'GOCSPX-secret');

        $finish = $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertOk();
        self::assertNotEmpty($finish->json('token'));
        self::assertSame('/dashboard', $finish->json('redirect'));
        self::assertStringNotContainsString((string)$finish->json('token'), $location, 'the bearer token never travels in a URL');
        self::assertTrue(DB::table('audit_events')->where('event', 'auth.social_account_created')->exists());
        self::assertTrue(DB::table('audit_events')->where('event', 'auth.social_login')->exists());
        self::assertTrue(DB::table('login_events')->where('user_id', $user->id)->where('event', 'login')->exists());

        // The ticket is single-use.
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertStatus(422);
    }

    public function test_a_known_identity_signs_in_without_creating_anything(): void
    {
        $user = $this->reseller('eva@example.com');
        $this->connect($user, 'google', '1087654321', 'eva@example.com');
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile(['email' => 'eva@example.com']));

        $state = $this->beginSignIn();
        $ticket = $this->ticketFrom((string)$this->get('/api/auth/social/google/callback?code=abc&state='.$state)->headers->get('Location'));
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertOk()->assertJson(['redirect' => '/dashboard']);

        self::assertSame(1, DB::table('users')->count());
        self::assertSame(1, DB::table('social_identities')->count());
        self::assertNotNull(DB::table('social_identities')->value('last_login_at'));
        self::assertFalse(DB::table('audit_events')->where('event', 'auth.social_account_created')->exists());
    }

    public function test_a_verified_email_connects_an_existing_account(): void
    {
        $user = $this->reseller('eva@example.com');
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile(['sub' => '999', 'email' => 'eva@example.com']));

        $state = $this->beginSignIn();
        $ticket = $this->ticketFrom((string)$this->get('/api/auth/social/google/callback?code=abc&state='.$state)->headers->get('Location'));
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertOk();

        self::assertSame(1, DB::table('users')->count());
        self::assertSame($user, (int)DB::table('social_identities')->where('provider', 'google')->where('provider_user_id', '999')->value('user_id'));
        self::assertTrue(DB::table('audit_events')->where('event', 'auth.social_linked')->exists());
    }

    public function test_an_unverified_email_never_connects_an_existing_account(): void
    {
        $this->reseller('eva@example.com');
        $this->switchOn('facebook', ['client_id' => 'fb-app', 'client_secret' => 'fb-secret']);
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'fb-token', 'token_type' => 'bearer']),
            'graph.facebook.com/*/me*' => Http::response(['id' => 'fb-1', 'name' => 'Eva Julius', 'email' => 'eva@example.com', 'picture' => ['data' => ['url' => 'https://fb.example/pic.jpg']]]),
        ]);

        $state = $this->beginSignIn('facebook');
        $this->get('/api/auth/social/facebook/callback?code=fbcode&state='.$state)->assertRedirect('/login?social_error=exists');

        // Nothing was connected, and no session was issued.
        self::assertSame(0, DB::table('social_identities')->count());
        self::assertSame(1, DB::table('users')->count());
        self::assertSame(0, DB::table('social_auth_states')->where('kind', 'login')->count());
        $this->get('/login?social_error=exists')->assertOk()->assertSee('An account already uses that email address', false);
    }

    public function test_facebook_without_an_email_cannot_sign_in(): void
    {
        $this->switchOn('facebook', ['client_id' => 'fb-app', 'client_secret' => 'fb-secret']);
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'fb-token']),
            'graph.facebook.com/*/me*' => Http::response(['id' => 'fb-1', 'name' => 'Eva Julius']),
        ]);

        $state = $this->beginSignIn('facebook');
        $this->get('/api/auth/social/facebook/callback?code=fbcode&state='.$state)->assertRedirect('/login?social_error=no_email');
        self::assertSame(0, DB::table('users')->count());
    }

    public function test_an_administrator_account_is_never_reached_through_a_provider(): void
    {
        $this->adminToken();
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile(['email' => 'admin@platform.test']));

        $state = $this->beginSignIn();
        $this->get('/api/auth/social/google/callback?code=abc&state='.$state)->assertRedirect('/login?social_error=admin');
        self::assertSame(0, DB::table('social_identities')->count());
        self::assertSame(1, DB::table('users')->count());
    }

    public function test_new_accounts_can_be_switched_off_per_provider(): void
    {
        $this->switchOn('google', $this->googleKeys(), ['allow_registration' => false]);
        $this->fakeGoogle($this->googleProfile());

        $state = $this->beginSignIn();
        $this->get('/api/auth/social/google/callback?code=abc&state='.$state)->assertRedirect('/login?social_error=registration_closed');
        self::assertSame(0, DB::table('users')->count());
    }

    public function test_a_state_cannot_be_forged_or_replayed(): void
    {
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile());

        $state = $this->beginSignIn();
        $this->get('/api/auth/social/google/callback?code=abc&state=forged')->assertRedirect('/login?social_error=expired');
        self::assertSame(0, DB::table('users')->count());

        $this->get('/api/auth/social/google/callback?code=abc&state='.$state)->assertStatus(302);
        $this->get('/api/auth/social/google/callback?code=abc&state='.$state)->assertRedirect('/login?social_error=expired');
        self::assertSame(1, DB::table('users')->count());

        // A state issued for one provider is not accepted by another.
        $this->switchOn('facebook', ['client_id' => 'fb-app', 'client_secret' => 'fb-secret']);
        $facebookState = $this->beginSignIn('facebook');
        $this->get('/api/auth/social/google/callback?code=abc&state='.$facebookState)->assertRedirect('/login?social_error=expired');
        // A callback without a code or a state is not a sign-in.
        $this->get('/api/auth/social/google/callback')->assertRedirect('/login?social_error=failed');
    }

    public function test_an_expired_state_is_refused(): void
    {
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile());
        DB::table('social_auth_states')->insert(['token_hash' => hash('sha256', 'old-state'), 'kind' => 'state', 'provider' => 'google', 'nonce' => hash('sha256', 'n'), 'payload' => json_encode(['code_verifier' => 'v']), 'expires_at' => now()->subMinute(), 'created_at' => now()->subMinutes(20)]);

        $this->get('/api/auth/social/google/callback?code=abc&state=old-state')->assertRedirect('/login?social_error=expired');
        self::assertSame(0, DB::table('users')->count());
    }

    public function test_a_cancelled_sign_in_returns_to_the_page_without_talking_to_the_provider(): void
    {
        $this->switchOn('google', $this->googleKeys());
        Http::fake();

        $state = $this->beginSignIn();
        $this->get('/api/auth/social/google/callback?error=access_denied&state='.$state)->assertRedirect('/login?social_error=cancelled');
        Http::assertNothingSent();
        self::assertSame(0, DB::table('users')->count());
    }

    public function test_a_provider_that_refuses_the_code_never_signs_anybody_in(): void
    {
        $this->switchOn('google', $this->googleKeys());
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $state = $this->beginSignIn();
        $this->get('/api/auth/social/google/callback?code=abc&state='.$state)->assertRedirect('/login?social_error=failed');
        self::assertSame(0, DB::table('users')->count());
    }

    public function test_two_factor_is_never_skipped(): void
    {
        $user = $this->reseller('eva@example.com', ['two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => json_encode([])]);
        $this->connect($user, 'google', '1087654321', 'eva@example.com');
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile(['email' => 'eva@example.com']));

        $state = $this->beginSignIn();
        $ticket = $this->ticketFrom((string)$this->get('/api/auth/social/google/callback?code=abc&state='.$state)->headers->get('Location'));
        $finish = $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertStatus(202)->assertJson(['mfa_required' => true]);

        self::assertArrayNotHasKey('token', $finish->json());
        self::assertNotEmpty($finish->json('challenge'));
        self::assertTrue(DB::table('mfa_challenges')->where('user_id', $user)->where('challenge_hash', hash('sha256', $finish->json('challenge')))->exists());
    }

    public function test_a_banned_network_cannot_finish_a_social_sign_in(): void
    {
        $user = $this->reseller('eva@example.com');
        $this->connect($user, 'google', '1087654321', 'eva@example.com');
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile(['email' => 'eva@example.com']));

        $state = $this->beginSignIn();
        $ticket = $this->ticketFrom((string)$this->get('/api/auth/social/google/callback?code=abc&state='.$state)->headers->get('Location'));
        DB::table('ip_bans')->insert(['ip_address' => '127.0.0.1', 'reason' => 'abuse', 'source' => 'manual', 'created_at' => now()]);
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertStatus(403);
    }

    public function test_only_a_path_on_this_site_is_returned_to_after_a_sign_in(): void
    {
        $this->switchOn('google', $this->googleKeys());
        $this->fakeGoogle($this->googleProfile());

        foreach (['//evil.example/steal', 'https://evil.example/', "/\\evil.example", '/login?next=1', '/auth/social/finish?ticket=x'] as $bad) {
            $state = $this->beginSignIn('google', '?return_to='.rawurlencode($bad));
            self::assertNull($this->stateRow($state)->return_to, $bad.' must not be stored');
        }

        $state = $this->beginSignIn('google', '?return_to='.rawurlencode('/reseller/billing?plan=starter'));
        $ticket = $this->ticketFrom((string)$this->get('/api/auth/social/google/callback?code=abc&state='.$state)->headers->get('Location'));
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertOk()->assertJson(['redirect' => '/reseller/billing?plan=starter']);
    }

    // ------------------------------------------------------------------------------------------- Apple

    public function test_apple_posts_the_code_back_and_its_identity_token_is_verified(): void
    {
        $keys = $this->appleKeys();
        $this->switchOn('apple', ['client_id' => 'com.example.web', 'team_id' => 'TEAM123456', 'key_id' => 'KEYID1234', 'private_key' => $keys['ec']]);
        $response = $this->get('/api/auth/social/apple/redirect');
        $response->assertStatus(302);
        parse_str((string)parse_url((string)$response->headers->get('Location'), PHP_URL_QUERY), $query);
        $state = (string)$query['state'];
        $nonce = (string)$this->stateRow($state)->nonce;
        self::assertSame('com.example.web', $query['client_id']);
        self::assertSame('form_post', $query['response_mode'], 'Apple posts the code back');
        self::assertSame('name email', $query['scope']);
        self::assertSame($nonce, $query['nonce'], 'the identity token must echo the nonce of this sign-in');

        $idToken = $this->appleIdToken($keys, ['iss' => 'https://appleid.apple.com', 'aud' => 'com.example.web', 'iat' => time(), 'exp' => time() + 600, 'sub' => '001234.abcdef', 'email' => 'eva@privaterelay.appleid.com', 'email_verified' => 'true', 'nonce' => $nonce]);
        $sent = [];
        Http::fake(function ($request) use ($idToken, $keys, &$sent) {
            if (str_contains($request->url(), '/auth/token')) { $sent = $request->data(); return Http::response(['access_token' => 'apple-token', 'id_token' => $idToken, 'token_type' => 'bearer']); }
            if (str_contains($request->url(), '/auth/keys')) { return Http::response(['keys' => [$keys['jwk']]]); }
            return Http::response([], 404);
        });

        $callback = $this->post('/api/auth/social/apple/callback', ['code' => 'apple-code', 'state' => $state, 'user' => json_encode(['name' => ['firstName' => 'Eva', 'lastName' => 'Julius'], 'email' => 'eva@privaterelay.appleid.com'])]);
        $ticket = $this->ticketFrom((string)$callback->headers->get('Location'));
        $this->postJson('/api/auth/social/finish', ['ticket' => $ticket])->assertOk();

        // The client secret Apple received is an ES256 JWT signed with the .p8 key, for this Services ID.
        [$header, $payload, $signature] = explode('.', (string)$sent['client_secret']);
        self::assertSame(['alg' => 'ES256', 'kid' => 'KEYID1234', 'typ' => 'JWT'], json_decode(Jwt::base64UrlDecode($header), true));
        $claims = json_decode(Jwt::base64UrlDecode($payload), true);
        self::assertSame('TEAM123456', $claims['iss']);
        self::assertSame('com.example.web', $claims['sub']);
        self::assertSame('https://appleid.apple.com', $claims['aud']);
        self::assertSame(1, openssl_verify($header.'.'.$payload, Jwt::joseToDer(Jwt::base64UrlDecode($signature)), openssl_pkey_get_public($keys['ecPublic']), OPENSSL_ALGO_SHA256));

        // The account came from the verified token; the name from the first authorization only.
        $user = DB::table('users')->where('email', 'eva@privaterelay.appleid.com')->first();
        self::assertNotNull($user);
        self::assertSame('Eva Julius', $user->name);
        self::assertNotNull($user->email_verified_at);
        self::assertSame('001234.abcdef', DB::table('social_identities')->where('user_id', $user->id)->value('provider_user_id'));
    }

    public function test_an_apple_identity_token_that_does_not_verify_is_refused(): void
    {
        $keys = $this->appleKeys();
        $other = $this->appleKeys();
        $this->switchOn('apple', ['client_id' => 'com.example.web', 'team_id' => 'TEAM123456', 'key_id' => 'KEYID1234', 'private_key' => $keys['ec']]);

        $idToken = '';
        Http::fake(function ($request) use (&$idToken, $keys) {
            if (str_contains($request->url(), '/auth/token')) { return Http::response(['access_token' => 'apple-token', 'id_token' => $idToken]); }
            if (str_contains($request->url(), '/auth/keys')) { return Http::response(['keys' => [$keys['jwk']]]); }
            return Http::response([], 404);
        });
        $claims = fn (string $nonce) => ['iss' => 'https://appleid.apple.com', 'aud' => 'com.example.web', 'iat' => time(), 'exp' => time() + 600, 'sub' => '001234.abcdef', 'email' => 'eva@example.com', 'email_verified' => 'true', 'nonce' => $nonce];

        // signed by somebody else
        $state = $this->beginSignIn('apple');
        $idToken = $this->appleIdToken($other, $claims((string)$this->stateRow($state)->nonce));
        $this->post('/api/auth/social/apple/callback', ['code' => 'c', 'state' => $state])->assertRedirect('/login?social_error=failed');

        // issued for another application
        $state = $this->beginSignIn('apple');
        $idToken = $this->appleIdToken($keys, ['aud' => 'com.somebody.else'] + $claims((string)$this->stateRow($state)->nonce));
        $this->post('/api/auth/social/apple/callback', ['code' => 'c', 'state' => $state])->assertRedirect('/login?social_error=failed');

        // not the nonce of this sign-in (a replayed token)
        $state = $this->beginSignIn('apple');
        $idToken = $this->appleIdToken($keys, $claims(hash('sha256', 'another sign-in')));
        $this->post('/api/auth/social/apple/callback', ['code' => 'c', 'state' => $state])->assertRedirect('/login?social_error=failed');

        // expired
        $state = $this->beginSignIn('apple');
        $idToken = $this->appleIdToken($keys, ['exp' => time() - 60] + $claims((string)$this->stateRow($state)->nonce));
        $this->post('/api/auth/social/apple/callback', ['code' => 'c', 'state' => $state])->assertRedirect('/login?social_error=failed');

        self::assertSame(0, DB::table('users')->count());
        self::assertSame(0, DB::table('social_identities')->count());
    }

    public function test_an_apple_key_pasted_without_line_breaks_is_accepted(): void
    {
        $keys = $this->appleKeys();
        $oneLine = str_replace(["\r\n", "\n"], '\\n', trim($keys['ec']));
        self::assertStringNotContainsString("\n", $oneLine);
        self::assertSame(trim($keys['ec']), trim(AppleProvider::privateKey($oneLine)));
        // a bare base64 body is wrapped
        $body = (string)preg_replace('/-----[A-Z ]+-----|\s+/', '', $keys['ec']);
        self::assertStringStartsWith('-----BEGIN PRIVATE KEY-----', AppleProvider::privateKey($body));
    }

    // ------------------------------------------------------------------------------------------- connected accounts

    public function test_a_signed_in_reseller_connects_and_disconnects_a_provider(): void
    {
        $user = $this->reseller('eva@example.com');
        $token = User::find($user)->createToken('web-login')->plainTextToken;
        $this->switchOn('google', $this->googleKeys());
        $this->withHeader('Authorization', 'Bearer '.$token);

        $this->getJson('/api/account/social')->assertOk()->assertJson(['connections' => [], 'available' => [['key' => 'google', 'label' => 'Google']]]);
        $intent = $this->postJson('/api/auth/social/link-intent', ['provider' => 'google'])->assertOk();
        parse_str((string)parse_url((string)$intent->json('url'), PHP_URL_QUERY), $query);
        self::assertSame($user, (int)$this->stateRow((string)$query['state'])->user_id);
        $this->postJson('/api/auth/social/link-intent', ['provider' => 'github'])->assertStatus(422);

        $this->fakeGoogle($this->googleProfile(['email' => 'someone.else@example.com']));
        $this->get('/api/auth/social/google/callback?code=abc&state='.$query['state'])->assertRedirect('/security?social_linked=google');
        // The provider's e-mail is irrelevant when its owner connects it: it is attached to the signed-in account.
        self::assertSame(1, DB::table('social_identities')->where('user_id', $user)->count());
        self::assertSame(1, DB::table('users')->count());

        $connections = $this->getJson('/api/account/social')->assertOk()->json('connections');
        self::assertSame('google', $connections[0]['provider']);
        self::assertSame('Google', $connections[0]['label']);
        $this->deleteJson('/api/account/social/'.$connections[0]['id'])->assertOk();
        self::assertSame(0, DB::table('social_identities')->count());
        $this->deleteJson('/api/account/social/'.$connections[0]['id'])->assertStatus(404);
        $this->getJson('/api/account/social')->assertOk()->assertJson(['connections' => []]);
    }

    public function test_a_provider_account_already_connected_elsewhere_is_not_reconnected(): void
    {
        $eva = $this->reseller('eva@example.com');
        $bob = $this->reseller('bob@example.com');
        $this->connect($eva, 'google', '1087654321', 'eva@example.com');
        $this->switchOn('google', $this->googleKeys());
        $this->withHeader('Authorization', 'Bearer '.User::find($bob)->createToken('web-login')->plainTextToken);

        $intent = $this->postJson('/api/auth/social/link-intent', ['provider' => 'google'])->assertOk();
        parse_str((string)parse_url((string)$intent->json('url'), PHP_URL_QUERY), $query);
        $this->fakeGoogle($this->googleProfile(['email' => 'bob@example.com']));
        $this->get('/api/auth/social/google/callback?code=abc&state='.$query['state'])->assertRedirect('/security?social_error=other_account');

        self::assertSame(1, DB::table('social_identities')->count());
        self::assertSame($eva, (int)DB::table('social_identities')->value('user_id'));
    }

    public function test_an_administrator_cannot_connect_a_provider(): void
    {
        $token = $this->adminToken();
        $this->switchOn('google', $this->googleKeys());
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/auth/social/link-intent', ['provider' => 'google'])->assertStatus(403);
    }

    // ------------------------------------------------------------------------------------------- password sign-in (shared session path)

    public function test_password_sign_in_still_answers_with_a_token_a_challenge_or_an_enrolment_token(): void
    {
        $this->reseller('eva@example.com');
        $this->postJson('/api/login', ['email' => 'eva@example.com', 'password' => 'correct-horse-battery'])
            ->assertOk()->assertJson(['redirect' => '/dashboard'])->assertJsonStructure(['token', 'token_type']);

        $this->reseller('twofactor@example.com', ['two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => json_encode([])]);
        $challenge = $this->postJson('/api/login', ['email' => 'twofactor@example.com', 'password' => 'correct-horse-battery'])
            ->assertStatus(202)->assertJson(['mfa_required' => true]);
        self::assertArrayNotHasKey('token', $challenge->json());

        // A workspace that makes two-factor mandatory hands out an enrolment-only token.
        $user = $this->reseller('mandatory@example.com');
        $resellerId = (int)DB::table('reseller_members')->where('user_id', $user)->value('reseller_id');
        DB::table('resellers')->where('id', $resellerId)->update(['require_2fa' => true]);
        $this->postJson('/api/login', ['email' => 'mandatory@example.com', 'password' => 'correct-horse-battery'])
            ->assertOk()->assertJson(['two_factor_enrolment_required' => true, 'redirect' => '/security']);
    }
}
