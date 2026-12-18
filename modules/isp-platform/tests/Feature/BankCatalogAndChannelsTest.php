<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Bank Paybill catalogue on invoices and the portal (7.08); Airtel Money / Telkom Money channels (7.06). */
final class BankCatalogAndChannelsTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $package = 0;
    private int $snapCatalog = 0;
    private int $darjaCatalog = 0;
    private int $darajaCatalog = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->snapCatalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'snapcashpay', 'name' => 'SnapCashPay (M-Pesa, Airtel Money, Telkom Money)', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->darjaCatalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'mpesa_daraja', 'name' => 'M-Pesa STK push', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function activate(int $catalog, array $credentials): void
    {
        DB::table('reseller_payment_methods')->insert(['reseller_id' => $this->reseller, 'payment_method_catalog_id' => $catalog, 'credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)), 'enabled' => true, 'priority' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeSnapCash(): void
    {
        Http::swap(new Factory());
        Http::fake(fn ($request) => str_contains($request->url(), '/collections') ? Http::response(['object' => 'collection', 'reference' => 'SNP-1', 'status' => 'processing', 'amount' => '10.00', 'currency' => 'KES', 'network' => 'airtel_ke'], 202) : Http::response(['message' => 'unexpected'], 500));
    }

    public function test_public_bank_catalogue_lists_paybill_numbers(): void
    {
        $r = $this->getJson('/api/banks');
        $this->assertSame(200, $r->status(), $r->content());
        $banks = collect($r->json('banks'))->keyBy('code');
        $this->assertGreaterThanOrEqual(15, $banks->count());
        $this->assertSame('522522', $banks['kcb']['paybill']);
        $this->assertSame('247247', $banks['equity']['paybill']);
        $this->assertSame('KCB Bank', $banks['kcb']['name']);
        foreach ($banks as $bank) { $this->assertMatchesRegularExpression('/^\d{5,6}$/', $bank['paybill']); $this->assertNotSame('', $bank['account_rule']); }
        $this->assertStringContainsString('confirm with your bank', $r->json('note'));
    }

    public function test_invoice_settings_carry_bank_transfer_instructions_onto_the_printed_invoice_and_portal(): void
    {
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['bank_name' => 'Equity', 'bank_account' => '0451234567890', 'bank_instructions' => 'Use your account number as the M-Pesa account reference']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('Equity', $r->json('settings.bank_name'));
        $this->assertSame('0451234567890', $r->json('settings.bank_account'));

        $r = $this->as($this->ownerToken)->getJson('/api/reseller/billing/settings');
        $this->assertSame('Equity', $r->json('settings.bank_name'));

        $portal = $this->getJson('/api/portal/kahawa-wifi/packages');
        $this->assertSame(200, $portal->status(), $portal->content());
        $this->assertSame('Equity Bank', $portal->json('bank_transfer.name'));
        $this->assertSame('247247', $portal->json('bank_transfer.paybill'));
        $this->assertSame('0451234567890', $portal->json('bank_transfer.account_number'));
        $this->assertSame(['mpesa' => false, 'airtel' => false, 'telkom' => false], $portal->json('channels'), 'no payment method configured yet');

        $invoice = DB::table('billing_invoices')->insertGetId(['reseller_id' => $this->reseller, 'number' => 'INV-0001', 'buyer' => json_encode(['name' => 'Ann']), 'lines' => json_encode([['description' => 'Monthly 10M', 'quantity' => 1, 'unit_minor' => 100000, 'vat_minor' => 0, 'total_minor' => 100000]]), 'subtotal_minor' => 100000, 'vat_minor' => 0, 'vat_rate_bp' => 0, 'total_minor' => 100000, 'currency' => 'KES', 'status' => 'issued', 'issued_at' => now(), 'due_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
        $url = URL::temporarySignedRoute('invoice.print', now()->addMinutes(5), ['invoice' => $invoice]);
        $html = $this->get($url);
        $this->assertSame(200, $html->status());
        $html->assertSee('Equity Bank', false)->assertSee('247247', false)->assertSee('0451234567890', false)->assertSee('Use your account number as the M-Pesa account reference', false);
    }

    public function test_unmatched_bank_name_still_prints_the_resellers_own_details(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['bank_name' => 'Kahawa SACCO', 'bank_paybill' => '999999', 'bank_account' => 'KB-77'])->assertStatus(200);
        $portal = $this->getJson('/api/portal/kahawa-wifi/packages');
        $this->assertSame('Kahawa SACCO', $portal->json('bank_transfer.name'));
        $this->assertNull($portal->json('bank_transfer.code'));
        $this->assertSame('999999', $portal->json('bank_transfer.paybill'));
        $this->assertSame('KB-77', $portal->json('bank_transfer.account_number'));
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['bank_name' => null])->assertStatus(200);
        $this->assertNull($this->getJson('/api/portal/kahawa-wifi/packages')->json('bank_transfer'));
    }

    public function test_airtel_and_telkom_channels_are_only_offered_through_the_aggregator(): void
    {
        $this->activate($this->darjaCatalog, ['consumer_key' => 'ck', 'consumer_secret' => 'cs', 'short_code' => '174379', 'passkey' => 'pk']);
        $portal = $this->getJson('/api/portal/kahawa-wifi/packages');
        $this->assertSame(['mpesa' => true, 'airtel' => false, 'telkom' => false], $portal->json('channels'));

        // Airtel Money through a direct STK push cannot be collected
        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'mpesa_daraja', 'channel' => 'airtel', 'idempotency_key' => 'chan-0001']);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('aggregated checkout', $r->json('message'));
        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'snapcashpay', 'channel' => 'airtel', 'idempotency_key' => 'chan-0002']);
        $this->assertSame(422, $r->status(), 'aggregator not configured yet');
        $this->assertStringContainsString('configured', $r->json('message'));

        $this->activate($this->snapCatalog, ['api_key' => 'key', 'webhook_secret' => 'secret', 'environment' => 'sandbox', 'channels' => ['mpesa', 'airtel', 'telkom']]);
        $portal = $this->getJson('/api/portal/kahawa-wifi/packages');
        $this->assertSame(['mpesa' => true, 'airtel' => true, 'telkom' => false], $portal->json('channels'), 'Snap Pay collects on M-Pesa and Airtel Money; Telkom Money is not one of its networks');

        $this->fakeSnapCash();
        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'snapcashpay', 'channel' => 'airtel', 'idempotency_key' => 'chan-0003']);
        $this->assertSame(202, $r->status(), $r->content());
        $sent = collect(Http::recorded())->map(static fn($pair) => $pair[0])->first(static fn($request) => str_contains($request->url(), '/collections'));
        $this->assertNotNull($sent);
        $this->assertSame('https://uat.snapcashpay.com/api/v1/collections', $sent->url(), 'the documented sandbox host and POST /collections');
        $this->assertSame('airtel_ke', $sent['network']);
        $this->assertSame(10, $sent['amount']);
        $this->assertSame('SNP-1', DB::table('billing_payments')->where('reference', $r->json('reference'))->value('provider_reference'));
        $payment = DB::table('billing_payments')->where('reference', $r->json('reference'))->first();
        $this->assertSame('airtel', json_decode((string)$payment->provider_metadata, true)['channel']);

        // A channel the reseller has switched off on the aggregator is refused
        DB::table('reseller_payment_methods')->where('reseller_id', $this->reseller)->where('payment_method_catalog_id', $this->snapCatalog)->update(['credentials_encrypted' => Crypt::encryptString(json_encode(['api_key' => 'key', 'webhook_secret' => 'secret', 'channels' => ['mpesa']], JSON_THROW_ON_ERROR))]);
        $this->getJson('/api/portal/kahawa-wifi/packages')->assertJsonPath('channels', ['mpesa' => true, 'airtel' => false, 'telkom' => false]);
        $r = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'snapcashpay', 'channel' => 'telkom', 'idempotency_key' => 'chan-0004']);
        $this->assertSame(422, $r->status());
        $this->assertStringContainsString('not available', $r->json('message'));
        $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->package, 'phone' => '254712345678', 'method' => 'snapcashpay', 'channel' => 'orange', 'idempotency_key' => 'chan-0005'])->assertStatus(422);
    }
}
