<?php
namespace Tests\Feature;

use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InvoicingTest extends TestCase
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
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann Mwangi', 'phone' => '254712345678', 'email' => 'ann@example.co.ke', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $payment = static function (string $status, int $amount, string $reference, ?string $receipt = null) use ($reseller, $client, $package, $now): int {
            return DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa', 'reference' => $reference, 'amount_minor' => $amount, 'currency' => 'KES', 'status' => $status, 'provider_reference' => $receipt, 'provider_metadata' => json_encode(['phone' => '254712345678']), 'created_at' => $now->copy()->subHour(), 'updated_at' => $now]);
        };
        $this->ids = ['reseller' => $reseller, 'client' => $client, 'package' => $package, 'paid' => $payment('succeeded', 11600, 'MP-PAID0001', 'QGH7PAID01'), 'pending' => $payment('pending', 11600, 'MP-PEND0001'), 'paid2' => $payment('succeeded', 10000, 'MP-PAID0002', 'QGH7PAID02')];
    }

    /** Sanctum's RequestGuard caches the first token user for the lifetime of the app instance; forget guards before switching identities. */
    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function service(): InvoiceService { return $this->app->make(InvoiceService::class); }

    public function test_vat_split_and_validity_labels_follow_kenyan_tax_inclusive_pricing(): void
    {
        self::assertSame(['subtotal_minor' => 10000, 'vat_minor' => 1600, 'total_minor' => 11600], InvoiceService::splitVat(11600, 1600, true), 'KES 116.00 paid includes KES 16.00 VAT');
        self::assertSame(['subtotal_minor' => 10000, 'vat_minor' => 1600, 'total_minor' => 11600], InvoiceService::splitVat(10000, 1600, false), 'exclusive pricing adds VAT');
        self::assertSame(['subtotal_minor' => 8621, 'vat_minor' => 1379, 'total_minor' => 10000], InvoiceService::splitVat(10000, 1600, true));
        self::assertSame(['subtotal_minor' => 5000, 'vat_minor' => 0, 'total_minor' => 5000], InvoiceService::splitVat(5000, 0, true));
        self::assertSame('45 min', InvoiceService::validityLabel(45));
        self::assertSame('1 hour', InvoiceService::validityLabel(60));
        self::assertSame('1.5 hours', InvoiceService::validityLabel(90));
        self::assertSame('1 day', InvoiceService::validityLabel(1440));
        self::assertSame('30 days', InvoiceService::validityLabel(43200));
    }

    public function test_settings_default_to_the_reseller_name_and_require_a_pin_for_vat_registration(): void
    {
        $defaults = $this->as($this->agentToken)->getJson('/api/reseller/billing/settings')->assertStatus(200)->json('settings');
        self::assertSame('Kahawa WiFi', $defaults['business_name']);
        self::assertFalse($defaults['vat_registered']);
        self::assertSame(1600, $defaults['vat_rate_bp']);
        self::assertSame('INV', $defaults['invoice_prefix']);
        self::assertTrue($defaults['auto_invoice']);
        self::assertSame(['enabled' => true, 'sms' => false, 'remind_before_days' => [3, 1], 'remind_after_days' => [1, 7]], $defaults['dunning']);

        $this->as($this->agentToken)->putJson('/api/reseller/billing/settings', ['vat_registered' => true, 'vat_number' => 'P051234567Q'])->assertStatus(403);
        $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['vat_registered' => true])->assertStatus(422)->assertJsonPath('message', 'Enter the KRA PIN before marking the business as VAT registered.');
        $saved = $this->as($this->ownerToken)->putJson('/api/reseller/billing/settings', ['vat_registered' => true, 'vat_number' => 'p05 1234567q', 'invoice_prefix' => 'kb-wifi', 'address' => 'Kahawa Stage', 'town' => 'Nairobi', 'vat_rate_bp' => 1600, 'dunning' => ['sms' => true, 'remind_before_days' => [2]]])
            ->assertStatus(200)->assertJsonPath('settings.vat_number', 'P05 1234567Q')->assertJsonPath('settings.invoice_prefix', 'KBWIFI')->assertJsonPath('settings.dunning.sms', true)->assertJsonPath('settings.dunning.remind_before_days', [2])->assertJsonPath('settings.dunning.remind_after_days', [1, 7])->json('settings');
        self::assertTrue($saved['vat_registered']);
        self::assertSame('Kahawa Stage', $saved['address']);
    }

    public function test_invoices_are_issued_for_succeeded_payments_with_sequential_numbers_and_never_twice(): void
    {
        $invoices = $this->service();
        $invoices->updateSettings($this->ids['reseller'], ['vat_registered' => true, 'vat_number' => 'P051234567Q']);

        self::assertSame(2, $invoices->issuePending($this->ids['reseller']), 'both succeeded payments are invoiced in one pass');
        $first = DB::table('billing_invoices')->where('billing_payment_id', $this->ids['paid'])->first();
        self::assertNotNull($first);
        self::assertSame('INV-'.now()->format('Ym').'-0001', $first->number);
        self::assertSame('paid', $first->status);
        self::assertSame(11600, (int)$first->total_minor);
        self::assertSame(10000, (int)$first->subtotal_minor);
        self::assertSame(1600, (int)$first->vat_minor);
        self::assertSame(1600, (int)$first->vat_rate_bp);
        self::assertTrue((bool)$first->tax_inclusive);
        self::assertSame('QGH7PAID01', $first->paid_reference);
        self::assertSame(2, DB::table('billing_invoices')->count(), 'pending payments get no invoice');
        self::assertSame(0, DB::table('billing_invoices')->where('billing_payment_id', $this->ids['pending'])->count());
        $buyer = json_decode((string)$first->buyer, true);
        self::assertSame('Ann Mwangi', $buyer['name']);
        self::assertSame('254712345678', $buyer['phone']);
        self::assertSame('P051234567Q', json_decode((string)$first->seller, true)['vat_number']);
        $lines = json_decode((string)$first->lines, true);
        self::assertCount(1, $lines);
        self::assertSame('Daily 10M (1 day)', $lines[0]['description']);
        self::assertSame(11600, $lines[0]['total_minor']);

        $second = $invoices->issueForPayment(DB::table('billing_payments')->where('id', $this->ids['paid2'])->first());
        self::assertSame('INV-'.now()->format('Ym').'-0002', $second['number']);
        self::assertSame([8621, 1379, 10000], [$second['subtotal_minor'], $second['vat_minor'], $second['total_minor']]);
        $again = $invoices->issueForPayment(DB::table('billing_payments')->where('id', $this->ids['paid2'])->first());
        self::assertSame($second['id'], $again['id'], 're-issuing returns the existing invoice');
        self::assertSame(0, $invoices->issuePending($this->ids['reseller']));
        self::assertSame(2, DB::table('audit_events')->where('event', 'invoice.issued')->count());
        self::assertStringStartsWith(url('/invoices/'), $second['print_url']);
    }

    public function test_auto_invoicing_can_be_switched_off_and_unregistered_resellers_issue_zero_rated_invoices(): void
    {
        $invoices = $this->service();
        $zero = $invoices->issueForPayment(DB::table('billing_payments')->where('id', $this->ids['paid'])->first());
        self::assertSame(0, $zero['vat_rate_bp']);
        self::assertSame([11600, 0, 11600], [$zero['subtotal_minor'], $zero['vat_minor'], $zero['total_minor']]);
        $invoices->updateSettings($this->ids['reseller'], ['auto_invoice' => false]);
        self::assertSame(0, $invoices->issuePending($this->ids['reseller']));
        self::assertSame(1, DB::table('billing_invoices')->count());
    }

    public function test_manual_invoice_lifecycle_issue_settle_void(): void
    {
        $invoices = $this->service();
        $invoices->updateSettings($this->ids['reseller'], ['vat_registered' => true, 'vat_number' => 'P051234567Q']);

        $this->as($this->agentToken)->postJson('/api/reseller/invoices', ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly 20 Mbps', 'unit_minor' => 10000]]])->assertStatus(403);
        $response = $this->as($this->ownerToken)->postJson('/api/reseller/invoices', ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly 20 Mbps', 'quantity' => 1, 'unit_minor' => 10000], ['description' => 'Static IP', 'unit_minor' => 2000]], 'due_days' => 7, 'notes' => 'January 2027'])
            ->assertStatus(201)->assertJsonPath('invoice.status', 'issued')->assertJsonPath('invoice.total_minor', 12000)->assertJsonPath('invoice.vat_minor', 1655);
        $id = $response->json('invoice.id');
        $row = DB::table('billing_invoices')->where('id', $id)->first();
        self::assertSame('INV-'.now()->format('Ym').'-0001', $row->number);
        self::assertNotNull($row->due_at);
        self::assertSame(7, (int)round((strtotime((string)$row->due_at) - strtotime((string)$row->issued_at)) / 86400));
        self::assertCount(2, json_decode((string)$row->lines, true));

        $this->as($this->ownerToken)->postJson('/api/reseller/invoices/9999/void')->assertStatus(404);
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices', ['isp_client_id' => 9999, 'lines' => [['description' => 'x', 'unit_minor' => 100]]])->assertStatus(404);
        $this->as($this->ownerToken)->postJson('/api/reseller/invoices', ['isp_client_id' => $this->ids['client'], 'lines' => []])->assertStatus(422);

        $paid = $this->as($this->ownerToken)->postJson("/api/reseller/invoices/{$id}/mark-paid", ['reference' => 'EQA1234567'])->assertStatus(200)->assertJsonPath('invoice.status', 'paid')->assertJsonPath('invoice.paid_reference', 'EQA1234567')->json('invoice');
        self::assertNotNull($paid['billing_payment_id']);
        $payment = DB::table('billing_payments')->where('id', $paid['billing_payment_id'])->first();
        self::assertSame('manual', $payment->provider);
        self::assertSame('succeeded', $payment->status);
        self::assertSame(12000, (int)$payment->amount_minor);
        self::assertSame(hash('sha256', 'invoice:'.$id), $payment->idempotency_key);
        $this->as($this->ownerToken)->postJson("/api/reseller/invoices/{$id}/mark-paid")->assertStatus(409);
        $this->as($this->ownerToken)->postJson("/api/reseller/invoices/{$id}/void")->assertStatus(409);
        self::assertSame(2, $this->service()->issuePending($this->ids['reseller']), 'only the two seeded card payments were still waiting for invoices');
        self::assertSame(1, DB::table('billing_invoices')->where('billing_payment_id', $paid['billing_payment_id'])->count(), 'the manual settlement payment is linked to its invoice and is not invoiced again');

        $voidable = $this->as($this->ownerToken)->postJson('/api/reseller/invoices', ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Duplicate bill', 'unit_minor' => 500]], 'tax_inclusive' => false])->assertStatus(201)->assertJsonPath('invoice.total_minor', 580)->json('invoice');
        $this->as($this->ownerToken)->postJson("/api/reseller/invoices/{$voidable['id']}/void", ['reason' => 'Raised in error'])->assertStatus(200)->assertJsonPath('invoice.status', 'void');
        self::assertNotNull(DB::table('billing_invoices')->where('id', $voidable['id'])->value('voided_at'));
        self::assertSame(1, DB::table('audit_events')->where('event', 'invoice.voided')->count());
        self::assertSame(1, DB::table('audit_events')->where('event', 'invoice.paid')->count());
    }

    public function test_reminders_are_logged_once_per_stage_and_sent_by_sms_only_when_enabled_with_a_provider(): void
    {
        $invoices = $this->service();
        $invoice = $invoices->create($this->ids['reseller'], ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly 20 Mbps', 'unit_minor' => 10000]], 'due_days' => 3]);

        $run = $invoices->sendReminders($this->ids['reseller']);
        self::assertSame(['reminders' => 1, 'sms' => 0, 'logged' => 1, 'failed' => 0], $run);
        $reminder = DB::table('billing_invoice_reminders')->where('invoice_id', $invoice['id'])->first();
        self::assertSame('before_3d', $reminder->stage);
        self::assertSame('log', $reminder->channel);
        self::assertStringContainsString($invoice['number'], $reminder->message);
        self::assertStringContainsString('KES 100.00', $reminder->message);
        self::assertSame(['reminders' => 0, 'sms' => 0, 'logged' => 0, 'failed' => 0], $invoices->sendReminders($this->ids['reseller']), 'the same stage is never logged twice');

        foreach ([['-1 day', 'after_1d'], ['-7 days', 'after_7d'], ['-8 days', null], ['1 day', 'before_1d']] as [$shift, $expected]) {
            DB::table('billing_invoices')->where('id', $invoice['id'])->update(['due_at' => now()->modify($shift)]);
            $run = $invoices->sendReminders($this->ids['reseller']);
            self::assertSame($expected === null ? 0 : 1, $run['reminders'], $shift);
            if ($expected !== null) { self::assertSame(1, DB::table('billing_invoice_reminders')->where('invoice_id', $invoice['id'])->where('stage', $expected)->count()); }
        }
        self::assertSame(4, DB::table('billing_invoice_reminders')->where('invoice_id', $invoice['id'])->count());
        self::assertSame(4, DB::table('audit_events')->where('event', 'like', 'invoice.reminder.%')->count());

        $invoices->updateSettings($this->ids['reseller'], ['dunning' => ['sms' => true, 'enabled' => false]]);
        $quiet = $invoices->create($this->ids['reseller'], ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly 20 Mbps', 'unit_minor' => 10000]], 'due_days' => 3]);
        self::assertSame(0, $invoices->sendReminders($this->ids['reseller'])['reminders'], 'dunning can be switched off entirely');

        $invoices->updateSettings($this->ids['reseller'], ['dunning' => ['sms' => true, 'enabled' => true]]);
        $noProvider = $invoices->sendReminders($this->ids['reseller'])['failed'];
        self::assertSame(1, $noProvider, 'SMS reminders fail gracefully when no provider is configured');
        self::assertSame('failed', DB::table('billing_invoice_reminders')->where('invoice_id', $quiet['id'])->value('channel'));

        DB::table('sms_provider_settings')->insert(['scope_key' => 'platform', 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'NETBILL'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '254712345678', 'statusCode' => 101, 'status' => 'Success', 'cost' => 'KES 0.80']]]], 200)]);
        $smsInvoice = $invoices->create($this->ids['reseller'], ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly 20 Mbps', 'unit_minor' => 10000]], 'due_days' => 3]);
        $run = $invoices->sendReminders($this->ids['reseller']);
        self::assertSame(1, $run['sms']);
        Http::assertSent(fn($request) => str_contains($request->url(), 'africastalking.com') && str_contains($request['message'], $smsInvoice['number']) && $request['to'] === '254712345678');
        $row = DB::table('billing_invoice_reminders')->where('invoice_id', $smsInvoice['id'])->first();
        self::assertSame('sms', $row->channel);
        self::assertSame('254712345678', $row->recipient);
        self::assertNotNull($row->sms_log_id);
        self::assertSame('sent', DB::table('sms_logs')->where('id', $row->sms_log_id)->value('status'));
        self::assertSame('invoice-reminders', DB::table('sms_logs')->where('id', $row->sms_log_id)->value('campaign'));
    }

    public function test_api_lists_describes_prints_and_summarises_invoices(): void
    {
        $invoices = $this->service();
        $invoices->updateSettings($this->ids['reseller'], ['vat_registered' => true, 'vat_number' => 'P051234567Q', 'business_name' => 'Kahawa WiFi Ltd']);
        $issued = $invoices->issueForPayment(DB::table('billing_payments')->where('id', $this->ids['paid'])->first());
        $manual = $invoices->create($this->ids['reseller'], ['isp_client_id' => $this->ids['client'], 'lines' => [['description' => 'Monthly', 'unit_minor' => 10000]]]);

        $this->getJson('/api/reseller/invoices')->assertStatus(401);
        $list = $this->as($this->agentToken)->getJson('/api/reseller/invoices')->assertStatus(200)->assertJsonPath('total', 2)->assertJsonPath('data.0.id', $manual['id']);
        self::assertStringContainsString('/invoices/'.$issued['id'].'/print', $list->json('data.1.print_url'));
        $this->as($this->agentToken)->getJson('/api/reseller/invoices?status=paid')->assertStatus(200)->assertJsonPath('total', 1)->assertJsonPath('data.0.number', $issued['number']);
        $this->as($this->agentToken)->getJson('/api/reseller/invoices?month=2020-01')->assertStatus(200)->assertJsonPath('total', 0);
        $this->as($this->agentToken)->getJson('/api/reseller/invoices/'.$issued['id'])->assertStatus(200)->assertJsonPath('invoice.number', $issued['number'])->assertJsonPath('invoice.reminders', []);
        $this->as($this->agentToken)->getJson('/api/reseller/invoices/9999')->assertStatus(404);

        $summary = $this->as($this->agentToken)->getJson('/api/reseller/invoices/vat-summary?month='.now()->format('Y-m'))->assertStatus(200)->assertJsonPath('summary.vat_registered', true)->json('summary');
        self::assertSame(1600, $summary['rates'][0]['vat_rate_bp']);
        self::assertSame(11600 + 10000, $summary['total_minor']);
        self::assertSame(1600 + 1379, $summary['vat_minor']);
        $this->as($this->agentToken)->getJson('/api/reseller/invoices/vat-summary?month=yesterday')->assertStatus(422);

        $print = $this->get($issued['print_url'])->assertStatus(200);
        $print->assertSee('TAX INVOICE')->assertSee($issued['number'])->assertSee('P051234567Q')->assertSee('Ann Mwangi')->assertSee('Daily 10M (1 day)')->assertSee('16.00', false)->assertSee('Kahawa WiFi Ltd');
        $this->get(str_replace('/invoices/'.$issued['id'].'/print', '/invoices/'.$manual['id'].'/print', $issued['print_url']))->assertStatus(403, 'signed print links cannot be retargeted');
    }

    public function test_invoices_run_command_and_http_scheduler_issue_and_remind(): void
    {
        $this->service()->updateSettings($this->ids['reseller'], ['vat_registered' => true, 'vat_number' => 'P051234567Q']);
        self::assertSame(0, Artisan::call('invoices:run', ['--reminders' => true]));
        self::assertSame(2, DB::table('billing_invoices')->count());
        self::assertSame(0, Artisan::call('invoices:run'), 'second run issues nothing');

        config(['platform.cron_token' => str_repeat('k', 40)]);
        $this->withHeader('Authorization', 'Bearer '.str_repeat('k', 40))->postJson('/api/system/scheduler')->assertStatus(200)->assertJson(['ran' => true, 'reconcile_exit' => 0, 'router_sync_exit' => 0, 'invoices_exit' => 0]);
        $this->assertStringContainsString('invoices:run', file_get_contents(base_path('routes/console.php')));
    }
}
