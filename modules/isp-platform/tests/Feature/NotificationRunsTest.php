<?php
namespace Tests\Feature;

use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NotificationRunsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $ids = [];
    private string $ownerToken = '';
    private string $agentToken = '';

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'KAHAWA'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        app(InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd']);
        // This test covers the three customer sweeps only; owner and other customer triggers are exercised in NotificationTriggersTest.
        DB::table('notification_triggers')->whereNotIn('kind', ['payment_receipt', 'session_expiry_reminder', 'suspension_notice'])->update(['enabled' => false]);

        $clients = [];
        foreach (['Ann Ends In An Hour', 'Ben Ends Soon', 'Cara Just Paid', 'Dan Cut Off', 'Eve Never Bought', 'Fiona Expires Tomorrow'] as $i => $name) {
            $clients[$name] = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => $name, 'phone' => '25471234567'.$i, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        }
        $session = static function (string $name, string $status, ?string $paidUntil, ?int $paymentId = null) use ($reseller, $clients, $now): int {
            return DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $clients[$name], 'billing_payment_id' => $paymentId, 'session_token_hash' => hash('sha256', $name.$now->timestamp.random_int(1, PHP_INT_MAX)), 'status' => $status, 'paid_until' => $paidUntil, 'created_at' => $now, 'updated_at' => $now]);
        };
        $payment = static function (string $name, string $when) use ($reseller, $clients, $package, $now): int {
            $at = $now->copy()->modify($when);
            return DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $clients[$name], 'provider' => 'mpesa_stk', 'reference' => 'MP-'.strtoupper(substr(md5($name), 0, 8)), 'amount_minor' => 11600, 'currency' => 'KES', 'status' => 'succeeded', 'internet_package_id' => $package, 'created_at' => $at, 'updated_at' => $at]);
        };
        $this->ids = ['reseller' => $reseller, 'package' => $package];
        // Ann +1h → reminder 60 (and expiring), Ben +10m → reminder 10 (and expiring), Cara +3d → fresh payment → receipt only,
        // Dan revoked 20m ago with an old payment → suspension notice, Eve no sessions → inactive audience, Fiona +20h → expiring only.
        $session('Ann Ends In An Hour', 'active', $now->copy()->addHour(), $payment('Ann Ends In An Hour', '-2 days'));
        $session('Ben Ends Soon', 'active', $now->copy()->addMinutes(10), $payment('Ben Ends Soon', '-2 days'));
        $session('Cara Just Paid', 'active', $now->copy()->addDays(3), $payment('Cara Just Paid', '-30 minutes'));
        $session('Dan Cut Off', 'revoked', $now->copy()->subMinutes(20), $payment('Dan Cut Off', '-2 days'));
        $session('Fiona Expires Tomorrow', 'active', $now->copy()->addHours(20), $payment('Fiona Expires Tomorrow', '-2 days'));
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private static function acceptedAfricasTalkingResponse($request)
    {
        $data = $request->data();
        $recipients = array_filter(array_map('trim', explode(',', (string)($data['to'] ?? ''))));
        return Http::response(['SMSMessageData' => ['Recipients' => array_map(static fn($number) => [
            'number' => $number, 'status' => 'Success', 'statusCode' => 101,
        ], $recipients)]], 200);
    }

    private function fakeAt(): void
    {
        Http::swap(new Factory());
        Http::fake(['api.africastalking.com/*' => static fn($request) => self::acceptedAfricasTalkingResponse($request)]);
    }

    public function test_run_sends_receipts_reminders_and_suspension_notices_once(): void
    {
        $this->fakeAt();
        $exit = Artisan::call('notifications:run');
        $this->assertSame(0, $exit);

        $log = DB::table('notification_log')->orderBy('id')->get();
        $this->assertSame(4, $log->count(), 'receipt + 2 reminders + suspension');
        $this->assertEqualsCanonicalizing(['payment_receipt', 'session_expiry_reminder', 'session_expiry_reminder', 'suspension_notice'], $log->pluck('event')->all()); // the runner's step order is not part of the contract
        $this->assertSame(['sent'], $log->pluck('status')->unique()->values()->all());

        $receipt = DB::table('sms_logs')->where('campaign', 'payment_receipt')->first();
        $this->assertSame('254712345672', $receipt->recipient);
        $this->assertStringContainsString('Kahawa WiFi Ltd', $receipt->message);
        $this->assertStringContainsString('KES 116.00', $receipt->message);
        $this->assertStringContainsString('Daily 10M', $receipt->message);
        $this->assertStringContainsString('Hi Cara Just Paid,', $receipt->message);
        $this->assertStringContainsString('MP-'.strtoupper(substr(md5('Cara Just Paid'), 0, 8)), $receipt->message);

        $reminders = DB::table('sms_logs')->where('campaign', 'session_expiry_reminder')->orderBy('recipient')->get();
        $this->assertSame(2, $reminders->count());
        $this->assertSame('254712345670', $reminders[0]->recipient);
        $this->assertStringContainsString('ends in 60 min', $reminders[0]->message);
        $this->assertStringContainsString('Ann Ends In An Hour, your Kahawa WiFi Ltd Daily 10M bundle', $reminders[0]->message);
        $this->assertSame('254712345671', $reminders[1]->recipient);
        $this->assertStringContainsString('ends in 10 min', $reminders[1]->message);

        $suspension = DB::table('sms_logs')->where('campaign', 'suspension_notice')->first();
        $this->assertSame('254712345673', $suspension->recipient);
        $this->assertStringContainsString('Dan Cut Off, your Kahawa WiFi Ltd Daily 10M bundle has expired', $suspension->message);

        $this->assertSame(4, DB::table('sms_logs')->count());
        $this->assertSame(4, Http::recorded()->count());

        Artisan::call('notifications:run');
        $this->assertSame(4, DB::table('sms_logs')->count(), 'second run is a no-op');
        $this->assertSame(4, DB::table('notification_log')->count());
    }

    public function test_disabled_template_is_recorded_as_skipped_without_sending(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/session_expiry_reminder', ['enabled' => false])->assertStatus(200);
        $this->fakeAt();
        Artisan::call('notifications:run');
        $this->assertSame(2, DB::table('notification_log')->where('event', 'session_expiry_reminder')->where('status', 'skipped')->count());
        $this->assertSame(0, DB::table('sms_logs')->where('campaign', 'session_expiry_reminder')->count());
        $this->assertSame(2, DB::table('sms_logs')->count());
    }

    public function test_http_scheduler_runs_the_notification_pass(): void
    {
        $secret = str_repeat('s', 40);
        config(['platform.cron_token' => $secret]);
        $this->fakeAt();
        $this->withHeader('Authorization', 'Bearer '.$secret)->postJson('/api/system/scheduler')
            ->assertStatus(200)
            ->assertJson(['ran' => true, 'notifications_exit' => 0]);
        $this->assertSame(4, DB::table('sms_logs')->count());
    }

    public function test_immediate_campaign_delivers_to_the_audience_and_is_listed(): void
    {
        $this->fakeAt();
        $r = $this->as($this->agentToken)->postJson('/api/reseller/campaigns', ['name' => 'Ramadan offer', 'message' => 'Double data this week on Daily 10M!', 'audience' => 'all']);
        $this->assertSame(403, $r->status(), $r->content());

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'Ramadan offer', 'message' => 'Double data this week on Daily 10M!', 'audience' => 'everyone']);
        $this->assertSame(422, $r->status(), $r->content());

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'Ramadan offer', 'message' => 'Double data this week on Daily 10M!', 'audience' => 'all']);
        $this->assertSame(201, $r->status(), $r->content());
        $campaign = $r->json('campaign');
        $this->assertSame('done', $campaign['status']);
        $this->assertSame(6, $campaign['recipients_count']);
        $this->assertSame(6, $campaign['sent_count']);
        $this->assertSame(0, $campaign['failed_count']);
        $this->assertStringContainsString('6 delivered', $campaign['summary']);
        $this->assertSame(6, DB::table('sms_logs')->where('campaign', 'campaign:'.$campaign['id'])->count());
        $this->assertSame(1, DB::table('audit_events')->where('event', 'campaign.created')->count());

        $r = $this->as($this->ownerToken)->getJson('/api/reseller/campaigns');
        $this->assertSame(200, $r->status());
        $this->assertCount(1, $r->json('campaigns'));
        $this->assertSame('Live sessions ending within 24 hours', $r->json('audiences.expiring'));

        $this->assertSame(3, $this->as($this->ownerToken)->getJson('/api/reseller/campaigns/audience?audience=expiring')->json('count'));
        $this->assertSame(1, $this->as($this->ownerToken)->getJson('/api/reseller/campaigns/audience?audience=inactive')->json('count'));
        $this->assertSame(4, $this->as($this->ownerToken)->getJson('/api/reseller/campaigns/audience?audience=active')->json('count'));
        $this->assertSame(1, $this->as($this->ownerToken)->getJson('/api/reseller/campaigns/audience?audience=expired')->json('count'));
    }

    public function test_scheduled_campaign_runs_only_when_due_and_can_be_cancelled(): void
    {
        $this->fakeAt();
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'Monday promo', 'message' => 'Top up before your bundle ends - Kahawa WiFi', 'audience' => 'expiring', 'channels' => 'sms', 'scheduled_at' => now()->addHour()->toDateTimeString()]);
        $this->assertSame(201, $r->status(), $r->content());
        $id = $r->json('campaign.id');
        $this->assertSame('scheduled', $r->json('campaign.status'));

        Artisan::call('notifications:run');
        $this->assertSame('scheduled', DB::table('sms_campaigns')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('sms_logs')->where('campaign', 'campaign:'.$id)->count());

        // Due campaigns are picked up by the pass
        DB::table('sms_campaigns')->where('id', $id)->update(['scheduled_at' => now()->subMinute()]);
        Artisan::call('notifications:run');
        $row = DB::table('sms_campaigns')->where('id', $id)->first();
        $this->assertSame('done', $row->status);
        $this->assertSame(3, $row->sent_count);
        $this->assertSame(3, $row->recipients_count);
        $this->assertNotNull($row->started_at);
        $this->assertSame('Top up before your bundle ends - Kahawa WiFi', DB::table('sms_logs')->where('campaign', 'campaign:'.$id)->value('message'), 'campaign messages are sent as written');
        Artisan::call('notifications:run');
        $this->assertSame(3, DB::table('sms_logs')->where('campaign', 'campaign:'.$id)->count(), 'runs once');

        // Cancelling only applies to campaigns that have not started
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'Later', 'message' => 'x', 'audience' => 'all', 'scheduled_at' => now()->addDay()->toDateTimeString()]);
        $later = $r->json('campaign.id');
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns/'.$later.'/cancel');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('cancelled', $r->json('campaign.status'));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns/'.$id.'/cancel');
        $this->assertSame('done', $r->json('campaign.status'), 'finished campaigns are untouched');
        $this->as($this->ownerToken)->postJson('/api/reseller/campaigns/9999/cancel')->assertStatus(404);
    }

    public function test_whatsapp_only_campaign_skips_sms_and_reports_rejections(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_meta', 'access_token' => 'EAAG-secret-token-value', 'phone_number_id' => '10987654321', 'enabled' => true, 'is_active' => true])->assertStatus(200);
        Http::swap(new Factory());
        $calls = 0;
        Http::fake([
            'graph.facebook.com/*' => function () use (&$calls) { $calls++; return Http::response(['messages' => [['id' => 'wamid.'.$calls]]], 200); },
            'api.africastalking.com/*' => static fn($request) => self::acceptedAfricasTalkingResponse($request),
        ]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'WA only', 'message' => 'Karibu!', 'audience' => 'inactive', 'channels' => 'whatsapp']);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame('done', $r->json('campaign.status'), 'one recipient accepted');
        $this->assertSame(1, DB::table('sms_logs')->where('type', 'whatsapp')->count());
        $this->assertSame(0, DB::table('sms_logs')->where('type', '!=', 'whatsapp')->count());

        // An inactive WhatsApp channel is reported as an error, not silently dropped
        $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['is_active' => false])->assertStatus(200);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/campaigns', ['name' => 'WA down', 'message' => 'Karibu!', 'audience' => 'all', 'channels' => 'both']);
        $this->assertSame(201, $r->status(), $r->content());
        $campaign = $r->json('campaign');
        $this->assertSame('partial', $campaign['status']);
        $this->assertSame(6, $campaign['sent_count']);
        $this->assertStringContainsString('whatsapp: WhatsApp is not enabled', $campaign['summary']);
    }
}
