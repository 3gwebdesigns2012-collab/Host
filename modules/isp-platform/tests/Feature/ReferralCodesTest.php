<?php

namespace Tests\Feature;

use App\Services\Billing\ReferralService;
use App\Services\Routeros\RouterGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

/** Referral codes for hotspot customers (5.30): lazy code assignment, first-purchase credit for referrer and referee, idempotence, self-referral refusal. */
final class ReferralCodesTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $package = 0;
    private int $ann = 0;
    private int $ben = 0;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory(new FakeRouterGateway()));
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'KAHAWA'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd']);
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->ben = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ben', 'phone' => '254700000012', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('payment_method_catalog')->insert(['code' => 'mpesa_paybill', 'name' => 'M-Pesa Paybill / Till (manual confirmation)', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $catalog = DB::table('payment_method_catalog')->where('code', 'mpesa_paybill')->value('id');
        DB::table('reseller_payment_methods')->insert(['reseller_id' => $reseller, 'payment_method_catalog_id' => $catalog, 'credentials_encrypted' => Crypt::encryptString(json_encode(['paybill' => '123456'])), 'enabled' => true, 'priority' => 10, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    /** A succeeded purchase with an active bundle, stamped with a referral code. */
    private function buy(int $client, ?string $referralCode = null, ?int $referrerId = null): array
    {
        $now = now(); $seq = ++$this->seq;
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'internet_package_id' => $this->package, 'provider' => 'mpesa_stk', 'reference' => 'NB-buy-'.$seq, 'provider_reference' => 'MP-buy-'.$seq, 'idempotency_key' => 'idem-buy-'.$seq, 'amount_minor' => 1000, 'currency' => 'KES', 'status' => 'succeeded', 'provider_metadata' => json_encode(['phone' => '254700000011', 'channel' => 'mpesa', 'referral_code' => $referralCode, 'referrer_id' => $referrerId]), 'created_at' => $now, 'updated_at' => $now]);
        $paidUntil = $now->copy()->addDay()->addSeconds($seq);
        $session = DB::table('client_sessions')->insertGetId(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', 'tok-buy-'.$seq), 'status' => 'active', 'paid_until' => $paidUntil, 'created_at' => $now, 'updated_at' => $now]);
        return ['payment' => $payment, 'session' => $session, 'paid_until' => $paidUntil->getTimestamp()];
    }

    private function reconcile(): string
    {
        Http::swap(new Factory());
        Http::fake(['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => []]], 200)]);
        Artisan::call('platform:reconcile');
        return Artisan::output();
    }

    public function test_every_client_gets_a_shareable_code_through_the_portal_and_the_clients_list(): void
    {
        $ann = DB::table('isp_clients')->where('id', $this->ann)->first();
        $this->assertNull($ann->referral_code);
        $code = ReferralService::codeFor($ann);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{7}$/', $code);
        $this->assertStringNotContainsString('0', $code); $this->assertStringNotContainsString('O', $code); $this->assertStringNotContainsString('1', $code);
        $this->assertSame($code, DB::table('isp_clients')->where('id', $this->ann)->value('referral_code'));
        $this->assertSame($code, ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ann)->first()), 'stable once assigned');
        $this->assertSame($this->ann, (int)ReferralService::referrerFor($this->reseller, strtolower($code))->id, 'codes are case-insensitive');
        $this->assertNull(ReferralService::referrerFor($this->reseller, 'ZZZZZZZ'));
        $this->assertSame($code, DB::table('isp_clients')->where('id', $this->ann)->value('referral_code'));

        // A second client never gets the same code
        $this->assertNotSame($code, ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ben)->first()));

        $r = $this->as($this->ownerToken)->getJson('/api/reseller/clients?search=254700000011');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame($code, $r->json('data.0.referral_code'));
    }

    public function test_referral_settings_are_validated_and_persisted(): void
    {
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['referral' => ['enabled' => true, 'referrer_minutes' => 120, 'referee_minutes' => 30]]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(['enabled' => true, 'referrer_minutes' => 120, 'referee_minutes' => 30], $r->json('settings.referral'));
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['referral' => ['enabled' => false]])->assertStatus(200);
        $this->assertSame(['enabled' => false, 'referrer_minutes' => 120, 'referee_minutes' => 30], $this->as($this->ownerToken)->getJson('/api/reseller/billing/settings')->json('settings.referral'), 'a partial patch keeps the other values');
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['referral' => ['referrer_minutes' => 99999]])->assertStatus(422);
        $this->assertSame(['enabled' => false, 'referrer_minutes' => 120, 'referee_minutes' => 30], \App\Services\Billing\InvoiceService::settingsFor($this->reseller)['referral'], 'the rejected patch changed nothing');
    }

    public function test_a_first_purchase_with_a_code_credits_the_referrer_and_the_new_customer_once(): void
    {
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($this->reseller, ['referral' => ['enabled' => true, 'referrer_minutes' => 60, 'referee_minutes' => 30]]);
        $annCode = ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ann)->first());
        $referrerPurchase = $this->buy($this->ann);
        $before = DB::table('client_sessions')->where('id', $referrerPurchase['session'])->value('paid_until');

        $out = $this->reconcile();
        $this->assertSame(0, preg_match('/referral_credits: (\d+)/', $out, $m) ? (int)$m[1] : -1, 'no code on the payment, nothing to credit');

        // Ben, a brand-new customer, buys with Ann's code
        $newbie = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Cyd', 'phone' => '254700000013', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $purchase = $this->buy($newbie, $annCode, $this->ann);
        $out = $this->reconcile();
        $this->assertSame(2, preg_match('/referral_credits: (\d+)/', $out, $m) ? (int)$m[1] : -1, 'referrer and referee both credited');

        $after = DB::table('client_sessions')->where('id', $referrerPurchase['session'])->value('paid_until');
        $this->assertSame(strtotime($before) + 60 * 60, strtotime($after), 'Ann gained 60 minutes on her active bundle');
        $this->assertSame($purchase['paid_until'] + 30 * 60, strtotime(DB::table('client_sessions')->where('id', $purchase['session'])->value('paid_until')), 'Cyd gained 30 welcome minutes');
        $cyd = DB::table('isp_clients')->where('id', $newbie)->first();
        $this->assertSame($this->ann, (int)$cyd->referred_by); $this->assertNotNull($cyd->referred_at);

        $redeemed = DB::table('audit_events')->where('event', 'client.referral_redeemed')->get();
        $this->assertCount(1, $redeemed);
        $this->assertSame($purchase['payment'], (int)$redeemed[0]->subject_id);
        $this->assertTrue(json_decode((string)$redeemed[0]->metadata, true)['applied']);
        $this->assertSame(2, DB::table('audit_events')->where('event', 'session.referral_bonus')->count());
        $this->assertSame(2, DB::table('sms_logs')->where('campaign', 'referral')->count(), 'one SMS to the referrer, one to the new customer');
        $this->assertSame(1, DB::table('sms_logs')->where('campaign', 'referral')->where('recipient', 'like', '%700000011')->count());
        $this->assertSame(1, DB::table('sms_logs')->where('campaign', 'referral')->where('recipient', 'like', '%700000013')->count());

        // Running reconcile again credits nothing twice
        $out = $this->reconcile();
        $this->assertSame(0, preg_match('/referral_credits: (\d+)/', $out, $m) ? (int)$m[1] : -1);
        $this->assertSame($after, DB::table('client_sessions')->where('id', $referrerPurchase['session'])->value('paid_until'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'client.referral_redeemed')->count());
    }

    public function test_self_referral_unknown_codes_repeat_buyers_and_disabled_programme_do_not_credit(): void
    {
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($this->reseller, ['referral' => ['enabled' => true, 'referrer_minutes' => 60, 'referee_minutes' => 30]]);
        $annCode = ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ann)->first());
        $benCode = ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ben)->first());
        $this->assertNull(ReferralService::validateAtCheckout($this->reseller, '254700000011', $annCode), 'Ann cannot refer herself');
        $this->assertSame($this->ann, (int)ReferralService::validateAtCheckout($this->reseller, '0700000013', $annCode)->id, 'a local-format buyer phone still matches another customer');
        $this->assertNull(ReferralService::validateAtCheckout($this->reseller, '254700000013', 'NOPE123'));

        // Ben buys twice with Ann's code: only a first purchase counts
        $this->buy($this->ben, $annCode, $this->ann);
        $this->buy($this->ben, $annCode, $this->ann);
        // Ann refers herself with her own code
        $self = $this->buy($this->ann, $annCode, $this->ann);
        // A code nobody owns
        $this->buy($this->ben, $benCode, $this->ben);
        $out = $this->reconcile();
        $this->assertSame(2, preg_match('/referral_credits: (\d+)/', $out, $m) ? (int)$m[1] : -1, 'only Ben\'s first purchase counts: it credits Ann (referrer) and Ben (welcome minutes)');
        $reasons = DB::table('audit_events')->where('event', 'client.referral_redeemed')->orderBy('id')->get()->map(static fn($e) => json_decode((string)$e->metadata, true)['reason']);
        $this->assertSame([null, 'not_first_purchase', 'self_referral', 'self_referral'], $reasons->values()->all());
        $this->assertSame(2, DB::table('audit_events')->where('event', 'session.referral_bonus')->count(), 'one bonus for Ann, one welcome bundle extension for Ben');
        $this->assertSame($this->ann, (int)DB::table('isp_clients')->where('id', $this->ben)->value('referred_by'));

        // Disabled programme: a new purchase with a valid code records nothing
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($this->reseller, ['referral' => ['enabled' => false]]);
        $dan = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Dan', 'phone' => '254700000014', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->buy($dan, $annCode, $this->ann);
        $before = DB::table('audit_events')->count();
        $this->reconcile();
        $this->assertSame($before, DB::table('audit_events')->count());
        unset($self);
    }

    public function test_checkout_only_stamps_a_valid_code_and_the_portal_session_shows_the_customers_own_code(): void
    {
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($this->reseller, ['referral' => ['enabled' => true, 'referrer_minutes' => 60]]);
        $annCode = ReferralService::codeFor(DB::table('isp_clients')->where('id', $this->ann)->first());
        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254700000099', 'method' => 'mpesa_paybill', 'referral_code' => strtolower($annCode), 'idempotency_key' => 'referral-0001']);
        $this->assertSame(202, $r->status(), $r->content());
        $meta = json_decode((string)DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_metadata'), true);
        $this->assertSame($annCode, $meta['referral_code']); $this->assertSame($this->ann, (int)$meta['referrer_id']);

        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '0700000099', 'method' => 'mpesa_paybill', 'referral_code' => 'NOPE123', 'idempotency_key' => 'referral-0002']);
        $meta = json_decode((string)DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_metadata'), true);
        $this->assertNull($meta['referral_code'], 'an unknown code is ignored, not rejected');
        $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254700000099', 'method' => 'mpesa_paybill', 'referral_code' => str_repeat('A', 40), 'idempotency_key' => 'referral-0003'])->assertStatus(422);

        // The portal session exposes the customer's own code so the captive portal can show "share your code"
        $session = DB::table('client_sessions')->where('billing_payment_id', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('id'))->first();
        $token = 'tok-portal-'.bin2hex(random_bytes(8));
        DB::table('client_sessions')->where('id', $session->id)->update(['session_token_hash' => hash('sha256', $token)]);
        $r = $this->withToken($token)->getJson('/api/portal/session');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{7}$/', $r->json('session.referral_code'));
        $this->assertNull($r->json('session.referred_by'));
    }
}
