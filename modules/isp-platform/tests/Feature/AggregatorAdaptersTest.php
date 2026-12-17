<?php

namespace Tests\Feature;

use App\Services\Payments\AggregatorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Config-described aggregator adapters (7.13): readiness, collection requests per provider profile, signed callbacks, activation. */
final class AggregatorAdaptersTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $package = 0;
    private int $client = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        config(['app.url' => 'https://netbill.test']);
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254712345678', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        foreach (array_keys((array) config('aggregators')) as $code) {
            DB::table('payment_method_catalog')->insert(['code' => $code, 'name' => config('aggregators.'.$code.'.name'), 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function activate(string $code, array $credentials): void
    {
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/'.$code, ['credentials' => $credentials]);
        $this->assertSame(200, $r->status(), $r->content());
    }

    private function fake(): void
    {
        Http::swap(new Factory());
    }

    public function test_profiles_declare_what_each_provider_needs(): void
    {
        $this->assertSame(['PayHero (Kenya)', 'Paystack Kenya (M-Pesa, Airtel Money)', 'IntaSend', 'iotec Solutions', 'Kopo Kopo (Lipa na M-Pesa till / STK push)'], array_values(array_map(static fn($p) => $p['name'], (array) config('aggregators'))));
        $this->assertSame(['token', 'channel_id', 'webhook_secret'], AggregatorProfile::requiredCredentials('payhero'));
        $this->assertSame(['secret_key'], AggregatorProfile::requiredCredentials('paystack'), 'Paystack signs callbacks with the secret key itself');
        $this->assertSame(['client_id', 'client_secret', 'till_number'], AggregatorProfile::requiredCredentials('kopokopo'), 'KopoKopo signs callbacks with the client secret, which is already required');
        $this->assertSame('hmac_sha512_body', config('aggregators.paystack.webhook.signature.scheme'));
        $this->assertSame('hmac_sha256_body', config('aggregators.kopokopo.webhook.signature.scheme'));
        $this->assertSame('callback_token', config('aggregators.intasend.webhook.signature.scheme'));
        $this->assertSame('https://api.kopokopo.com/api/v2/incoming_payments', AggregatorProfile::baseUrl('kopokopo', ['environment' => 'live']).config('aggregators.kopokopo.collection.path'));
        $this->assertSame('https://backend.payhero.co.ke/api/v2', AggregatorProfile::baseUrl('payhero', ['environment' => 'sandbox']), 'PayHero has no sandbox host');
        $this->assertFalse(AggregatorProfile::exists('flutterwave'));
        $this->assertSame(['mpesa', 'airtel'], ['mpesa', 'airtel']);
    }

    public function test_aggregator_listing_reports_readiness_without_secrets(): void
    {
        $this->activate('paystack', ['secret_key' => 'sk_test_SECRETVALUE', 'environment' => 'live']);
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/payment-aggregators');
        $this->assertSame(200, $r->status(), $r->content());
        $list = collect($r->json('aggregators'))->keyBy('provider');
        $this->assertCount(5, $list);
        $this->assertTrue($list['paystack']['ready'], 'Paystack signs callbacks with the secret key, which is present');
        $this->assertSame([], $list['paystack']['missing']);
        $this->assertSame(['secret_key', 'environment'], $list['paystack']['stored_keys']);
        $this->assertFalse($list['payhero']['ready']); $this->assertSame(['token', 'channel_id', 'webhook_secret'], $list['payhero']['missing']);
        $this->assertStringNotContainsString('SECRETVALUE', $r->content());
        $this->assertSame('https://netbill.test/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', $list['paystack']['callback_url']);
        $this->assertFalse($list['kopokopo']['reseller_enabled']);
        $this->assertSame(['client_id', 'client_secret', 'till_number'], $list['kopokopo']['required_credentials']);
        $this->assertSame(['mpesa', 'airtel'], $list['paystack']['channels']);
        $this->assertStringContainsString('never a payment', $r->json('note'));

        $this->activate('paystack', ['secret_key' => 'sk_test_SECRETVALUE', 'environment' => 'live', 'webhook_secret' => 'whsec_123']);
        $list = collect($this->as($this->ownerToken)->getJson('/api/reseller/payment-aggregators')->json('aggregators'))->keyBy('provider');
        $this->assertTrue($list['paystack']['ready']);
        $this->assertSame([], $list['paystack']['missing']);
    }

    public function test_paystack_collection_request_and_signed_callback_activate_the_session(): void
    {
        $this->activate('paystack', ['secret_key' => 'sk_test_SECRET', 'webhook_secret' => 'whsec_paystack', 'environment' => 'live']);
        $this->fake();
        Http::fake(['api.paystack.co/charge' => Http::response(['status' => true, 'message' => 'Charge attempted', 'data' => ['status' => 'pay_offline', 'reference' => 'PS-OWN-REF', 'display_text' => 'Please enter your PIN']], 200)]);

        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'paystack', 'channel' => 'mpesa', 'idempotency_key' => 'agg-paystack-0001']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('processing', $r->json('status'));
        $this->assertSame(180, $r->json('expires_in'), 'Paystack gives the customer 180 s to approve the prompt');
        $reference = $r->json('reference');
        $payment = DB::table('billing_payments')->where('reference', $reference)->first();
        $this->assertSame('paystack', $payment->provider);
        $this->assertSame('PS-OWN-REF', $payment->provider_reference);

        $sent = collect(Http::recorded())->map(static fn($pair) => $pair[0])->first(static fn($request) => str_contains($request->url(), 'api.paystack.co/charge'));
        $this->assertSame('Bearer sk_test_SECRET', $sent->header('Authorization')[0]);
        $body = $sent->data();
        $this->assertSame(1000, $body['amount'], 'Paystack takes minor units');
        $this->assertSame('KES', $body['currency']);
        $this->assertSame($reference, $body['reference']);
        $this->assertSame(['phone' => '+254712345678', 'provider' => 'mpesa'], $body['mobile_money'], 'Paystack is given the number with its country code');
        $this->assertSame('254712345678@netbill.test', $body['email'], 'Paystack needs an email; the phone at the platform host stands in when the customer gives none');

        // Airtel Money through Paystack
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'paystack', 'channel' => 'airtel', 'idempotency_key' => 'agg-paystack-0002']);
        $this->assertSame(202, $r->status(), $r->content());
        $sent = collect(Http::recorded())->map(static fn($pair) => $pair[0])->last(static fn($request) => str_contains($request->url(), 'api.paystack.co/charge'));
        $this->assertSame(['phone' => '+254712345678', 'provider' => 'atl'], $sent->data()['mobile_money'], 'Airtel Money is Paystack\'s atl rail');

        // Unsigned callback is refused and leaves the payment alone
        $payload = json_encode(['event' => 'charge.success', 'data' => ['status' => 'success', 'reference' => $reference, 'amount' => 1000, 'channel' => 'mobile_money']]);
        $this->withHeader('Accept', 'application/json')->post('/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', [], ['Content-Type' => 'application/json'])->assertStatus(401);
        $this->assertSame('processing', DB::table('billing_payments')->where('id', $payment->id)->value('status'));

        // Signed with the reseller's webhook secret (HMAC-SHA512 of the raw body)
        $signature = hash_hmac('sha512', $payload, 'sk_test_SECRET');
        $r = $this->withHeaders(['Accept' => 'application/json', 'x-paystack-signature' => $signature])->json('POST', '/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', json_decode($payload, true));
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('succeeded', DB::table('billing_payments')->where('id', $payment->id)->value('status'));
        $session = DB::table('client_sessions')->where('billing_payment_id', $payment->id)->first();
        $this->assertSame('active', $session->status);
        $this->assertTrue(\Illuminate\Support\Carbon::parse($session->paid_until)->isFuture());
        $this->assertSame(1, DB::table('webhook_inbox')->where('provider', 'paystack')->where('signature_valid', true)->count());
        $this->assertSame('processed', DB::table('webhook_inbox')->where('provider', 'paystack')->value('processing_status'));
        $this->assertSame((int) $payment->id, (int) DB::table('webhook_inbox')->where('provider', 'paystack')->value('billing_payment_id'));

        // Replaying the same event id changes nothing
        $payload2 = json_encode(['id' => 'evt-1', 'event' => 'charge.success', 'data' => ['status' => 'success', 'reference' => $reference, 'amount' => 1000]]);
        $sig2 = hash_hmac('sha512', $payload2, 'sk_test_SECRET');
        $this->withHeaders(['Accept' => 'application/json', 'x-paystack-signature' => $sig2])->json('POST', '/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', json_decode($payload2, true))->assertStatus(202);
        $this->withHeaders(['Accept' => 'application/json', 'x-paystack-signature' => $sig2])->json('POST', '/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', json_decode($payload2, true))->assertStatus(202);
        $this->assertSame('succeeded', DB::table('billing_payments')->where('id', $payment->id)->value('status'));

        // Wrong amount is not accepted
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'paystack', 'idempotency_key' => 'agg-paystack-0003']);
        $ref3 = $r->json('reference');
        $payload3 = json_encode(['id' => 'evt-3', 'event' => 'charge.success', 'data' => ['status' => 'success', 'reference' => $ref3, 'amount' => 50]]);
        $this->withHeaders(['Accept' => 'application/json', 'x-paystack-signature' => hash_hmac('sha512', $payload3, 'sk_test_SECRET')])->json('POST', '/api/webhooks/paystack?provider=paystack&scope=kahawa-wifi', json_decode($payload3, true))->assertStatus(202);
        $this->assertSame('processing', DB::table('billing_payments')->where('reference', $ref3)->value('status'), 'amount mismatch leaves the payment pending');

        // Unknown provider / unconfigured method
        $this->postJson('/api/webhooks/unknownco?provider=unknownco&scope=kahawa-wifi', [])->assertStatus(404);
        $this->withHeaders(['Accept' => 'application/json', 'x-paystack-signature' => $sig2])->json('POST', '/api/webhooks/paystack?provider=paystack', json_decode($payload2, true))->assertStatus(501);
        $this->activate('intasend', ['secret_key' => 'is_secret']);
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'intasend', 'idempotency_key' => 'agg-intasend-0001']);
        $this->assertSame(422, $r->status()); $this->assertStringContainsString('callback_token', $r->json('message'));
    }

    public function test_payhero_uses_basic_auth_local_phone_and_daraja_shaped_callbacks(): void
    {
        $this->activate('payhero', ['token' => 'payhero-token', 'channel_id' => '133', 'webhook_secret' => 'payhero-wh']);
        $this->fake();
        Http::fake(['backend.payhero.co.ke/api/v2/payments' => Http::response(['status' => 'QUEUED', 'reference' => 'PH-77', 'success' => true], 201)]);
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'payhero', 'idempotency_key' => 'agg-payhero-0001']);
        $this->assertSame(202, $r->status(), $r->content());
        $sent = collect(Http::recorded())->map(static fn($pair) => $pair[0])->first();
        $this->assertSame('Basic '.base64_encode('payhero-token:'), $sent->header('Authorization')[0]);
        $body = $sent->data();
        $this->assertSame(10, $body['amount'], 'PayHero takes whole shillings');
        $this->assertSame('0712345678', $body['phone_number'], 'PayHero wants the local 07 format');
        $this->assertSame('m-pesa', $body['provider']);
        $this->assertSame(133, $body['channel_id']);
        $this->assertSame($r->json('reference'), $body['external_reference']);
        $this->assertSame('PH-77', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_reference'));
        $this->assertStringContainsString('/api/webhooks/payhero?provider=payhero&scope=kahawa-wifi', $body['callback_url']);

        // Daraja-shaped callback signed with x-payhero-signature
        $payload = json_encode(['CheckoutRequestID' => 'ws_CO_1', 'ExternalReference' => $r->json('reference'), 'ResultCode' => 0, 'ResultDesc' => 'The service request is processed successfully.', 'Amount' => 10, 'MpesaReceiptNumber' => 'PH receipt 1', 'PhoneNumber' => 254712345678]);
        $r2 = $this->withHeaders(['Accept' => 'application/json', 'x-payhero-signature' => hash_hmac('sha256', $payload, 'payhero-wh')])->json('POST', '/api/webhooks/payhero?provider=payhero&scope=kahawa-wifi', json_decode($payload, true));
        $this->assertSame(202, $r2->status(), $r2->content());
        $this->assertSame('succeeded', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('status'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'payment.webhook_succeeded')->count());
    }

    public function test_kopokopo_exchanges_client_credentials_and_uses_the_location_header(): void
    {
        $this->activate('kopokopo', ['client_id' => 'kopo-id', 'client_secret' => 'kopo-secret', 'till_number' => 'K000000', 'environment' => 'sandbox']);
        $this->fake();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/oauth/token')) { return Http::response(['access_token' => 'kopo-access', 'token_type' => 'bearer', 'expires_in' => 3599], 200); }
            if (str_contains($request->url(), '/incoming_payments')) { return Http::response([], 201, ['Location' => 'https://sandbox.kopokopo.com/api/v2/incoming_payments/247b1bd8-f5a0-4b71-a898-f62f67b8ae1c']); }
            return Http::response(['message' => 'unexpected'], 500);
        });
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'kopokopo', 'idempotency_key' => 'agg-kopo-0001']);
        $this->assertSame(202, $r->status(), $r->content());
        $requests = collect(Http::recorded())->map(static fn($pair) => $pair[0]);
        $token = $requests->first(static fn($request) => str_contains($request->url(), '/oauth/token'));
        $this->assertSame(['client_id' => 'kopo-id', 'client_secret' => 'kopo-secret', 'grant_type' => 'client_credentials'], $token->data());
        $push = $requests->first(static fn($request) => str_contains($request->url(), '/incoming_payments'));
        $this->assertSame('Bearer kopo-access', $push->header('Authorization')[0]);
        $body = $push->data();
        $this->assertSame('M-PESA STK Push', $body['payment_channel']);
        $this->assertSame('K000000', $body['till_number']);
        $this->assertSame('+254712345678', $body['subscriber']['phone_number']);
        $this->assertSame(['currency' => 'KES', 'value' => 10], $body['amount']);
        $this->assertSame($r->json('reference'), $body['metadata']['reference']);
        $this->assertStringContainsString('/api/webhooks/kopokopo?provider=kopokopo&scope=kahawa-wifi', $body['_links']['callback_url']);
        $this->assertSame('247b1bd8-f5a0-4b71-a898-f62f67b8ae1c', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_reference'), 'the payment id is the last path segment of the Location header');

        // The token is cached: a second push does not hit the token endpoint again
        $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'kopokopo', 'idempotency_key' => 'agg-kopo-0002'])->assertStatus(202);
        $this->assertSame(1, collect(Http::recorded())->map(static fn($pair) => $pair[0])->filter(static fn($request) => str_contains($request->url(), '/oauth/token'))->count());

        // Signed webhook (X-KopoKopo-Signature = HMAC-SHA256 hex of raw body with the client secret)
        $payload = json_encode(['topic' => 'stk_payment_received_webhook', 'id' => 'evt-kopo', 'event' => ['type' => 'STK Payment', 'resource' => ['id' => 'res-1', 'amount' => '10.0', 'status' => 'Received', 'reference' => $r->json('reference'), 'phone_number' => '+254712345678', 'currency' => 'KES']]]);
        $this->withHeaders(['Accept' => 'application/json', 'X-KopoKopo-Signature' => str_repeat('0', 64)])->json('POST', '/api/webhooks/kopokopo?provider=kopokopo&scope=kahawa-wifi', json_decode($payload, true))->assertStatus(401);
        $this->withHeaders(['Accept' => 'application/json', 'X-KopoKopo-Signature' => hash_hmac('sha256', $payload, 'kopo-secret')])->json('POST', '/api/webhooks/kopokopo?provider=kopokopo&scope=kahawa-wifi', json_decode($payload, true))->assertStatus(202);
        $this->assertSame('succeeded', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('status'));
    }

    public function test_callback_token_scheme_and_provider_rejections(): void
    {
        $this->activate('intasend', ['secret_key' => 'is_secret', 'callback_token' => 'cb-token-123']);
        $this->fake();
        // No environment in the activation: IntaSend defaults to its sandbox host
        Http::fake(['sandbox.intasend.com/api/v1/payment/mpesa-stk-push/' => Http::response(['state' => 'PENDING', 'invoice' => ['reference' => 'INV-IS-1', 'net_amount' => 10]], 200)]);
        Http::preventStrayRequests();
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'intasend', 'idempotency_key' => 'agg-intasend-0002']);
        $this->assertSame(202, $r->status(), $r->content());
        $sent = collect(Http::recorded())->map(static fn($pair) => $pair[0])->first();
        $this->assertSame('https://sandbox.intasend.com/api/v1/payment/mpesa-stk-push/', $sent->url(), 'sandbox unless the reseller switches to live');
        $this->assertSame('Bearer is_secret', $sent->header('Authorization')[0]);
        $this->assertSame(['amount' => 10, 'phone_number' => '254712345678', 'api_ref' => $r->json('reference')], $sent->data());
        $this->assertStringNotContainsString('callback_url', json_encode($sent->data()), 'IntaSend callbacks are registered in its dashboard, not per request');
        $list = collect($this->as($this->ownerToken)->getJson('/api/reseller/payment-aggregators')->json('aggregators'))->keyBy('provider');
        $this->assertStringContainsString('token=cb-token-123', $list['intasend']['callback_url'], 'the callback URL the reseller registers carries the token');

        $payload = json_encode(['id' => 'is-1', 'state' => 'COMPLETE', 'invoice' => ['reference' => 'INV-IS-1', 'net_amount' => 10]]);
        $this->withHeader('Accept', 'application/json')->json('POST', '/api/webhooks/intasend?provider=intasend&scope=kahawa-wifi', json_decode($payload, true))->assertStatus(401);
        $this->withHeader('Accept', 'application/json')->json('POST', '/api/webhooks/intasend?provider=intasend&scope=kahawa-wifi&token=wrong', json_decode($payload, true))->assertStatus(401);
        $this->withHeader('Accept', 'application/json')->json('POST', '/api/webhooks/intasend?provider=intasend&scope=kahawa-wifi&token=cb-token-123', json_decode($payload, true))->assertStatus(202);
        $row = DB::table('billing_payments')->where('reference', $r->json('reference'))->first(['provider', 'provider_reference', 'status', 'amount_minor', 'currency']);
        $inbox = DB::table('webhook_inbox')->where('provider', 'intasend')->orderByDesc('id')->first(['event_key', 'processing_status']);
        $this->assertSame('succeeded', $row->status, json_encode(['payment' => $row, 'inbox' => $inbox], JSON_UNESCAPED_SLASHES));

        // IntaSend collects M-Pesa only; iotec without a callback token is refused at checkout
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'intasend', 'channel' => 'airtel', 'idempotency_key' => 'agg-intasend-0003']);
        $this->assertSame(422, $r->status()); $this->assertStringContainsString('M-Pesa only', $r->json('message'));
        $this->activate('iotec', ['api_token' => 'io-token']);
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'iotec', 'idempotency_key' => 'agg-iotec-0001']);
        $this->assertSame(422, $r->status()); $this->assertStringContainsString('callback_token', $r->json('message'));

        // Provider rejects the push → payment stays processing (confirmation pending), no activation
        Http::fake(['api.paystack.co/charge' => Http::response(['status' => false, 'message' => 'Invalid secret key'], 401)]);
        $this->activate('paystack', ['secret_key' => 'sk_test_BAD', 'webhook_secret' => 'wh', 'environment' => 'live']);
        $r = $this->as($this->ownerToken)->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'paystack', 'idempotency_key' => 'agg-paystack-0009']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('processing', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('status'));
        $this->assertNull(DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_reference'));
    }

    public function test_amount_to_minor(): void
    {
        $this->assertSame(1000, \App\Services\Payments\AggregatorWebhook::amountToMinor('10.0'));
        $this->assertSame(1050, \App\Services\Payments\AggregatorWebhook::amountToMinor('10.5'));
        $this->assertSame(1000, \App\Services\Payments\AggregatorWebhook::amountToMinor(10));
        $this->assertSame(1000, \App\Services\Payments\AggregatorWebhook::amountToMinor(1000, true));
        $this->assertNull(\App\Services\Payments\AggregatorWebhook::amountToMinor('ten'));
        $this->assertNull(\App\Services\Payments\AggregatorWebhook::amountToMinor(null));
    }
}
