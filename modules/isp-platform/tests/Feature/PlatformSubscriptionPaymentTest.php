<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Factory;
use Tests\TestCase;

final class PlatformSubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private string $ownerToken = '';
    private string $agentToken = '';
    private int $reseller = 0;
    private int $invoice = 0;
    private int $subscription = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'trial', 'subscription_ends_at' => $now->copy()->addDays(14), 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $this->adminToken = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;
        // The website migration seeds Starter/Growth/Enterprise (code is unique): reuse the seeded Growth row.
        $plan = (int)DB::table('platform_plans')->where('code', 'growth')->value('id');
        if (! $plan) { $plan = DB::table('platform_plans')->insertGetId(['code' => 'growth', 'name' => 'Growth', 'price_minor' => 499900, 'currency' => 'KES', 'billing_period' => 'monthly', 'limits' => json_encode(['clients' => 5000]), 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]); }
        DB::table('platform_plans')->where('id', $plan)->update(['price_minor' => 499900, 'limits' => json_encode(['clients' => 5000]), 'enabled' => true]);
        $this->subscription = DB::table('platform_subscriptions')->insertGetId(['reseller_id' => $reseller, 'platform_plan_id' => $plan, 'status' => 'trial', 'starts_at' => $now, 'ends_at' => $now->copy()->addDays(14), 'trial_ends_at' => $now->copy()->addDays(14), 'created_at' => $now, 'updated_at' => $now]);
        $this->invoice = DB::table('platform_invoices')->insertGetId(['reseller_id' => $reseller, 'platform_subscription_id' => $this->subscription, 'reference' => 'PLAT-TEST1', 'amount_minor' => 499900, 'currency' => 'KES', 'status' => 'pending', 'due_at' => $now->copy()->addDays(14), 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function fakeDaraja(): void
    {
        Http::swap(new Factory());
        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/v1/generate*' => Http::response(['access_token' => 'daraja-token'], 200),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest' => Http::response(['CheckoutRequestID' => 'ws_CO_123', 'ResponseCode' => '0', 'ResponseDescription' => 'Accept the service request'], 200),
        ]);
    }

    private function configurePlatformCredentials(): void
    {
        DB::table('platform_payment_credentials')->insert(['scope_key' => 'platform', 'provider' => 'mpesa_daraja', 'credentials_encrypted' => Crypt::encryptString(json_encode(['consumer_key' => 'ck', 'consumer_secret' => 'cs', 'short_code' => '174379', 'passkey' => 'pk', 'environment' => 'sandbox', 'paybill_number' => '174379'])), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stkCallback(int $resultCode, int $amount = 4999, string $phone = '254700000001', string $checkout = 'ws_CO_123')
    {
        return $this->withHeader('Accept', 'application/json')->postJson('/api/platform/mpesa/callback', ['Body' => ['stkCallback' => ['CheckoutRequestID' => $checkout, 'ResultCode' => $resultCode, 'ResultDesc' => $resultCode === 0 ? 'The service request is processed successfully.' : 'Request cancelled by user', 'CallbackMetadata' => ['Item' => [['Name' => 'Amount', 'Value' => $amount], ['Name' => 'MpesaReceiptNumber', 'Value' => 'RK4H9X2YQZ'], ['Name' => 'PhoneNumber', 'Value' => $phone]]]]]]);
    }

    public function test_reseller_pays_by_mpesa_push_and_the_subscription_extends_once(): void
    {
        $this->configurePlatformCredentials();
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/subscription');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('Growth', $r->json('subscription.plan_name'));
        $this->assertSame('trial', $r->json('subscription.status'));
        $this->assertTrue($r->json('payment.mpesa_stk_available'));
        $this->assertSame('174379', $r->json('payment.paybill_number'));
        $this->assertCount(1, $r->json('invoices'));

        $this->fakeDaraja();
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('ws_CO_123', $r->json('checkout_request_id'));
        $invoice = DB::table('platform_invoices')->where('id', $this->invoice)->first();
        $this->assertSame('processing', $invoice->status);
        $this->assertSame('0700000001', $invoice->payment_phone);
        $this->assertSame('mpesa_stk', $invoice->payment_method);
        Http::assertSent(fn($request) => str_contains($request->url(), '/mpesa/stkpush/v1/processrequest') && (int)($request['Amount'] ?? 0) === 4999 && ($request['AccountReference'] ?? '') === 'NBPLATTEST1', 'Daraja account reference is NB + alphanumerics of the invoice reference');

        $endsBefore = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');
        $r = $this->stkCallback(0);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(0, $r->json('ResultCode'));
        $invoice = DB::table('platform_invoices')->where('id', $this->invoice)->first();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame('RK4H9X2YQZ', $invoice->payment_reference);
        $subscription = DB::table('platform_subscriptions')->where('id', $this->subscription)->first();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(\Illuminate\Support\Carbon::parse($endsBefore)->addMonth()->format('Y-m-d H:i:s'), \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('Y-m-d H:i:s'), 'one month on top of the trial end');
        $reseller = DB::table('resellers')->where('id', $this->reseller)->first();
        $this->assertSame('active', $reseller->status);
        $this->assertSame($subscription->ends_at, $reseller->subscription_ends_at);
        $audit = json_decode((string)DB::table('audit_events')->where('event', 'platform.invoice_paid')->value('metadata'), true);
        $this->assertSame('RK4H9X2YQZ', $audit['reference']);
        $this->assertSame(499900, $audit['amount_minor']);
        $this->assertArrayHasKey('subscription_extended_to', $audit);

        // Replaying the callback changes nothing, and a paid invoice cannot be paid again
        $r = $this->stkCallback(0);
        $this->assertSame(1, $r->json('ResultCode'));
        $this->assertSame($subscription->ends_at, DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at'));
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001'])->assertStatus(409);
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_paid')->count());
    }

    public function test_cancelled_push_amount_mismatch_and_paybill_claims(): void
    {
        $this->configurePlatformCredentials();
        $this->fakeDaraja();
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001'])->assertStatus(202);
        $r = $this->stkCallback(1032);
        $this->assertSame(0, $r->json('ResultCode'));
        $this->assertSame('pending', DB::table('platform_invoices')->where('id', $this->invoice)->value('status'), 'cancelled push puts the invoice back');
        $this->assertNull(DB::table('platform_invoices')->where('id', $this->invoice)->value('checkout_request_id'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_payment_failed')->count());

        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001'])->assertStatus(202);
        $r = $this->stkCallback(0, 100);
        $this->assertSame(0, $r->json('ResultCode'));
        $this->assertSame('pending', DB::table('platform_invoices')->where('id', $this->invoice)->value('status'), 'wrong amount is not accepted');
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_payment_mismatch')->count());
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001'])->assertStatus(202);
        $this->stkCallback(0, 4999, '254799999999');
        $this->assertSame('pending', DB::table('platform_invoices')->where('id', $this->invoice)->value('status'), 'a different phone is not accepted');
        $this->assertSame('trial', DB::table('platform_subscriptions')->where('id', $this->subscription)->value('status'));

        // Paybill claim: reseller records the M-Pesa code, the admin confirms
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/paid-via-paybill', ['mpesa_reference' => 'qgh7x2y', 'phone' => '0700000001']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('pending_verification', $r->json('invoice.status'));
        $this->assertSame('QGH7X2Y', $r->json('invoice.payment_reference'));
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/paid-via-paybill', ['mpesa_reference' => 'QGH7X2Y', 'phone' => '0700000001'])->assertStatus(409);

        $list = $this->as($this->adminToken)->getJson('/api/admin/platform-invoices?status=pending_verification');
        $this->assertSame(200, $list->status(), $list->content());
        $this->assertSame('Kahawa WiFi', $list->json('data.0.reseller'));
        $this->assertSame('QGH7X2Y', $list->json('data.0.payment_reference'));
        $this->assertSame('pending_verification', $list->json('data.0.status'));

        $r = $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/'.$this->invoice.'/mark-paid', ['method' => 'mpesa_paybill']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('paid', $r->json('invoice.status'));
        $this->assertSame('QGH7X2Y', $r->json('invoice.payment_reference'));
        $this->assertSame('active', DB::table('platform_subscriptions')->where('id', $this->subscription)->value('status'));
        $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/'.$this->invoice.'/mark-paid', ['method' => 'manual'])->assertStatus(409);
        $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/9999/mark-paid', ['method' => 'manual'])->assertStatus(404);
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_paid')->count());

        // Agents may look but not pay; other resellers' invoices are invisible
        $this->as($this->agentToken)->getJson('/api/reseller/subscription')->assertStatus(200);
        $this->as($this->agentToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/paid-via-paybill', ['mpesa_reference' => 'QGH7X2Y', 'phone' => '0700000001'])->assertStatus(403);
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/9999/pay', ['phone' => '0700000001'])->assertStatus(404);
    }

    public function test_without_platform_credentials_only_paybill_claims_work_and_admin_endpoints_are_protected(): void
    {
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/subscription');
        $this->assertFalse($r->json('payment.mpesa_stk_available'));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001']);
        $this->assertSame(409, $r->status());
        $this->assertStringContainsString('not configured', $r->json('message'));

        $r = $this->as($this->adminToken)->putJson('/api/admin/platform/billing-credentials', ['consumer_key' => 'ck', 'consumer_secret' => 'cs', 'short_code' => '174379', 'passkey' => 'pk', 'environment' => 'live', 'paybill_number' => '174379']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue($r->json('configured'));
        $this->assertSame('live', $r->json('environment'));
        $this->assertSame('174379', $r->json('short_code'));
        $this->assertFalse($r->json('secrets_returned'));
        $this->assertArrayNotHasKey('consumer_secret', $r->json());
        $summary = $this->as($this->adminToken)->getJson('/api/admin/platform/billing-credentials');
        $this->assertSame(200, $summary->status());
        $this->assertArrayNotHasKey('passkey', $summary->json());
        $this->assertSame('platform.payment_credentials_saved', DB::table('audit_events')->where('event', 'platform.payment_credentials_saved')->value('event'));

        $this->as($this->adminToken)->putJson('/api/admin/platform/billing-credentials', ['consumer_key' => 'ck', 'consumer_secret' => 'cs', 'short_code' => '174379'])->assertStatus(422);
        $this->as($this->ownerToken)->getJson('/api/admin/platform/billing-credentials')->assertStatus(403);
        $this->as($this->ownerToken)->getJson('/api/admin/platform-invoices')->assertStatus(403);
        $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/admin/platform/billing-credentials')->assertStatus(403);

        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/oauth/') ? Http::response(['access_token' => 'live-token'], 200) : Http::response(['CheckoutRequestID' => 'ws_CO_LIVE', 'ResponseCode' => '0'], 200));
        $this->assertTrue($this->as($this->ownerToken)->getJson('/api/reseller/subscription')->json('payment.mpesa_stk_available'));
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['phone' => '0700000001'])->assertStatus(202);
        $this->assertSame('ws_CO_LIVE', DB::table('platform_invoices')->where('id', $this->invoice)->value('checkout_request_id'));
        foreach (Http::recorded() as [$request]) { $this->assertStringContainsString('api.safaricom.co.ke', $request->url(), 'live environment is honoured'); }
    }

    // ---- keys-only gateway setup, Paystack / PayPal / SnapCashPay, manual activation ----------------------------------------------

    private function saveGateway(string $provider, array $credentials, bool $enabled = true)
    {
        return $this->as($this->adminToken)->putJson('/api/admin/platform/gateways/'.$provider, ['credentials' => $credentials, 'enabled' => $enabled]);
    }

    private function storedGateway(string $provider): array
    {
        $raw = (string)DB::table('platform_payment_credentials')->where('scope_key', 'platform')->where('provider', $provider)->value('credentials_encrypted');
        return $raw === '' ? [] : (json_decode(Crypt::decryptString($raw), true) ?: []);
    }

    private function headerOf(object $request, string $name): string
    {
        foreach ($request->headers() as $key => $values) { if (strtolower((string)$key) === $name) { return (string)($values[0] ?? ''); } }
        return '';
    }

    private function rawPost(string $uri, string $body, array $headers = [])
    {
        return $this->call('POST', $uri, [], [], [], $this->transformHeadersToServerVars(array_merge(['Content-Type' => 'application/json', 'Accept' => 'application/json'], $headers)), $body);
    }

    private function invoice(): object
    {
        return DB::table('platform_invoices')->where('id', $this->invoice)->first();
    }

    private function assertActivated(string $method, string $reference, string $before): void
    {
        $invoice = $this->invoice();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame($method, $invoice->payment_method);
        $this->assertSame($method, $invoice->gateway);
        $this->assertSame($reference, $invoice->payment_reference);
        $subscription = DB::table('platform_subscriptions')->where('id', $this->subscription)->first();
        $this->assertSame('active', $subscription->status);
        $base = \Illuminate\Support\Carbon::parse($before);
        $this->assertSame($base->copy()->addMonth()->format('Y-m-d H:i:s'), \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('Y-m-d H:i:s'), 'one month on top of the previous end');
        $this->assertSame('active', DB::table('resellers')->where('id', $this->reseller)->value('status'));
        $audit = json_decode((string)DB::table('audit_events')->where('event', 'platform.invoice_paid')->orderByDesc('id')->value('metadata'), true);
        $this->assertSame($reference, $audit['reference']);
        $this->assertSame(499900, $audit['amount_minor']);
    }

    public function test_admin_saves_gateway_keys_in_plain_fields_and_secrets_never_come_back(): void
    {
        $r = $this->as($this->adminToken)->getJson('/api/admin/credential-fields');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(['api_key', 'sender_id'], array_column($r->json('sms.vertext'), 'key'));
        $this->assertSame(['username', 'api_key', 'sender_id'], array_column($r->json('sms.africas_talking'), 'key'));
        $this->assertSame('username', $r->json('router.0.key'));
        $this->assertSame(['consumer_key', 'consumer_secret', 'short_code', 'passkey', 'environment', 'transaction_type', 'paybill_number'], array_column($r->json('gateways.mpesa_daraja'), 'key'));
        $this->assertSame(['client_id', 'client_secret', 'webhook_id', 'environment', 'usd_rate'], array_column($r->json('gateways.paypal'), 'key'));
        $this->assertSame('secret_key', $r->json('gateways.paystack.0.key'));
        $this->assertSame('password', $r->json('gateways.paystack.0.type'));

        $list = $this->as($this->adminToken)->getJson('/api/admin/platform/gateways');
        $this->assertSame(200, $list->status(), $list->content());
        $this->assertSame(['mpesa_daraja', 'paystack', 'paypal', 'snapcashpay'], array_column($list->json('gateways'), 'code'));
        $this->assertFalse($list->json('gateways.0.configured'));
        $this->assertSame(['consumer_key', 'consumer_secret', 'short_code', 'passkey', 'environment'], $list->json('gateways.0.missing'));
        $this->assertStringEndsWith('/api/platform/mpesa/callback', $list->json('gateways.0.callback_url'));
        $this->assertStringEndsWith('/api/platform/paystack/webhook', $list->json('gateways.1.webhook_url'));
        $this->assertStringEndsWith('/platform/pay/paystack/return', $list->json('gateways.1.return_url'));
        $this->assertStringEndsWith('/platform/pay/paypal/return', $list->json('gateways.2.return_url'));
        $this->assertStringEndsWith('/api/platform/snapcashpay/webhook', $list->json('gateways.3.webhook_url'));
        $this->assertNull($list->json('gateways.3.return_url'));
        $this->assertEquals(['mpesa_stk', 'mpesa_paybill', 'paystack', 'paypal', 'snapcashpay', 'bank_transfer', 'cash', 'manual'], $list->json('methods'));

        // A missing required key is named by its label; nothing is stored
        $r = $this->saveGateway('paystack', ['public_key' => 'pk_test_1']);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('Paystack secret key', $r->json('message'));
        $this->assertSame(0, DB::table('platform_payment_credentials')->where('provider', 'paystack')->count());

        // Full save: only declared keys are kept, secrets are encrypted and never echoed
        $r = $this->saveGateway('paystack', ['secret_key' => 'sk_test_SECRET', 'public_key' => 'pk_test_1', 'environment' => 'sandbox', 'rogue' => 'x']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue($r->json('configured'));
        $this->assertSame(['secret_key', 'public_key', 'environment'], $r->json('set_keys'));
        $this->assertStringNotContainsString('sk_test_SECRET', $r->content());
        $this->assertSame(['secret_key' => 'sk_test_SECRET', 'public_key' => 'pk_test_1', 'environment' => 'sandbox'], $this->storedGateway('paystack'));
        $this->assertSame('platform.payment_gateway_saved', DB::table('audit_events')->where('event', 'platform.payment_gateway_saved')->value('event'));
        $this->assertStringNotContainsString('sk_test_SECRET', (string)DB::table('audit_events')->where('event', 'platform.payment_gateway_saved')->value('metadata'));

        // Partial update: a blank key keeps the stored value
        $r = $this->saveGateway('paystack', ['environment' => 'live', 'secret_key' => '']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('sk_test_SECRET', $this->storedGateway('paystack')['secret_key']);
        $this->assertSame('live', $this->storedGateway('paystack')['environment']);
        $summary = collect($this->as($this->adminToken)->getJson('/api/admin/platform/gateways')->json('gateways'))->firstWhere('code', 'paystack');
        $this->assertTrue($summary['configured']);
        $this->assertSame('live', $summary['environment']);
        $this->assertSame([], $summary['missing']);
        $this->assertEqualsCanonicalizing(['secret_key', 'public_key', 'environment'], $summary['set_keys']);
        $this->assertStringNotContainsString('sk_test_SECRET', json_encode($summary));

        // Paused: keys are stored but the gateway is not usable
        $r = $this->saveGateway('snapcashpay', ['api_key' => 'scp_key', 'webhook_secret' => 'scp_secret', 'environment' => 'sandbox'], false);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertFalse($r->json('enabled'));
        $this->assertFalse($r->json('configured'), 'a paused gateway is not usable');
        $options = collect($this->as($this->ownerToken)->getJson('/api/reseller/subscription')->json('payment.methods'));
        $this->assertTrue($options->firstWhere('code', 'paystack')['available']);
        $this->assertSame('redirect', $options->firstWhere('code', 'paystack')['kind']);
        $this->assertSame('live', $options->firstWhere('code', 'paystack')['environment']);
        $this->assertFalse($options->firstWhere('code', 'snapcashpay')['available']);
        $this->assertFalse($options->firstWhere('code', 'paypal')['available']);
        $this->assertTrue($options->firstWhere('code', 'bank_transfer')['available'], 'bank / cash is always offered');
        $this->assertSame('manual', $options->firstWhere('code', 'bank_transfer')['kind']);
        $this->assertSame(['mpesa_stk', 'mpesa_paybill', 'paystack', 'paypal', 'snapcashpay', 'bank_transfer'], $options->pluck('code')->all());

        // PayPal needs a positive KES → USD rate when one is given
        $this->saveGateway('paypal', ['client_id' => 'cid', 'client_secret' => 'csecret', 'environment' => 'sandbox'])->assertStatus(200);
        $this->saveGateway('paypal', ['usd_rate' => 'abc'])->assertStatus(422);
        $this->assertArrayNotHasKey('usd_rate', $this->storedGateway('paypal'));
        $this->saveGateway('paypal', ['usd_rate' => '129'])->assertStatus(200);
        $this->assertSame('129', $this->storedGateway('paypal')['usd_rate']);

        // Validation and protection
        $this->saveGateway('flutterwave', ['x' => 'y'])->assertStatus(404);
        $this->saveGateway('paystack', ['environment' => 'prod'])->assertStatus(422);
        $this->as($this->ownerToken)->putJson('/api/admin/platform/gateways/paystack', ['credentials' => ['secret_key' => 'sk']])->assertStatus(403);
        $this->as($this->ownerToken)->getJson('/api/admin/platform/gateways')->assertStatus(403);
        $this->as($this->ownerToken)->getJson('/api/admin/credential-fields')->assertStatus(403);
        $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/admin/platform/gateways')->assertStatus(403);
    }

    public function test_reseller_pays_with_paystack_hosted_checkout_and_the_signed_webhook_activates(): void
    {
        $this->rawPost('/api/platform/paystack/webhook', '{}')->assertStatus(501);
        $this->saveGateway('paystack', ['secret_key' => 'sk_test_SECRET', 'environment' => 'sandbox'])->assertStatus(200);
        $endsBefore = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');

        $reference = null;
        Http::swap(new Factory());
        Http::fake(function ($request) use (&$reference) {
            if (str_contains($request->url(), '/transaction/initialize')) {
                $reference = (string)($request['reference'] ?? '');
                return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/'.$reference, 'reference' => $reference]], 200);
            }
            return Http::response(['status' => false], 404);
        });
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'paystack']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('redirect', $r->json('mode'));
        $this->assertSame('https://checkout.paystack.test/'.$reference, $r->json('redirect_url'));
        $this->assertSame($reference, $r->json('reference'));
        $this->assertStringContainsString('Paystack', $r->json('message'));
        $this->assertSame('processing', $this->invoice()->status);
        $this->assertSame('paystack', $this->invoice()->gateway);
        $this->assertSame($reference, $this->invoice()->gateway_reference);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'https://api.paystack.co/transaction/initialize')
            && ($request['email'] ?? '') === 'owner@kahawa.test' && ($request['amount'] ?? 0) === 499900 && ($request['currency'] ?? '') === 'KES'
            && str_ends_with((string)($request['callback_url'] ?? ''), '/platform/pay/paystack/return')
            && $this->headerOf($request, 'authorization') === 'Bearer sk_test_SECRET');
        $this->assertSame('platform.invoice_checkout_started', DB::table('audit_events')->where('event', 'platform.invoice_checkout_started')->value('event'));

        // Unsigned or mis-signed callbacks are refused and change nothing
        $event = ['event' => 'charge.success', 'data' => ['reference' => $reference, 'status' => 'success', 'amount' => 499900]];
        $body = json_encode($event);
        $this->rawPost('/api/platform/paystack/webhook', $body)->assertStatus(401)->assertJson(['received' => false, 'status' => 'invalid_signature']);
        $this->rawPost('/api/platform/paystack/webhook', $body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'wrong')])->assertStatus(401);
        $this->assertSame('processing', $this->invoice()->status);

        // The browser return URL confirms with Paystack and settles (Http::fake merges callbacks, so start a fresh factory)
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/transaction/verify/')
            ? Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $reference, 'amount' => 499900]], 200)
            : Http::response(['status' => false], 404));
        $r = $this->get('/platform/pay/paystack/return?trxref='.$reference);
        $this->assertSame(302, $r->status());
        $this->assertStringContainsString('/reseller/billing?platform_payment=paid&invoice=PLAT-TEST1&provider=paystack', $r->headers->get('Location'));
        $this->assertActivated('paystack', $reference, $endsBefore);
        $endsAt = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');
        $this->assertStringContainsString('platform_payment=paid', (string)$this->get('/platform/pay/paystack/return?reference='.$reference)->headers->get('Location'));
        $this->assertStringContainsString('platform_payment=unknown', (string)$this->get('/platform/pay/paystack/return')->headers->get('Location'));
        $this->assertStringContainsString('platform_payment=unknown', (string)$this->get('/platform/pay/paypal/return?reference=whatever')->headers->get('Location'));

        // A signed callback for the already paid invoice is ignored: nothing is extended twice
        $r = $this->rawPost('/api/platform/paystack/webhook', $body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_SECRET')]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('ignored', $r->json('status'));
        $this->assertSame($endsAt, DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_paid')->count());
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'paystack', 'email' => 'owner@kahawa.test'])->assertStatus(409);

        // A failed / abandoned charge puts a processing invoice back to pending
        $second = DB::table('platform_invoices')->insertGetId(['reseller_id' => $this->reseller, 'platform_subscription_id' => $this->subscription, 'reference' => 'PLAT-TEST2', 'amount_minor' => 499900, 'currency' => 'KES', 'status' => 'processing', 'gateway' => 'paystack', 'gateway_reference' => 'PLAT-TEST2-zzzzzz', 'created_at' => now(), 'updated_at' => now()]);
        $failed = json_encode(['event' => 'charge.failed', 'data' => ['reference' => 'PLAT-TEST2-zzzzzz', 'status' => 'failed']]);
        $r = $this->rawPost('/api/platform/paystack/webhook', $failed, ['x-paystack-signature' => hash_hmac('sha512', $failed, 'sk_test_SECRET')]);
        $this->assertSame('failed', $r->json('status'));
        $this->assertSame('pending', DB::table('platform_invoices')->where('id', $second)->value('status'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_payment_failed')->count());
    }

    public function test_reseller_pays_with_paypal_in_usd_and_only_a_verified_webhook_activates(): void
    {
        $endsBefore = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');
        $this->saveGateway('paypal', ['client_id' => 'cid', 'client_secret' => 'csecret', 'environment' => 'sandbox'])->assertStatus(200);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'paypal']);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('KES to USD rate', $r->json('message'));
        $this->saveGateway('paypal', ['usd_rate' => '129'])->assertStatus(200);

        // Without the webhook ID stored, PayPal callbacks cannot be verified
        $this->rawPost('/api/platform/paypal/webhook', json_encode(['event_type' => 'PAYMENT.CAPTURE.COMPLETED']))->assertStatus(401)->assertJson(['status' => 'webhook_id_missing']);
        $this->saveGateway('paypal', ['webhook_id' => 'WH-1'])->assertStatus(200);

        $orderId = 'ORDER-77';
        $verify = 'FAILURE';
        Http::swap(new Factory());
        Http::fake(function ($request) use ($orderId, &$verify) {
            $url = $request->url();
            if (str_contains($url, '/v1/oauth2/token')) { return Http::response(['access_token' => 'pp-token', 'expires_in' => 32400], 200); }
            if (str_contains($url, '/v1/notifications/verify-webhook-signature')) { return Http::response(['verification_status' => $verify], 200); }
            if (str_contains($url, '/capture')) { return Http::response(['id' => $orderId, 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP-9', 'amount' => ['currency_code' => 'USD', 'value' => '38.75']]]]]]], 201); }
            if (str_contains($url, '/v2/checkout/orders')) { return Http::response(['id' => $orderId, 'status' => 'CREATED', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.test/checkoutnow?token='.$orderId]]], 201); }
            return Http::response([], 404);
        });
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'paypal']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('redirect', $r->json('mode'));
        $this->assertSame('https://www.sandbox.paypal.test/checkoutnow?token=ORDER-77', $r->json('redirect_url'));
        $this->assertSame($orderId, $r->json('reference'));
        $this->assertSame('processing', $this->invoice()->status);
        $this->assertSame('paypal', $this->invoice()->gateway);
        $this->assertSame($orderId, $this->invoice()->gateway_reference);
        $order = null;
        foreach (Http::recorded() as [$request]) { if (str_contains($request->url(), '/v2/checkout/orders') && $request->method() === 'POST') { $order = $request; } }
        $this->assertNotNull($order, 'the order was created with PayPal');
        $this->assertSame('CAPTURE', $order['intent']);
        $this->assertSame('USD', $order['purchase_units'][0]['amount']['currency_code'], 'KES is converted: PayPal does not settle KES');
        $this->assertSame('38.75', $order['purchase_units'][0]['amount']['value'], '4999 KES at 129 KES/USD');
        $this->assertSame('platform-invoice:'.$this->invoice, $order['purchase_units'][0]['custom_id']);
        $this->assertStringEndsWith('/platform/pay/paypal/return', $order['application_context']['return_url']);

        // Unverified callback → 401; verified but wrong amount → not settled
        $resource = ['id' => 'CAP-1', 'custom_id' => 'platform-invoice:'.$this->invoice, 'amount' => ['currency_code' => 'USD', 'value' => '38.75'], 'supplementary_data' => ['related_ids' => ['order_id' => $orderId]]];
        $body = json_encode(['event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => $resource]);
        $headers = ['paypal-transmission-id' => 'T-1', 'paypal-transmission-time' => '2026-12-02T10:00:00Z', 'paypal-cert-url' => 'https://api.sandbox.paypal.com/certs', 'paypal-auth-algo' => 'SHA256withRSA', 'paypal-transmission-sig' => 'sig'];
        $this->rawPost('/api/platform/paypal/webhook', $body, $headers)->assertStatus(401)->assertJson(['status' => 'invalid_signature']);
        $this->assertSame('processing', $this->invoice()->status);
        $verify = 'SUCCESS';
        $wrong = json_encode(['event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['custom_id' => 'platform-invoice:'.$this->invoice, 'amount' => ['currency_code' => 'USD', 'value' => '99.00']]]);
        $this->rawPost('/api/platform/paypal/webhook', $wrong, $headers)->assertStatus(200)->assertJson(['status' => 'amount_mismatch']);
        $this->assertSame('processing', $this->invoice()->status);

        $r = $this->rawPost('/api/platform/paypal/webhook', $body, $headers);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('paid', $r->json('status'));
        $this->assertTrue($r->json('received'));
        $this->assertActivated('paypal', 'CAP-1', $endsBefore);
        $this->assertSame($orderId, $this->invoice()->gateway_reference);
        $endsAt = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');
        $this->rawPost('/api/platform/paypal/webhook', $body, $headers)->assertStatus(200)->assertJson(['status' => 'ignored']);
        $this->assertSame($endsAt, DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'platform.invoice_paid')->count());
        $this->assertStringContainsString('platform_payment=paid', (string)$this->get('/platform/pay/paypal/return?token='.$orderId)->headers->get('Location'));
        foreach (Http::recorded() as [$request]) { if (str_contains($request->url(), '/v1/oauth2/token') || str_contains($request->url(), '/v2/')) { $this->assertStringStartsWith('https://api-m.sandbox.paypal.com', $request->url(), 'sandbox base URL'); } }
    }

    public function test_reseller_pays_with_snapcashpay_push_and_the_signed_callback_activates(): void
    {
        $endsBefore = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');
        $this->saveGateway('snapcashpay', ['api_key' => 'scp_key', 'webhook_secret' => 'scp_secret', 'environment' => 'sandbox'])->assertStatus(200);
        $this->rawPost('/api/platform/snapcashpay/webhook', 'not-json')->assertStatus(200)->assertJson(['status' => 'ignored']);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'snapcashpay', 'phone' => '12345']);
        $this->assertSame(422, $r->status(), 'a Kenyan mobile number is required');

        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections')
            ? Http::response(['object' => 'collection', 'reference' => 'SNP-9001', 'status' => 'processing', 'amount' => '4999.00', 'currency' => 'KES', 'network' => 'mpesa_ke'], 202)
            : Http::response(['error' => 'not_found', 'message' => 'The route api/v1/unknown could not be found.'], 404));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$this->invoice.'/pay', ['method' => 'snapcashpay', 'phone' => '0700000001']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame('push', $r->json('mode'));
        $this->assertSame('SNP-9001', $r->json('reference'));
        $this->assertStringContainsString('254700000001', $r->json('message'));
        $this->assertSame('processing', $this->invoice()->status);
        $this->assertSame('snapcashpay', $this->invoice()->gateway);
        $this->assertSame('SNP-9001', $this->invoice()->gateway_reference);
        $this->assertSame('254700000001', $this->invoice()->payment_phone);
        $sent = null;
        foreach (Http::recorded() as [$request]) { if (str_contains($request->url(), '/collections')) { $sent = $request; } }
        $this->assertNotNull($sent);
        $this->assertSame('https://uat.snapcashpay.com/api/v1/collections', $sent->url(), 'the documented sandbox host and POST /collections');
        $this->assertSame('Bearer scp_key', $this->headerOf($sent, 'authorization'));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{8,64}$/', $this->headerOf($sent, 'idempotency-key'));
        $this->assertSame(4999, $sent['amount'], 'whole shillings, as the Merchant API takes them');
        $this->assertArrayNotHasKey('amount_minor', $sent);
        $this->assertSame('KES', $sent['currency']);
        $this->assertSame('254700000001', $sent['phone']);
        $this->assertSame('mpesa_ke', $sent['network']);
        $this->assertStringStartsWith('PLAT-TEST1-', (string)$sent['client_reference']);
        $this->assertStringEndsWith('/api/platform/snapcashpay/webhook', (string)$sent['notify_url']);
        $attempt = (string)$sent['client_reference'];

        $payload = ['event' => 'payment.succeeded', 'event_id' => 'evt-platform-1', 'data' => ['object' => 'collection', 'client_reference' => $attempt, 'reference' => 'SNP-9001', 'status' => 'succeeded', 'amount' => '4999.00', 'currency' => 'KES', 'phone' => '254700000001']];
        $body = json_encode($payload);
        $this->rawPost('/api/platform/snapcashpay/webhook', $body)->assertStatus(401);
        $this->rawPost('/api/platform/snapcashpay/webhook', $body, ['x-snap-signature' => hash_hmac('sha256', $body, 'nope')])->assertStatus(401);
        $this->rawPost('/api/platform/snapcashpay/webhook', json_encode(['type' => 'payment.succeeded', 'data' => ['merchant_reference' => $attempt, 'amount' => '100.00', 'currency' => 'KES']]), ['x-snap-signature' => hash_hmac('sha256', json_encode(['type' => 'payment.succeeded', 'data' => ['merchant_reference' => $attempt, 'amount' => '100.00', 'currency' => 'KES']]), 'scp_secret')])->assertStatus(200)->assertJson(['status' => 'amount_mismatch']);
        $this->assertSame('processing', $this->invoice()->status);

        $r = $this->rawPost('/api/platform/snapcashpay/webhook', $body, ['x-snap-signature' => hash_hmac('sha256', $body, 'scp_secret')]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('paid', $r->json('status'));
        $this->assertActivated('snapcashpay', 'SNP-9001', $endsBefore);
        $this->rawPost('/api/platform/snapcashpay/webhook', $body, ['x-snap-signature' => hash_hmac('sha256', $body, 'scp_secret')])->assertStatus(200)->assertJson(['status' => 'ignored']);

        // A failed collection puts the invoice back
        DB::table('platform_invoices')->where('id', $this->invoice)->update(['status' => 'processing']);
        $failed = json_encode(['event' => 'payment.failed', 'event_id' => 'evt-platform-2', 'data' => ['object' => 'collection', 'reference' => 'SNP-9001', 'client_reference' => $attempt, 'status' => 'failed', 'failure_code' => 'payer_rejected']]);
        $this->rawPost('/api/platform/snapcashpay/webhook', $failed, ['x-snap-signature' => hash_hmac('sha256', $failed, 'scp_secret')])->assertStatus(200)->assertJson(['status' => 'failed']);
        $this->assertSame('pending', $this->invoice()->status);
        $this->assertNull($this->invoice()->checkout_request_id);
    }

    public function test_admin_records_payments_and_activates_a_package_manually(): void
    {
        $plan = (int)DB::table('platform_plans')->where('code', 'growth')->value('id');
        $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/'.$this->invoice.'/mark-paid', ['method' => 'bitcoin'])->assertStatus(422);
        $r = $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/'.$this->invoice.'/mark-paid', ['method' => 'bank_transfer', 'reference' => 'EQ-TRX-1', 'note' => 'Equity transfer, slip 4451']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('paid', $r->json('invoice.status'));
        $this->assertSame('bank_transfer', $r->json('invoice.payment_method'));
        $this->assertSame('EQ-TRX-1', $r->json('invoice.payment_reference'));
        $this->assertSame('Equity transfer, slip 4451', $r->json('invoice.payment_note'));
        $this->assertStringContainsString('Payment recorded. The package runs until', $r->json('message'));
        $this->assertSame('active', DB::table('platform_subscriptions')->where('id', $this->subscription)->value('status'));
        $list = $this->as($this->adminToken)->getJson('/api/admin/platform-invoices?status=paid');
        $this->assertSame('Equity transfer, slip 4451', $list->json('data.0.payment_note'));
        $this->assertSame('bank_transfer', $list->json('data.0.payment_method'));
        $this->assertSame('Kahawa WiFi', $list->json('data.0.reseller'));
        $endsAfterBank = DB::table('platform_subscriptions')->where('id', $this->subscription)->value('ends_at');

        // Manual activation for cash: extends from the running period, closes the open invoice, keeps a trail
        $stale = DB::table('platform_invoices')->insertGetId(['reseller_id' => $this->reseller, 'platform_subscription_id' => $this->subscription, 'reference' => 'PLAT-STALE', 'amount_minor' => 499900, 'currency' => 'KES', 'status' => 'pending', 'due_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now()]);
        $this->as($this->adminToken)->postJson('/api/admin/resellers/'.$this->reseller.'/activate', ['plan_id' => 9999, 'method' => 'cash'])->assertStatus(404);
        $this->as($this->adminToken)->postJson('/api/admin/resellers/9999/activate', ['plan_id' => $plan, 'method' => 'cash'])->assertStatus(404);
        $this->as($this->ownerToken)->postJson('/api/admin/resellers/'.$this->reseller.'/activate', ['plan_id' => $plan, 'method' => 'cash'])->assertStatus(403);
        $r = $this->as($this->adminToken)->postJson('/api/admin/resellers/'.$this->reseller.'/activate', ['plan_id' => $plan, 'method' => 'cash', 'note' => 'Paid at the office, receipt 0231']);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertStringStartsWith('Package activated manually', $r->json('message'));
        $invoice = DB::table('platform_invoices')->where('id', $r->json('invoice.id'))->first();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('cash', $invoice->payment_method);
        $this->assertSame('Paid at the office, receipt 0231', $invoice->payment_note);
        $this->assertSame(499900, (int)$invoice->amount_minor);
        $this->assertSame($this->reseller, (int)$invoice->reseller_id);
        $subscription = DB::table('platform_subscriptions')->where('id', $r->json('subscription.id'))->first();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan, (int)$subscription->platform_plan_id);
        $this->assertSame(\Illuminate\Support\Carbon::parse($endsAfterBank)->addMonth()->format('Y-m-d H:i:s'), \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('Y-m-d H:i:s'), 'one month on top of the running period');
        $this->assertSame($r->json('ends_at'), \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('Y-m-d H:i:s'));
        $this->assertSame('superseded', DB::table('platform_subscriptions')->where('id', $this->subscription)->value('status'));
        $this->assertSame('void', DB::table('platform_invoices')->where('id', $stale)->value('status'), 'the open invoice of the old period is closed');
        $this->assertSame('Closed by manual activation', DB::table('platform_invoices')->where('id', $stale)->value('payment_note'));
        $this->assertSame('paid', DB::table('platform_invoices')->where('id', $this->invoice)->value('status'), 'settled invoices are untouched');
        $reseller = DB::table('resellers')->where('id', $this->reseller)->first();
        $this->assertSame('active', $reseller->status);
        $this->assertSame($subscription->ends_at, $reseller->subscription_ends_at);
        $audit = json_decode((string)DB::table('audit_events')->where('event', 'platform.subscription_activated_manually')->value('metadata'), true);
        $this->assertSame('cash', $audit['method']);
        $this->assertSame('Paid at the office, receipt 0231', $audit['note']);

        // The reseller sees the new invoice as paid and nothing payable
        $overview = $this->as($this->ownerToken)->getJson('/api/reseller/subscription');
        $this->assertSame('active', $overview->json('subscription.status'));
        $this->assertSame($subscription->ends_at, \Illuminate\Support\Carbon::parse($overview->json('subscription.ends_at'))->format('Y-m-d H:i:s'));
        $this->assertSame([], collect($overview->json('invoices'))->filter(fn ($i) => in_array($i['status'], ['pending', 'processing', 'pending_verification'], true))->values()->all());
        $this->as($this->ownerToken)->postJson('/api/reseller/subscription/invoices/'.$stale.'/pay', ['phone' => '0700000001'])->assertStatus(409);
        $this->as($this->adminToken)->postJson('/api/admin/platform-invoices/'.$stale.'/mark-paid', ['method' => 'cash'])->assertStatus(409);
    }

    public function test_reseller_activates_a_payment_method_with_labelled_keys_only(): void
    {
        $now = now();
        DB::table('payment_method_catalog')->insertGetId(['code' => 'paystack', 'name' => 'Paystack', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('payment_method_catalog')->insertGetId(['code' => 'cash', 'name' => 'Cash', 'category' => 'cash', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/payment-methods');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame(200, $r->status(), $r->content());
        $credentialLookups = array_filter($queries, static fn (array $query): bool => str_contains(strtolower($query['query']), 'reseller_payment_methods'));
        $this->assertCount(1, $credentialLookups, 'Payment method credentials should be fetched in the catalog join, not once per method.');
        $this->assertStringNotContainsString('credentials_encrypted', $r->content());
        $paystack = collect($r->json())->firstWhere('code', 'paystack');
        $this->assertSame(['secret_key', 'public_key', 'environment'], array_column($paystack['credential_fields'], 'key'));
        $this->assertSame([], $paystack['set_keys']);
        $this->assertSame('', $paystack['environment']);
        $this->assertSame([], collect($r->json())->firstWhere('code', 'cash')['credential_fields'], 'cash needs no keys');
        $fields = $this->as($this->ownerToken)->getJson('/api/reseller/credential-fields');
        $this->assertSame(200, $fields->status());
        $this->assertSame(['username', 'password'], array_column($fields->json('router'), 'key'));
        $this->assertSame(['api_key', 'sender_id'], array_column($fields->json('sms.vertext'), 'key'));
        $this->assertSame('secret_key', $fields->json('payment_methods.paystack.0.key'));

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/paystack', ['credentials' => ['public_key' => 'pk_1', 'rogue' => 'x'], 'fee_routing' => 'split']);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('Paystack secret key', $r->json('message'));
        $this->assertSame(0, DB::table('reseller_payment_methods')->count());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/paystack', ['credentials' => ['secret_key' => 'sk_live_X', 'public_key' => 'pk_1', 'environment' => 'live', 'rogue' => 'x'], 'fee_routing' => 'split', 'priority' => 5]);
        $this->assertSame(200, $r->status(), $r->content());
        $stored = json_decode(Crypt::decryptString((string)DB::table('reseller_payment_methods')->value('credentials_encrypted')), true);
        $this->assertSame(['secret_key' => 'sk_live_X', 'public_key' => 'pk_1', 'environment' => 'live'], $stored, 'undeclared keys are dropped');
        $this->assertSame('split', DB::table('reseller_payment_methods')->value('fee_routing'));
        $this->assertSame(5, (int)DB::table('reseller_payment_methods')->value('priority'));
        $list = $this->as($this->ownerToken)->getJson('/api/reseller/payment-methods');
        $row = collect($list->json())->firstWhere('code', 'paystack');
        $this->assertTrue((bool)$row['reseller_enabled']);
        $this->assertSame('live', $row['environment']);
        $this->assertEqualsCanonicalizing(['secret_key', 'public_key', 'environment'], $row['set_keys']);
        $this->assertStringNotContainsString('sk_live_X', $list->content());
        $this->assertStringNotContainsString('sk_live_X', (string)DB::table('audit_events')->where('event', 'payment_method.activated')->value('metadata'));

        // A blank key keeps the stored secret; a new public key replaces the old one
        $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/paystack', ['credentials' => ['public_key' => 'pk_2', 'secret_key' => '']])->assertStatus(200);
        $stored = json_decode(Crypt::decryptString((string)DB::table('reseller_payment_methods')->value('credentials_encrypted')), true);
        $this->assertSame('sk_live_X', $stored['secret_key']);
        $this->assertSame('pk_2', $stored['public_key']);
        $this->assertSame('live', $stored['environment']);

        // A method without keys activates with an empty set; unknown codes and agents are refused
        $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/cash', [])->assertStatus(200);
        $this->assertSame(2, DB::table('reseller_payment_methods')->count());
        $this->as($this->ownerToken)->putJson('/api/reseller/payment-methods/nope', ['credentials' => []])->assertStatus(404);
        $this->as($this->agentToken)->putJson('/api/reseller/payment-methods/cash', [])->assertStatus(403);
        $this->as($this->agentToken)->getJson('/api/reseller/payment-methods')->assertStatus(200);
    }
}
