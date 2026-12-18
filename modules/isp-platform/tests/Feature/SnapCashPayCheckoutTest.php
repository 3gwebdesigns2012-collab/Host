<?php
namespace Tests\Feature;

use App\Services\Payments\SnapCashPayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SnapCashPay checkout (7.05): the provider contract, and the rule that a refused request is never
 * reported as a prompt that was sent. The live portal used to answer "Payment started. Confirm the
 * mobile-money prompt" while the request had gone to a host that does not exist, so no prompt was
 * ever pushed and the customer waited for nothing.
 */
final class SnapCashPayCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const COLLECT = 'https://uat.snapcashpay.com/api/v1/collections';
    private const SANDBOX_BASE = 'https://uat.snapcashpay.com/api/v1';
    private const LIVE_BASE = 'https://snapcashpay.com/api/v1';

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $package = 0;
    private int $catalog = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa Mtaani', 'slug' => 'kahawa-mtaani', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa wifi', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->catalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'snapcashpay', 'name' => 'SnapCashPay', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->activate(['api_key' => 'sk_test_kahawa', 'webhook_secret' => 'whsec_kahawa', 'environment' => 'sandbox', 'channels' => ['mpesa', 'airtel', 'telkom']]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function activate(array $credentials): void
    {
        DB::table('reseller_payment_methods')->where('reseller_id', $this->reseller)->where('payment_method_catalog_id', $this->catalog)->delete();
        DB::table('reseller_payment_methods')->insert(['reseller_id' => $this->reseller, 'payment_method_catalog_id' => $this->catalog, 'credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)), 'enabled' => true, 'priority' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function headerOf(object $request, string $name): string
    {
        foreach ($request->headers() as $key => $values) { if (strtolower((string)$key) === $name) { return (string)($values[0] ?? ''); } }
        return '';
    }

    private function checkout(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/portal/kahawa-mtaani/checkout', array_merge(['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'snapcashpay', 'channel' => 'mpesa', 'idempotency_key' => 'scp-'.bin2hex(random_bytes(6))], $overrides));
    }

    public function test_the_client_uses_the_documented_snap_pay_api_hosts(): void
    {
        // snapcashpay.com/docs: sandbox https://uat.snapcashpay.com/api/v1 (sk_test_), live https://snapcashpay.com/api/v1 (sk_live_).
        self::assertSame(self::LIVE_BASE, SnapCashPayClient::LIVE);
        self::assertSame(self::SANDBOX_BASE, SnapCashPayClient::SANDBOX);
        self::assertSame(SnapCashPayClient::LIVE, SnapCashPayClient::baseUrl(['environment' => 'live', 'api_key' => 'sk_live_x']));
        self::assertSame(SnapCashPayClient::SANDBOX, SnapCashPayClient::baseUrl(['api_key' => 'sk_test_x']), 'sandbox is the default environment');
        self::assertSame(SnapCashPayClient::SANDBOX, SnapCashPayClient::baseUrl(['environment' => 'sandbox', 'api_key' => 'sk_test_x']));
        // Hosts saved by earlier releases (the WooCommerce "platform API" hosts answer 404 for collections) are migrated, never used as-is.
        self::assertSame(SnapCashPayClient::LIVE, SnapCashPayClient::baseUrl(['environment' => 'live', 'base_url' => 'https://api.snapcashpay.com/api/v1']));
        self::assertSame(SnapCashPayClient::SANDBOX, SnapCashPayClient::baseUrl(['environment' => 'sandbox', 'base_url' => 'https://sandbox-api.snapcashpay.com/api/v1']));
        // Support may issue a different endpoint, but only on the provider's own domain and only over HTTPS.
        self::assertSame('https://beta-api.snapcashpay.com/api/v1', SnapCashPayClient::baseUrl(['environment' => 'live', 'base_url' => 'https://beta-api.snapcashpay.com/api/v1/']));
        self::assertSame(SnapCashPayClient::LIVE, SnapCashPayClient::baseUrl(['environment' => 'live', 'base_url' => 'https://payments.example.com/api/v1']), 'a foreign host is ignored');
        self::assertSame(SnapCashPayClient::LIVE, SnapCashPayClient::baseUrl(['environment' => 'live', 'base_url' => 'http://snapcashpay.com/api/v1']), 'plain HTTP is ignored');
        // The collect body, exactly as the Merchant API documents it.
        $payload = SnapCashPayClient::collectPayload(1000, 'KES', '254712345678', 'mpesa', 'NB-ABC', 'https://netbill.test/detect.php?provider=snapcashpay&scope=kahawa', 'Kahawa wifi');
        self::assertSame(['amount' => 10, 'currency' => 'KES', 'phone' => '254712345678', 'network' => 'mpesa_ke', 'client_reference' => 'NB-ABC', 'description' => 'Kahawa wifi', 'notify_url' => 'https://netbill.test/detect.php?provider=snapcashpay&scope=kahawa'], $payload);
        self::assertSame('airtel_ke', SnapCashPayClient::collectPayload(1000, 'KES', '254712345678', 'airtel', 'NB-ABC', 'https://x.test/cb')['network']);
        self::assertNull(SnapCashPayClient::networkFor('telkom'), 'Telkom Money is not a Snap Pay network');
        self::assertTrue(SnapCashPayClient::isWholeShillings(1000));
        self::assertFalse(SnapCashPayClient::isWholeShillings(1050));
        self::assertFalse(SnapCashPayClient::isWholeShillings(50));
        self::assertSame('order-10482-attempt-1', SnapCashPayClient::idempotencyKey('order-10482-attempt-1'));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{8,64}$/', SnapCashPayClient::idempotencyKey('ref with spaces/and:colons'));
        self::assertSame('platform-invoice-7-PLAT-ABC', SnapCashPayClient::idempotencyKey('platform-invoice-7-PLAT-ABC'));
    }

    public function test_a_key_that_does_not_match_the_environment_is_refused_in_plain_words(): void
    {
        self::assertNull(SnapCashPayClient::credentialProblem(['api_key' => 'sk_live_x', 'environment' => 'live']));
        self::assertNull(SnapCashPayClient::credentialProblem(['api_key' => 'sk_test_x', 'environment' => 'sandbox']));
        self::assertStringContainsString('test key', (string)SnapCashPayClient::credentialProblem(['api_key' => 'sk_test_x', 'environment' => 'live']));
        self::assertStringContainsString('live key', (string)SnapCashPayClient::credentialProblem(['api_key' => 'sk_live_x', 'environment' => 'sandbox']));
        self::assertStringContainsString('Enter the SnapCashPay API key', (string)SnapCashPayClient::credentialProblem(['environment' => 'live']));

        $saved = $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/snapcashpay', ['credentials' => ['api_key' => 'sk_test_oops', 'webhook_secret' => 'whsec_x', 'environment' => 'live']]);
        $saved->assertStatus(422);
        self::assertSame(SnapCashPayClient::credentialProblem(['api_key' => 'sk_test_oops', 'environment' => 'live']), $saved->json('message'));
    }

    public function test_the_portal_checkout_posts_the_documented_collect_request(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['object' => 'collection', 'reference' => 'SNP-7781', 'status' => 'processing', 'amount' => '10.00', 'currency' => 'KES', 'network' => 'mpesa_ke', 'phone' => '2547******78'], 202)
            : Http::response(['message' => 'unexpected request'], 500));

        $r = $this->checkout();
        $r->assertStatus(202)->assertJsonPath('status', 'processing');
        self::assertStringContainsString('Approve the mobile-money prompt', (string)$r->json('message'));

        $sent = collect(Http::recorded())->map(static fn ($pair) => $pair[0])->first(static fn ($request) => str_contains($request->url(), '/collections'));
        self::assertNotNull($sent);
        self::assertSame(self::COLLECT, $sent->url());
        self::assertSame('Bearer sk_test_kahawa', $this->headerOf($sent, 'authorization'));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{8,64}$/', $this->headerOf($sent, 'idempotency-key'), 'POST /collections requires an Idempotency-Key');
        self::assertSame($r->json('reference'), (string)$sent['client_reference'], 'our reference travels as client_reference and comes back on every webhook');
        self::assertSame('Kahawa wifi', $sent['description']);
        self::assertSame(10, $sent['amount'], 'whole shillings, as the Merchant API takes them');
        self::assertArrayNotHasKey('amount_minor', $sent);
        self::assertSame('KES', $sent['currency']);
        self::assertSame('254712345678', $sent['phone']);
        self::assertSame('mpesa_ke', $sent['network']);
        self::assertStringEndsWith('/detect.php?provider=snapcashpay&scope=kahawa-mtaani', (string)$sent['notify_url']);

        $payment = DB::table('billing_payments')->where('reference', $r->json('reference'))->first();
        self::assertSame('processing', $payment->status);
        self::assertSame('SNP-7781', $payment->provider_reference);
        self::assertNull(json_decode((string)$payment->provider_metadata, true)['provider_error'] ?? null);
    }

    public function test_a_prompt_the_network_refused_on_creation_is_reported_as_not_sent(): void
    {
        // "A 202 with failed means the network refused the prompt."
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['object' => 'collection', 'reference' => 'SNP-7785', 'status' => 'failed', 'failure_code' => 'not_registered', 'failure_reason' => 'The number has no mobile money account on that network.', 'amount' => '10.00', 'currency' => 'KES'], 202)
            : Http::response(['message' => 'unexpected request'], 500));
        $r = $this->checkout();
        $r->assertStatus(502)->assertJsonPath('status', 'failed');
        self::assertStringContainsString('No payment prompt was sent', (string)$r->json('message'));
        self::assertStringContainsString('not_registered', (string)$r->json('message'));
        self::assertStringContainsString('no mobile money account', (string)$r->json('message'));
        $payment = DB::table('billing_payments')->where('reference', $r->json('reference'))->first();
        self::assertSame('failed', $payment->status);
        self::assertSame('SNP-7785', $payment->provider_reference);
    }

    public function test_telkom_money_and_prices_with_cents_are_refused_before_any_request(): void
    {
        Http::swap(new Factory());
        Http::fake();
        $r = $this->checkout(['channel' => 'telkom']);
        $r->assertStatus(422);
        self::assertStringContainsString('not available through SnapCashPay', (string)$r->json('message'));
        $this->getJson('/api/portal/kahawa-mtaani/packages')->assertJsonPath('channels.telkom', false)->assertJsonPath('channels.airtel', true);

        DB::table('internet_packages')->where('id', $this->package)->update(['price_minor' => 1050]);
        $r = $this->checkout();
        $r->assertStatus(422);
        self::assertStringContainsString('whole shillings', (string)$r->json('message'));
        self::assertEmpty(Http::recorded());
        self::assertSame(0, DB::table('billing_payments')->count());
    }

    public function test_a_refused_request_is_never_reported_as_a_sent_prompt(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['error' => 'validation_failed', 'message' => 'The phone field is required.', 'details' => ['phone' => ['The phone field is required.']]], 422)
            : Http::response([], 500));

        $r = $this->checkout();
        $r->assertStatus(502);
        self::assertSame('failed', $r->json('status'));
        $message = (string)$r->json('message');
        self::assertStringContainsString('No payment prompt was sent', $message);
        self::assertStringContainsString('nothing has been charged', $message);
        self::assertStringContainsString('HTTP 422', $message);
        self::assertStringContainsString('[validation_failed]', $message, 'the provider\'s error code is shown');
        self::assertStringContainsString('The phone field is required.', $message, "the provider's own reason is shown");
        self::assertStringNotContainsString('Confirm the mobile-money prompt', $message);
        self::assertArrayNotHasKey('session_token', $r->json(), 'no session is handed out for a payment that never started');

        $payment = DB::table('billing_payments')->where('reference', $r->json('reference'))->first();
        self::assertSame('failed', $payment->status);
        self::assertStringContainsString('The phone field is required.', (string)json_decode((string)$payment->provider_metadata, true)['provider_error']);
    }

    public function test_refused_credentials_are_reported_without_blaming_the_customer(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['error' => 'unauthenticated', 'message' => 'Invalid, replaced or inactive API key.'], 401)
            : Http::response([], 500));
        $r = $this->checkout();
        $r->assertStatus(502)->assertJsonPath('status', 'failed');
        self::assertStringContainsString('not accepting payments right now', (string)$r->json('message'));
        self::assertStringContainsString('nothing has been charged', strtolower((string)$r->json('message')));
        self::assertStringNotContainsString('Invalid API key', (string)$r->json('message'), 'the provider\'s reason is kept for the reseller, not shown to the customer');
        $payment = DB::table('billing_payments')->where('reference', $r->json('reference'))->first();
        self::assertSame('failed', $payment->status);
        self::assertStringContainsString('Invalid, replaced or inactive API key.', (string)json_decode((string)$payment->provider_metadata, true)['provider_error']);
    }

    public function test_a_key_that_does_not_match_the_environment_is_refused_before_any_request(): void
    {
        $this->activate(['api_key' => 'sk_test_kahawa', 'webhook_secret' => 'whsec_kahawa', 'environment' => 'live']);
        Http::swap(new Factory());
        Http::fake();
        $r = $this->checkout();
        $r->assertStatus(422);
        self::assertStringContainsString('test key', (string)$r->json('message'));
        self::assertStringContainsString('Sandbox', (string)$r->json('message'));
        self::assertEmpty(Http::recorded(), 'nothing is sent with credentials that cannot work');
        self::assertSame(0, DB::table('billing_payments')->count(), 'no payment row is opened for a request that was never made');
    }

    public function test_an_unreachable_provider_keeps_the_payment_open_for_the_callback(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['error' => 'service_unavailable', 'message' => 'Try again in a few minutes.'], 503)
            : Http::response(['message' => 'unexpected request'], 500));

        $r = $this->checkout();
        $r->assertStatus(202);
        self::assertSame('processing', $r->json('status'), 'a 5xx answer is ambiguous: the prompt may have been pushed');
        $message = (string)$r->json('message');
        self::assertStringContainsString('could not confirm', $message);
        self::assertStringContainsString('may not have been sent', $message);
        self::assertStringNotContainsString('No payment prompt was sent', $message);
        self::assertSame('processing', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('status'));

        // The provider not answering at all is just as ambiguous.
        Http::swap(new Factory());
        Http::fake(fn () => Http::failedConnection('cURL error 6: Could not resolve host: uat.snapcashpay.com'));
        $r = $this->checkout();
        $r->assertStatus(202);
        self::assertSame('processing', $r->json('status'));
        self::assertSame('processing', $r->json('status'));
        self::assertStringContainsString('could not confirm', (string)$r->json('message'));
        self::assertStringContainsString('may not have been sent', (string)$r->json('message'));
        self::assertSame('processing', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('status'));
    }

    /** Checkout with the provider accepting, so a signed callback can be matched by the provider reference. @return array{0:string,1:int} */
    private function acceptedCheckout(string $providerRef): array
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['object' => 'collection', 'reference' => $providerRef, 'status' => 'processing', 'amount' => '10.00', 'currency' => 'KES', 'network' => 'mpesa_ke'], 202)
            : Http::response(['message' => 'unexpected request'], 500));
        $r = $this->checkout();
        $r->assertStatus(202);
        return [(string)$r->json('reference'), (int)DB::table('billing_payments')->where('reference', $r->json('reference'))->value('id')];
    }

    /** A delivery exactly as Snap Pay sends it: X-Snap-Signature (sha256=<hex> of the raw body), X-Snap-Signature-V2 (t=…,v1=…) and X-Snap-Event-Id. */
    private function signedCallback(array $event, string $signature = '', string $eventId = '', array $extraHeaders = []): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'x-snap-signature' => $signature] + $extraHeaders;
        if ($eventId !== '') { $headers['x-snap-event-id'] = $eventId; }
        return $this->call('POST', '/api/webhooks/snapcashpay?provider=snapcashpay&scope=kahawa-mtaani', [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    /** The v2 header Snap Pay recommends: t=<unix seconds>,v1=<hex HMAC-SHA256 of t "." rawBody>. */
    private function v2(string $body, string $secret, ?int $t = null): string
    {
        $t ??= time();
        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret);
    }

    /** Snap Pay's webhook envelope: data is the collection object; `reference` is Snap Pay's, `client_reference` ours. */
    private function paymentEvent(string $type, string $providerRef, string $ourReference, array $data = []): array
    {
        return ['event' => $type, 'event_id' => 'evt-'.bin2hex(random_bytes(6)), 'created_at' => now()->toIso8601String(), 'occurred_at' => now()->toIso8601String(), 'api_version' => '2026-11-19', 'livemode' => false,
            'merchant' => ['code' => 'MRC-KAHAWA', 'name' => 'Kahawa Mtaani'], 'data' => array_merge(['object' => 'collection', 'reference' => $providerRef, 'client_reference' => $ourReference, 'status' => 'processing', 'event_status' => 'processing', 'amount' => '10.00', 'currency' => 'KES', 'network' => 'mpesa_ke', 'network_receipt' => null, 'failure_code' => null, 'failure_reason' => null], $data)];
    }

    public function test_a_signed_success_callback_activates_only_a_payment_for_the_exact_amount(): void
    {
        [$reference, $paymentId] = $this->acceptedCheckout('SNP-7781');
        $session = DB::table('client_sessions')->where('billing_payment_id', $paymentId)->first();
        self::assertSame('pending', $session->status);

        // payment.processing: the prompt is on the phone (nothing to activate)
        $event = $this->paymentEvent('payment.processing', 'SNP-7781', $reference);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-proc', ['x-snap-signature-v2' => $this->v2($body, 'whsec_kahawa')])->assertStatus(202)->assertJson(['received' => true]);
        self::assertSame('processing', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
        self::assertSame('pending', DB::table('client_sessions')->where('id', $session->id)->value('status'));

        // A short payment is never credited
        $event = $this->paymentEvent('payment.succeeded', 'SNP-7781', $reference, ['status' => 'succeeded', 'event_status' => 'succeeded', 'amount' => '9.00']);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-short')->assertStatus(202);
        self::assertSame('processing', DB::table('billing_payments')->where('id', $paymentId)->value('status'), 'a short payment is never credited');
        self::assertSame('pending', DB::table('client_sessions')->where('id', $session->id)->value('status'));

        // The exact amount, signed the recommended way (v2 only): the session goes active
        $event = $this->paymentEvent('payment.succeeded', 'SNP-7781', $reference, ['status' => 'succeeded', 'event_status' => 'succeeded', 'network_receipt' => 'SGH7XK2M9Q']);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, '', 'evt-paid', ['x-snap-signature' => '', 'x-snap-signature-v2' => $this->v2($body, 'whsec_kahawa')])->assertStatus(202);
        self::assertSame('succeeded', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
        self::assertSame('active', DB::table('client_sessions')->where('id', $session->id)->value('status'));
        self::assertNotNull(DB::table('client_sessions')->where('id', $session->id)->value('paid_until'));

        // The same event delivered again is acknowledged and changes nothing
        $this->signedCallback($event, '', 'evt-paid', ['x-snap-signature' => '', 'x-snap-signature-v2' => $this->v2($body, 'whsec_kahawa')])->assertStatus(202);
        self::assertSame('succeeded', DB::table('billing_payments')->where('id', $paymentId)->value('status'));

        // A reversal after success revokes the session
        $reversal = $this->paymentEvent('payment.reversed', 'SNP-7781', $reference, ['status' => 'reversed', 'event_status' => 'reversed']); $body = json_encode($reversal, JSON_THROW_ON_ERROR);
        $this->signedCallback($reversal, hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-rev')->assertStatus(202);
        self::assertSame('reversed', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
        self::assertSame('revoked', DB::table('client_sessions')->where('id', $session->id)->value('status'));
    }

    public function test_an_expired_prompt_that_is_approved_late_is_still_honoured(): void
    {
        // Snap Pay: "expired is not final: always let succeeded replace it", and a late answer may also fail.
        [$reference, $paymentId] = $this->acceptedCheckout('SNP-7786');
        $session = DB::table('client_sessions')->where('billing_payment_id', $paymentId)->first();
        $expired = $this->paymentEvent('payment.expired', 'SNP-7786', $reference, ['status' => 'expired', 'event_status' => 'expired', 'failure_code' => 'not_approved', 'late_approval_possible' => true]);
        $body = json_encode($expired, JSON_THROW_ON_ERROR);
        $this->signedCallback($expired, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-exp')->assertStatus(202);
        self::assertSame('expired', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
        self::assertSame('revoked', DB::table('client_sessions')->where('id', $session->id)->value('status'));

        $late = $this->paymentEvent('payment.succeeded', 'SNP-7786', $reference, ['status' => 'succeeded', 'event_status' => 'succeeded']);
        $body = json_encode($late, JSON_THROW_ON_ERROR);
        $this->signedCallback($late, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-late')->assertStatus(202);
        self::assertSame('succeeded', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
        self::assertSame('active', DB::table('client_sessions')->where('id', $session->id)->value('status'));

        // A failure that lands after an expiry is applied too
        [$reference2, $paymentId2] = $this->acceptedCheckout('SNP-7787');
        $expired2 = $this->paymentEvent('payment.expired', 'SNP-7787', $reference2, ['status' => 'expired', 'event_status' => 'expired']); $body = json_encode($expired2, JSON_THROW_ON_ERROR);
        $this->signedCallback($expired2, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-exp-2')->assertStatus(202);
        $failed2 = $this->paymentEvent('payment.failed', 'SNP-7787', $reference2, ['status' => 'failed', 'event_status' => 'failed', 'failure_code' => 'insufficient_funds']); $body = json_encode($failed2, JSON_THROW_ON_ERROR);
        $this->signedCallback($failed2, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-fail-2')->assertStatus(202);
        self::assertSame('failed', DB::table('billing_payments')->where('id', $paymentId2)->value('status'));
    }

    public function test_an_unsigned_or_missigned_callback_is_refused(): void
    {
        [$reference, $paymentId] = $this->acceptedCheckout('SNP-7782');
        $event = $this->paymentEvent('payment.succeeded', 'SNP-7782', $reference, ['status' => 'succeeded', 'event_status' => 'succeeded']);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, 'sha256='.hash_hmac('sha256', $body, 'another-secret'))->assertStatus(401);
        $this->signedCallback($event, hash_hmac('sha256', 'forged', 'whsec_kahawa'))->assertStatus(401);
        $this->signedCallback($event, '')->assertStatus(401);
        $this->signedCallback($event, '', '', ['x-snap-signature' => '', 'x-snap-signature-v2' => $this->v2($body, 'another-secret')])->assertStatus(401);
        $this->signedCallback($event, '', '', ['x-snap-signature' => '', 'x-snap-signature-v2' => $this->v2($body, 'whsec_kahawa', time() - 400)])->assertStatus(401, 'older than 5 minutes is a replay');
        // During a signing-secret roll every webhook carries two v1 values: either may match.
        $t = time();
        $this->signedCallback($event, '', '', ['x-snap-signature' => '', 'x-snap-signature-v2' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_new').',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_kahawa')])->assertStatus(202);
        self::assertSame('succeeded', DB::table('billing_payments')->where('id', $paymentId)->value('status'));
    }

    public function test_a_success_callback_without_an_amount_is_verified_with_the_provider(): void
    {
        [$reference, $paymentId] = $this->acceptedCheckout('SNP-7783');
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections/SNP-7783')
            ? Http::response(['object' => 'collection', 'reference' => 'SNP-7783', 'client_reference' => $reference, 'amount' => '10.00', 'currency' => 'KES', 'status' => 'succeeded'], 200)
            : Http::response(['message' => 'unexpected request'], 500));
        $event = $this->paymentEvent('payment.succeeded', 'SNP-7783', $reference, ['status' => 'succeeded', 'event_status' => 'succeeded']);
        unset($event['data']['amount'], $event['data']['currency']);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-noamount')->assertStatus(202);
        $lookups = collect(Http::recorded())->map(static fn ($pair) => $pair[0])->filter(static fn ($request) => str_contains($request->url(), '/collections/SNP-7783'));
        self::assertCount(1, $lookups);
        self::assertSame('https://uat.snapcashpay.com/api/v1/collections/SNP-7783', $lookups->first()->url());
        self::assertSame('Bearer sk_test_kahawa', $this->headerOf($lookups->first(), 'authorization'), 'the lookup uses the reseller\'s own key');
        self::assertSame('succeeded', DB::table('billing_payments')->where('id', $paymentId)->value('status'));

        // No amount anywhere: nothing is credited and the row is left for expiry or reconciliation.
        [$reference2, $paymentId2] = $this->acceptedCheckout('SNP-7784');
        Http::swap(new Factory());
        Http::fake(fn () => Http::failedConnection('cURL error 28: connection timeout'));
        $event = $this->paymentEvent('payment.succeeded', 'SNP-7784', $reference2, ['status' => 'succeeded', 'event_status' => 'succeeded']);
        unset($event['data']['amount'], $event['data']['currency']);
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $this->signedCallback($event, 'sha256='.hash_hmac('sha256', $body, 'whsec_kahawa'), 'evt-noamount-2')->assertStatus(202);
        self::assertSame('processing', DB::table('billing_payments')->where('id', $paymentId2)->value('status'));
        self::assertSame('pending', DB::table('client_sessions')->where('billing_payment_id', $paymentId2)->value('status'));
    }

    public function test_the_reseller_connection_test_reports_the_providers_own_reason(): void
    {
        // Wrong key: the check must say so instead of reporting a reachable host.
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/balance')
            ? Http::response(['error' => 'unauthenticated', 'message' => 'Invalid, replaced or inactive API key.'], 401)
            : Http::response([], 500));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/payment-methods/snapcashpay/test');
        $r->assertStatus(200);
        self::assertFalse($r->json('ok'));
        self::assertFalse($r->json('authenticated'));
        self::assertSame('sandbox', $r->json('environment'));
        self::assertSame(self::SANDBOX_BASE, $r->json('host'), 'the test reports which provider API answered');
        self::assertStringContainsString('Invalid, replaced or inactive API key.', (string)$r->json('message'));
        self::assertStringContainsString('HTTP 401', (string)$r->json('reason'));

        // Right key: the wallet check passes and the message says which API answered.
        $this->activate(['api_key' => 'sk_live_kahawa', 'webhook_secret' => 'whsec_kahawa', 'environment' => 'live']);
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/balance')
            ? Http::response(['currency' => 'KES', 'balance_minor' => 125000, 'balance' => '1250.00', 'balances' => [['currency' => 'KES', 'balance' => '1250.00', 'available' => '1250.00'], ['currency' => 'UGX', 'balance' => '0.00', 'available' => '0.00']]], 200)
            : Http::response([], 500));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/payment-methods/snapcashpay/test');
        self::assertTrue($r->json('ok'));
        self::assertTrue($r->json('authenticated'));
        self::assertSame('live', $r->json('environment'));
        self::assertSame(self::LIVE_BASE, $r->json('host'));
        self::assertStringContainsString('Credentials accepted', (string)$r->json('message'));
    }

    public function test_a_test_key_on_the_live_environment_fails_the_connection_test_without_a_request(): void
    {
        Http::swap(new Factory());
        Http::fake();
        $this->activate(['api_key' => 'sk_test_kahawa', 'webhook_secret' => 'whsec_kahawa', 'environment' => 'live']);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/payment-methods/snapcashpay/test');
        self::assertFalse($r->json('ok'));
        self::assertFalse($r->json('authenticated'));
        self::assertStringContainsString('test key', (string)$r->json('message'));
        self::assertEmpty(Http::recorded(), 'nothing is sent with credentials that cannot work');
    }

    public function test_the_reseller_balance_button_gets_the_wallets_or_the_providers_own_reason_never_a_bare_500(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/balance')
            ? Http::response(['currency' => 'KES', 'balance_minor' => 125000, 'balance' => '1250.00', 'balances' => [['currency' => 'KES', 'balance' => '1250.00', 'available' => '1000.00'], ['currency' => 'UGX', 'balance' => '0.00', 'available' => '0.00']]], 200)
            : Http::response(['message' => 'unexpected request'], 500));
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/snapcashpay/balance');
        $r->assertStatus(200)->assertJsonPath('currency', 'KES')->assertJsonPath('balances.0.available', '1000.00');
        $balanceCall = collect(Http::recorded())->map(static fn ($pair) => $pair[0])->first(static fn ($request) => str_contains($request->url(), '/balance'));
        self::assertNotNull($balanceCall);
        self::assertSame(self::SANDBOX_BASE.'/balance', $balanceCall->url());
        self::assertSame('Bearer sk_test_kahawa', $this->headerOf($balanceCall, 'authorization'));

        // The provider refuses the key: a readable JSON error, not a bare 500.
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/balance')
            ? Http::response(['error' => 'unauthenticated', 'message' => 'Invalid, replaced or inactive API key.'], 401)
            : Http::response(['message' => 'unexpected request'], 500));
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/snapcashpay/balance');
        $r->assertStatus(502)->assertJsonPath('error', 'snapcashpay_unavailable')->assertJsonPath('environment', 'sandbox')->assertJsonPath('host', self::SANDBOX_BASE);
        self::assertStringContainsString('HTTP 401', (string)$r->json('message'));
        self::assertStringContainsString('Invalid, replaced or inactive API key.', (string)$r->json('message'));

        // The provider is down or unreachable: 503 with a reason, still never a bare 500.
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/balance') ? Http::response(['error' => 'service_unavailable', 'message' => 'Try again in a few minutes.'], 503) : Http::response([], 500));
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/snapcashpay/balance');
        $r->assertStatus(503)->assertJsonPath('error', 'snapcashpay_unavailable');
        Http::swap(new Factory());
        Http::fake(fn () => Http::failedConnection('cURL error 6: Could not resolve host: uat.snapcashpay.com'));
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/snapcashpay/balance');
        $r->assertStatus(503)->assertJsonPath('error', 'snapcashpay_unavailable');
        self::assertStringContainsString('could not be reached', (string)$r->json('message'));

        // A key that cannot work on the chosen environment is refused in plain words before any request.
        $this->activate(['api_key' => 'sk_live_kahawa', 'webhook_secret' => 'whsec_kahawa', 'environment' => 'live']);
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/snapcashpay', ['credentials' => ['api_key' => 'sk_live_kahawa', 'environment' => 'sandbox', 'webhook_secret' => 'whsec_kahawa']]);
        self::assertSame(422, $r->status(), $r->content());
        self::assertStringContainsString('live key', (string)$r->json('message'));
    }
}
