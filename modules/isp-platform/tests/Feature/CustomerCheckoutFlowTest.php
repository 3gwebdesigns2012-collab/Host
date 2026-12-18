<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Captive-portal checkout for returning and new customers: a known number goes straight to payment; a new customer
 * gives a name once and, when the admin switches on `portal_customer_otp`, verifies the number by SMS code and then
 * continues to pay the chosen package. The switch ships OFF (no feature_flags row = no code asked).
 */
final class CustomerCheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    private int $reseller;
    private int $package;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_clients')->insert(['reseller_id' => $this->reseller, 'name' => 'Ann Wanjiru', 'phone' => '254700000001', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        // The method exists in the catalogue; this reseller has not configured it, so a checkout that passes the
        // customer gate stops exactly at "Reseller has not configured this payment method".
        DB::table('payment_method_catalog')->insert(['code' => 'mpesa_paybill', 'name' => 'M-Pesa Paybill', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private int $idem = 0;

    /** The checkout requires an Idempotency-Key (the portal sends one per purchase attempt). */
    private function checkout(array $body)
    {
        return $this->withHeaders(['Idempotency-Key' => 'flow-test-'.(++$this->idem)])->postJson('/api/portal/kahawa-wifi/checkout', $body);
    }

    /** @return array<string,mixed> */
    private function lookup(string $phone): array
    {
        return $this->postJson('/api/portal/kahawa-wifi/customer/lookup', ['phone' => $phone])->assertOk()->json();
    }

    public function test_the_lookup_recognises_returning_customers_and_the_code_switch_ships_off(): void
    {
        $this->assertTrue($this->lookup('0700000001')['returning']);
        $this->assertFalse($this->lookup('0700000001')['otp_required']);
        $new = $this->lookup('0712345678');
        $this->assertFalse($new['returning']);
        $this->assertFalse($new['otp_required'], 'no feature_flags row: the SMS code stays off until the admin switches it on');
        $this->assertSame('254712345678', $new['phone']);
        $this->assertSame(422, $this->postJson('/api/portal/kahawa-wifi/customer/lookup', ['phone' => '12345'])->getStatusCode());
    }

    public function test_new_customers_verify_by_sms_once_the_admin_switches_the_code_on_then_pay_the_chosen_package(): void
    {
        DB::table('feature_flags')->insert(['key' => 'portal_customer_otp', 'label' => 'Verify new customers by SMS', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue($this->lookup('0712345678')['otp_required']);
        $this->assertFalse($this->lookup('0700000001')['otp_required'], 'returning customers are never asked again');
        $this->assertSame(502, $this->postJson('/api/portal/kahawa-wifi/customer/otp', ['phone' => '0712345678'])->getStatusCode(), 'no SMS provider configured yet');

        DB::table('sms_provider_settings')->insert(['scope_key' => 'platform', 'provider' => 'vertext', 'credentials_encrypted' => Crypt::encryptString(json_encode(['api_key' => 'test-key'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $code = null;
        Http::fake(static function ($request) use (&$code) {
            if (preg_match('/code is (\d{6})/', (string) $request->body(), $m) === 1) { $code = $m[1]; }
            return Http::response(['status' => 'sent'], 200);
        });
        // Sign-up asks for the name once, then for the code; the package chosen first is kept for the payment step.
        $this->assertSame(422, $this->checkout(['package_id' => $this->package, 'phone' => '0712345678', 'method' => 'mpesa_paybill'])->getStatusCode());
        $gate = $this->checkout(['package_id' => $this->package, 'phone' => '0712345678', 'name' => 'Jane', 'method' => 'mpesa_paybill'])->assertStatus(428)->json();
        $this->assertTrue($gate['verification_required']);
        $this->assertSame('254712345678', $gate['phone']);
        $this->assertNotNull($code, 'the SMS carried a 6-digit code');
        $this->assertDatabaseHas('verification_codes', ['reseller_id' => $this->reseller, 'destination' => '254712345678']);
        $this->assertSame(429, $this->postJson('/api/portal/kahawa-wifi/customer/otp', ['phone' => '0712345678'])->getStatusCode(), 'a second code within a minute is throttled');
        $this->assertSame(422, $this->postJson('/api/portal/kahawa-wifi/customer/verify', ['phone' => '0712345678', 'code' => '000000'])->getStatusCode(), 'a wrong code is refused');
        $token = (string) $this->postJson('/api/portal/kahawa-wifi/customer/verify', ['phone' => '0712345678', 'code' => $code])->assertOk()->json('token');
        $this->assertGreaterThan(20, strlen($token));
        $this->assertStringContainsString('.', $token);
        // With the signed token the checkout passes the gate and reaches the payment step (which stops only because
        // this reseller has not configured the payment method in the test database).
        $resume = $this->checkout(['package_id' => $this->package, 'phone' => '0712345678', 'name' => 'Jane', 'method' => 'mpesa_paybill', 'signup_token' => $token]);
        $this->assertSame(422, $resume->getStatusCode());
        $this->assertArrayNotHasKey('verification_required', $resume->json());
        $this->assertSame('Reseller has not configured this payment method', $resume->json('message'));
        $this->assertDatabaseHas('audit_events', ['reseller_id' => $this->reseller, 'event' => 'portal.customer_verified']);
    }

    public function test_returning_customers_skip_the_code_and_go_straight_to_payment(): void
    {
        DB::table('feature_flags')->insert(['key' => 'portal_customer_otp', 'label' => 'Verify new customers by SMS', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->checkout(['package_id' => $this->package, 'phone' => '0700000001', 'method' => 'mpesa_paybill']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertArrayNotHasKey('verification_required', $response->json());
        $this->assertSame('Reseller has not configured this payment method', $response->json('message'));
        $this->assertDatabaseCount('verification_codes', 0);
    }
}
