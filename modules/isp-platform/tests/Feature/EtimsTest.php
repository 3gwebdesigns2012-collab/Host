<?php
namespace Tests\Feature;

use App\Services\Billing\EtimsService;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class EtimsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $ids = [];
    private string $ownerToken = '';
    private string $agentToken = '';

    protected function setUp(): void
    {
        parent::setUp();
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann Mwangi', 'phone' => '254712345678', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'client' => $client, 'package' => $package];
        $this->service()->updateSettings($reseller, ['vat_registered' => true, 'vat_number' => 'P051234567Q', 'business_name' => 'Kahawa WiFi Ltd']);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function service(): InvoiceService { return $this->app->make(InvoiceService::class); }
    private function etims(): EtimsService { return $this->app->make(EtimsService::class); }

    private function succeededPayment(int $amount = 11600): int
    {
        return DB::table('billing_payments')->insertGetId(['reseller_id' => $this->ids['reseller'], 'isp_client_id' => $this->ids['client'], 'internet_package_id' => $this->ids['package'], 'provider' => 'mpesa', 'reference' => 'MP-ET'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(10)), 'amount_minor' => $amount, 'currency' => 'KES', 'status' => 'succeeded', 'provider_reference' => 'QGH7ET'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(6)), 'provider_metadata' => json_encode(['phone' => '254712345678']), 'created_at' => now()->subMinutes(5), 'updated_at' => now()]);
    }

    private function invoiceFor(int $amount = 11600): array
    {
        return $this->service()->issueForPayment(DB::table('billing_payments')->where('id', $this->succeededPayment($amount))->first());
    }

    private function fakeKra(array $declaration = ['resultCd' => '000', 'resultMsg' => 'Succeeded', 'rcptNo' => 'E-20261202-000123', 'qrCode' => 'QR|KRA|Kahawa|INV-202612-0001|116.00', 'invcNo' => 'KRA-INV-7731'], int $loginStatus = 200): void
    {
        \Illuminate\Support\Facades\Cache::forget('etims:token:'.$this->ids['reseller'].':sandbox');
        Http::swap(new \Illuminate\Http\Client\Factory()); // Http::fake() accumulates stubs on one Factory; start clean so later fakes override earlier ones
        Http::fake([
            'kra.go.ke/auth/token' => Http::response(['token' => 'kra-token-1', 'exp' => '2026-12-02 21:00:00'], $loginStatus),
            'kra.go.ke/sales/declaration' => Http::response($declaration, 200),
        ]);
    }

    private function enableEtims(array $extra = []): void
    {
        $this->etims()->updateSettings($this->ids['reseller'], ['enabled' => true, 'env' => 'sandbox', 'sdc_id' => 'SDC-KAHAWA-01', 'sdc_name' => 'Kahawa branch', 'client_id' => 'cid-123', 'client_secret' => 'sekret-value'] + $extra);
    }

    public function test_settings_hide_secrets_and_only_managers_may_change_them(): void
    {
        $defaults = $this->as($this->agentToken)->getJson('/api/reseller/billing/etims')->assertStatus(200);
        self::assertFalse($defaults->json('settings.enabled'));
        self::assertFalse($defaults->json('settings.configured'));
        self::assertSame('sandbox', $defaults->json('settings.env'));
        self::assertSame('https://etims-api-sandbox.kra.go.ke', $defaults->json('settings.endpoint'));
        self::assertSame('INTERNET-SVC', $defaults->json('settings.item_code'));

        $this->as($this->agentToken)->putJson('/api/reseller/billing/etims', ['enabled' => true])->assertStatus(403);
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/etims', ['enabled' => true, 'sdc_id' => 'SDC-1', 'client_id' => 'cid-123', 'client_secret' => 'sekret-value'])
            ->assertStatus(200)->assertJsonPath('settings.configured', true)->assertJsonPath('settings.client_id_set', true)->assertJsonPath('settings.enabled', true);
        $stored = json_decode(Crypt::decryptString((string)DB::table('resellers')->where('id', $this->ids['reseller'])->value('etims_credentials_encrypted')), true);
        self::assertSame(['client_id' => 'cid-123', 'client_secret' => 'sekret-value'], $stored);
        $billing = json_decode((string)DB::table('resellers')->where('id', $this->ids['reseller'])->value('billing_settings'), true);
        self::assertStringNotContainsString('sekret', json_encode($billing));
        $again = $this->as($this->ownerToken)->putJson('/api/reseller/billing/etims', ['sdc_name' => 'Head office', 'env' => 'production', 'auto_submit' => false])->assertStatus(200);
        self::assertStringNotContainsString('sekret', $again->getContent());
        self::assertSame('Head office', $again->json('settings.sdc_name'));
        self::assertSame('https://etims-api.kra.go.ke', $again->json('settings.endpoint'));
        self::assertFalse($again->json('settings.auto_submit'));
        self::assertSame('sekret-value', json_decode(Crypt::decryptString((string)DB::table('resellers')->where('id', $this->ids['reseller'])->value('etims_credentials_encrypted')), true)['client_secret'], 'omitting the secret keeps the stored one');
    }

    public function test_invoice_is_declared_to_etims_and_receipt_and_qr_are_stored_and_printed(): void
    {
        $this->fakeKra();
        $this->enableEtims();
        $invoice = $this->invoiceFor(11600);

        $response = $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims');
        self::assertSame(200, $response->status(), $response->content());
        $response->assertJsonPath('submission.status', 'submitted')->assertJsonPath('submission.receipt_no', 'E-20261202-000123');
        $row = DB::table('billing_invoices')->where('id', $invoice['id'])->first();
        self::assertSame('submitted', $row->etims_status);
        self::assertSame('E-20261202-000123', $row->etims_receipt_no);
        self::assertStringStartsWith('QR|KRA', (string)$row->etims_qr);
        self::assertNotNull($row->etims_submitted_at);
        self::assertNull($row->etims_error);
        self::assertSame('E-20261202-000123', json_decode((string)$row->etims_response, true)['rcptNo']);
        self::assertSame(1, DB::table('audit_events')->where('event', 'invoice.etims_submitted')->count());

        Http::assertSent(function ($request) use ($invoice) {
            if (! str_contains($request->url(), '/auth/token')) { return false; }
            $reqTime = $request->header('reqtime')[0] ?? null;
            return $request['grant_type'] === 'client_credentials' && $request['client_id'] === 'cid-123' && $request['signature'] === hash('sha256', 'cid-123sekret-value'.$reqTime);
        });
        Http::assertSent(function ($request) use ($invoice) {
            if (! str_contains($request->url(), '/sales/declaration')) { return false; }
            $d = $request['declaration'];
            return ($request->header('Authorization')[0] ?? null) === 'Bearer kra-token-1'
                && $d['trdInvcNo'] === $invoice['number'] && $d['sdcId'] === 'SDC-KAHAWA-01' && $d['invoiceType'] === 'Cash Sale' && $d['pmtType'] === '04'
                && $d['totTaxblAmt'] === '100.00' && $d['taxAmt'] === '16.00' && $d['totAmt'] === '116.00' && $d['custTin'] === 'P000000000Z'
                && $d['custName'] === 'Ann Mwangi' && $d['custMobile'] === '254712345678' && $d['items'][0]['itemCd'] === 'INTERNET-SVC' && $d['items'][0]['taxblAmt'] === '100.00'
                && strlen($d['trdInvcSdt']) === 14;
        });
        self::assertSame(2, count(Http::recorded()), 'one login and one declaration; the token is cached for the reseller');

        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(409);
        $this->as($this->agentToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(403);
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/9999/etims')->assertStatus(404);
        $this->get($invoice['print_url'])->assertStatus(200)->assertSee('E-20261202-000123')->assertSee('QR|KRA|Kahawa');
        self::assertSame(1, (int)$this->as($this->agentToken)->getJson('/api/reseller/billing/etims')->json('counts.submitted'));
        unset($response);
    }

    public function test_rejections_and_outages_are_recorded_and_can_be_retried(): void
    {
        $this->fakeKra(['resultCd' => '001', 'resultMsg' => 'Invalid client credentials']);
        $this->enableEtims();
        $invoice = $this->invoiceFor();

        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(502)->assertJsonPath('submission.status', 'failed');
        $row = DB::table('billing_invoices')->where('id', $invoice['id'])->first();
        self::assertSame('failed', $row->etims_status);
        self::assertStringContainsString('Invalid client credentials', (string)$row->etims_error);
        self::assertStringContainsString('resultCd 001', (string)$row->etims_error);
        self::assertNull($row->etims_receipt_no);
        self::assertSame(1, DB::table('audit_events')->where('event', 'invoice.etims_failed')->count());

        $this->fakeKra([], 401);
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(502);
        self::assertStringContainsString('login failed', (string)DB::table('billing_invoices')->where('id', $invoice['id'])->value('etims_error'));

        $this->fakeKra();
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(200)->assertJsonPath('submission.status', 'submitted');
        self::assertNull(DB::table('billing_invoices')->where('id', $invoice['id'])->value('etims_error'), 'a successful retry clears the error');
    }

    public function test_submission_is_refused_when_etims_is_disabled_or_incomplete(): void
    {
        $this->fakeKra();
        $invoice = $this->invoiceFor();
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(409);
        $this->etims()->updateSettings($this->ids['reseller'], ['enabled' => true, 'client_id' => 'cid', 'client_secret' => 'secret']);
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$invoice['id'].'/etims')->assertStatus(409)->assertJsonPath('message', 'Enter the eTIMS sales device controller (SDC) code before submitting.');
        self::assertSame(0, Http::recorded()->count(), 'nothing is sent to KRA until the profile is complete');
        $voided = $this->service()->create($this->ids['reseller'], ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'x', 'unit_minor' => 100]]]);
        $this->service()->void($this->ids['reseller'], $voided['id'], 'test');
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/'.$voided['id'].'/etims')->assertStatus(409);
    }

    public function test_invoices_run_submits_pending_invoices_when_auto_submit_is_on(): void
    {
        $this->fakeKra();
        $this->enableEtims();
        $invoice = $this->invoiceFor();
        self::assertSame(0, Artisan::call('invoices:run', ['--reminders' => true]));
        self::assertSame('submitted', (string)DB::table('billing_invoices')->where('id', $invoice['id'])->value('etims_status'), (string)DB::table('billing_invoices')->where('id', $invoice['id'])->value('etims_error'));
        self::assertSame(1, Http::recorded()->filter(static fn($pair) => str_contains($pair[0]->url(), '/sales/declaration'))->count(), 'a submitted invoice is never declared twice');

        $this->etims()->updateSettings($this->ids['reseller'], ['auto_submit' => false]);
        $second = $this->invoiceFor(10000);
        self::assertSame(0, Artisan::call('invoices:run', ['--reminders' => true]));
        self::assertSame('pending', DB::table('billing_invoices')->where('id', $second['id'])->value('etims_status'));
        self::assertSame(0, Artisan::call('invoices:run'), 'without --reminders nothing is submitted');
        self::assertSame('pending', DB::table('billing_invoices')->where('id', $second['id'])->value('etims_status'));
    }
}
