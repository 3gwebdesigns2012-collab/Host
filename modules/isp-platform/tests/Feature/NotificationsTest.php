<?php
namespace Tests\Feature;

use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NotificationsTest extends TestCase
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
        $this->ids = ['reseller' => $reseller, 'package' => $package];
        app(InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd', 'support_phone' => '0700 123 456']);
        $this->smsProvider($reseller);
    }

    private function smsProvider(int $reseller): void
    {
        $now = now();
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'KAHAWA'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    /** @param array<string,mixed> $stubs */
    private function fakeHttp(array $stubs): void
    {
        Http::swap(new Factory());
        Http::fake($stubs);
    }

    /** Recorded requests (Laravel's recorded() yields [request, options] pairs). */
    private function requests(string $hostContains = ''): \Illuminate\Support\Collection
    {
        return Http::recorded()->map(static fn($pair) => $pair[0])->filter(static fn($req) => $hostContains === '' || str_contains($req->url(), $hostContains));
    }

    private function atSmsStub(): array
    {
        return ['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '254712345678', 'statusCode' => 101, 'status' => 'Success', 'cost' => 'KES 0.80']]]], 200)];
    }

    public function test_templates_list_defaults_and_update_reset_with_role_checks(): void
    {
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/notifications/templates');
        $this->assertSame(200, $r->status(), $r->content());
        $templates = collect($r->json('templates'));
        $this->assertCount(9, $templates);
        $this->assertSame(['payment_receipt', 'voucher_issued', 'session_expiry_reminder', 'suspension_notice', 'subscription_renewal_reminder', 'welcome', 'loyalty_bonus', 'referral_bonus', 'referral_welcome'], $templates->pluck('event')->all());
        $voucher = $templates->firstWhere('event', 'voucher_issued');
        $this->assertFalse($voucher['customized']);
        $this->assertTrue($voucher['enabled']);
        $this->assertStringContainsString('{{code}}', $voucher['sms_body']);
        $this->assertSame($voucher['sms_body'], $voucher['whatsapp_body']);
        $this->assertContains('support_phone', $voucher['variables']);

        $r = $this->as($this->agentToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['sms_body' => 'x']);
        $this->assertSame(403, $r->status(), $r->content());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/nope', ['sms_body' => 'x']);
        $this->assertSame(404, $r->status(), $r->content());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['sms_body' => 'Karibu {{business}} — voucher {{code}} for {{package}}. Help {{support_phone}}', 'whatsapp_body' => 'WA: {{code}}', 'enabled' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $t = $r->json('template');
        $this->assertTrue($t['customized']);
        $this->assertSame('WA: {{code}}', $t['whatsapp_body']);
        $this->assertSame('Karibu {{business}} — voucher {{code}} for {{package}}. Help {{support_phone}}', $t['sms_body']);
        $this->assertSame(1, DB::table('notification_templates')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event', 'notification.template_updated')->count());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['enabled' => false]);
        $this->assertFalse($r->json('template.enabled'));
        $this->assertSame('Karibu {{business}} — voucher {{code}} for {{package}}. Help {{support_phone}}', $r->json('template.sms_body'), 'partial patch keeps the body');

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/notifications/templates/voucher_issued/reset');
        $this->assertFalse($r->json('template.customized'));
        $this->assertSame(0, DB::table('notification_templates')->count());
    }

    public function test_preview_renders_placeholders_and_drops_unknown_ones(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/notifications/preview', ['event' => 'voucher_issued', 'sms_body' => 'Hi {{ name }}, code {{code}} for {{package}}; {{unknown}} end', 'whatsapp_body' => 'WA {{business}}']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('Hi Ann, code ABCD-EFGH-IJKL-MN for Daily 10M;  end', $r->json('sms'));
        $this->assertSame('WA Kahawa WiFi Ltd', $r->json('whatsapp'));
        $this->assertSame(['name', 'code', 'package', 'unknown'], $r->json('sms_placeholders'));
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/notifications/preview', ['event' => 'bogus']);
        $this->assertSame(422, $r->status());
    }

    public function test_voucher_generation_delivers_the_code_by_sms_to_the_customer(): void
    {
        $this->fakeHttp($this->atSmsStub());
        $r = $this->as($this->agentToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'deliver_to' => '0712 345 678']);
        $this->assertSame(201, $r->status(), $r->content());
        $code = $r->json('vouchers.0.code');
        $delivery = $r->json('delivery');
        $this->assertSame('sent', $delivery['status'], $r->content());
        $this->assertSame('sent', $delivery['channels']['sms']['status']);
        $this->assertSame('africas_talking', $delivery['channels']['sms']['provider']);
        $this->assertSame('skipped', $delivery['channels']['whatsapp']['status'], 'no WhatsApp channel configured → skipped, not attempted');
        $this->assertSame(0, DB::table('sms_logs')->where('type', 'whatsapp')->count());

        $log = DB::table('sms_logs')->where('campaign', 'voucher_delivery')->first();
        $this->assertNotNull($log);
        $this->assertSame('254712345678', $log->recipient);
        $this->assertSame('sent', $log->status);
        $this->assertSame('voucher_delivery', $log->campaign);
        $this->assertStringContainsString('Kahawa WiFi Ltd', $log->message);
        $this->assertStringContainsString('WiFi voucher '.substr($code, 0, 4).'-'.substr($code, 4, 4).'-'.substr($code, 8, 4).'-'.substr($code, 12, 2), $log->message);
        $this->assertStringContainsString('(Daily 10M, 1 day)', $log->message);
        $this->assertStringContainsString('0700 123 456', $log->message);

        $sent = $this->requests('api.africastalking.com');
        $this->assertSame(1, $sent->count());
        $this->assertSame('254712345678', $sent->first()['to']);
        $this->assertSame('KAHAWA', $sent->first()['from']);
    }

    public function test_delivery_is_optional_one_at_a_time_and_survives_a_missing_sms_provider(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 2, 'deliver_to' => '0712345678']);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertStringContainsString('one voucher at a time', $r->json('message'));
        $this->assertSame(0, DB::table('internet_vouchers')->count());

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1]);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertNull($r->json('delivery'));
        $this->assertSame(0, DB::table('sms_logs')->count());

        DB::table('sms_provider_settings')->where('scope_key', 'reseller:'.$this->ids['reseller'])->update(['is_active' => false]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'deliver_to' => '0712345678']);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame('skipped', $r->json('delivery.status'));
        $this->assertSame('no_sms_provider', $r->json('delivery.channels.sms.reason'));
        $this->assertCount(1, $r->json('vouchers'), 'code is still returned so the agent can relay it');
    }

    public function test_template_override_is_used_for_delivery_and_disabled_templates_skip(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['sms_body' => 'Code {{code}} only']);
        $this->fakeHttp($this->atSmsStub());
        $r = $this->as($this->agentToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'deliver_to' => '254712345678']);
        $this->assertSame('sent', $r->json('delivery.status'), $r->content());
        $code = $r->json('vouchers.0.code');
        $this->assertSame('Code '.implode('-', str_split($code, 4)).' only', DB::table('sms_logs')->value('message'));

        $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['enabled' => false]);
        $r = $this->as($this->agentToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'deliver_to' => '254712345678']);
        $this->assertSame('skipped', $r->json('delivery.status'));
        $this->assertSame('template_disabled', $r->json('delivery.reason'));
        $this->assertSame(1, DB::table('sms_logs')->count());
    }

    public function test_whatsapp_meta_settings_test_and_template_mode(): void
    {
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/whatsapp/settings');
        $this->assertSame(200, $r->status());
        $this->assertNull($r->json('settings.provider'));
        $this->assertFalse($r->json('settings.configured'));

        $r = $this->as($this->agentToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_meta']);
        $this->assertSame(403, $r->status(), $r->content());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'sms', 'enabled' => true]);
        $this->assertSame(422, $r->status());

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_meta', 'access_token' => 'EAAG-secret-token-value', 'phone_number_id' => '10987654321', 'enabled' => true, 'is_active' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $settings = $r->json('settings');
        $this->assertSame('whatsapp_meta', $settings['provider']);
        $this->assertTrue($settings['configured']);
        $this->assertTrue($settings['is_active']);
        $this->assertSame('reseller', $settings['source']);
        $this->assertStringNotContainsString('EAAG-secret', $r->content());
        $stored = json_decode(Crypt::decryptString(DB::table('sms_provider_settings')->where('scope_key', 'whatsapp:reseller:'.$this->ids['reseller'])->value('credentials_encrypted')), true);
        $this->assertSame('EAAG-secret-token-value', $stored['access_token']);
        $this->assertSame('10987654321', $stored['phone_number_id']);
        // The SMS sender lookup must not see the WhatsApp row
        $this->assertSame('africas_talking', DB::table('sms_provider_settings')->where('scope_key', 'reseller:'.$this->ids['reseller'])->where('is_active', true)->value('provider'));

        $this->fakeHttp(['graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '254712345678', 'wa_id' => '254712345678']], 'messages' => [['id' => 'wamid.DEMO']]], 200)]);
        $r = $this->as($this->agentToken)->postJson('/api/reseller/whatsapp/test', ['to' => '0712345678']);
        $this->assertSame(202, $r->status(), $r->content());
        $this->assertSame(1, $r->json('sent'));
        $this->assertSame('whatsapp_meta', $r->json('provider'));
        $request = $this->requests('graph.facebook.com')->first();
        $this->assertSame('https://graph.facebook.com/v21.0/10987654321/messages', $request->url());
        $this->assertSame('Bearer EAAG-secret-token-value', $request->header('Authorization')[0]);
        $this->assertSame('whatsapp', $request['messaging_product']);
        $this->assertSame('254712345678', $request['to']);
        $this->assertSame('text', $request['type']);
        $this->assertStringContainsString('WhatsApp channel is working', $request['text']['body']);
        $log = DB::table('sms_logs')->where('type', 'whatsapp')->first();
        $this->assertNotNull($log);
        $this->assertSame('whatsapp_meta', $log->provider);
        $this->assertSame('sent', $log->status);
        $this->assertSame('whatsapp_test', $log->campaign);
        $this->assertStringContainsString('wamid.DEMO', (string)$log->provider_response);

    }

    public function test_whatsapp_meta_template_mode_sends_approved_template_with_body_params(): void
    {
        // Without a template name Meta only accepts free-form text inside the 24h window; a configured approved template switches the payload
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_meta', 'access_token' => 'EAAG-secret-token-value', 'phone_number_id' => '10987654321', 'enabled' => true, 'is_active' => true, 'template_name' => 'voucher_delivery', 'template_language' => 'en', 'template_params' => 'package,code']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('voucher_delivery', $r->json('settings.template_name'));
        $this->fakeHttp(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL']]], 200)]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/whatsapp/test', ['to' => '254712345678']);
        $this->assertSame(202, $r->status(), $r->content());
        $request = $this->requests('graph.facebook.com')->first();
        $this->assertSame('template', $request['type']);
        $this->assertSame('voucher_delivery', $request['template']['name']);
        $this->assertSame('en', $request['template']['language']['code']);
        $this->assertSame([['type' => 'text', 'text' => ''], ['type' => 'text', 'text' => '']], $request['template']['components'][0]['parameters'], 'test message has no variables');

        $r = $this->as($this->ownerToken)->postJson('/api/reseller/whatsapp/test', ['to' => '12345']);
        $this->assertSame(422, $r->status(), $r->content());
    }

    public function test_whatsapp_provider_failure_is_logged_and_reported(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_meta', 'access_token' => 'EAAG-bad', 'phone_number_id' => '1', 'enabled' => true, 'is_active' => true]);
        $this->fakeHttp(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token', 'code' => 190]], 401)]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/whatsapp/test', ['to' => '0712345678']);
        $this->assertSame(502, $r->status(), $r->content());
        $this->assertFalse($r->json('accepted'));
        $this->assertStringContainsString('Invalid OAuth access token', $r->json('results.0.detail'));
        $log = DB::table('sms_logs')->where('type', 'whatsapp')->first();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('Invalid OAuth access token', (string)$log->provider_response);

        // An inactive channel is skipped, not attempted
        $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['is_active' => false]);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/whatsapp/test', ['to' => '0712345678']);
        $this->assertSame(502, $r->status(), $r->content());
        $this->assertStringContainsString('not enabled', (string)$r->json('error'));
        $this->assertSame(1, DB::table('sms_logs')->where('type', 'whatsapp')->count());
    }

    public function test_voucher_delivery_fans_out_to_whatsapp_alongside_sms(): void
    {
        $this->as($this->ownerToken)->putJson('/api/reseller/whatsapp/settings', ['provider' => 'whatsapp_africastalking', 'api_key' => 'at-key-123456', 'username' => 'sandbox', 'wa_number' => '+254700000000', 'enabled' => true, 'is_active' => true]);
        $this->as($this->ownerToken)->putJson('/api/reseller/notifications/templates/voucher_issued', ['whatsapp_body' => 'WhatsApp code: {{code}} ({{package}})']);
        $this->fakeHttp($this->atSmsStub() + ['chat.africastalking.com/*' => Http::response(['status' => 'Accepted', 'messageId' => 'ATWM_1'], 200)]);
        $r = $this->as($this->agentToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'deliver_to' => '0712345678']);
        $this->assertSame(201, $r->status(), $r->content());
        $delivery = $r->json('delivery');
        $this->assertSame('sent', $delivery['status']);
        $this->assertSame('sent', $delivery['channels']['sms']['status']);
        $this->assertSame('sent', $delivery['channels']['whatsapp']['status']);
        $this->assertSame('whatsapp_africastalking', $delivery['channels']['whatsapp']['provider']);

        $wa = $this->requests('chat.africastalking.com')->first();
        $this->assertSame('https://chat.africastalking.com/whatsapp/message/send', $wa->url());
        $this->assertSame('at-key-123456', $wa->header('apiKey')[0]);
        $this->assertSame('254712345678', $wa['phoneNumber']);
        $this->assertSame('+254700000000', $wa['waNumber']);
        $this->assertStringStartsWith('WhatsApp code: ', $wa['body']['text']);
        $this->assertSame(2, DB::table('sms_logs')->count());
        $this->assertSame(1, DB::table('sms_logs')->where('type', 'whatsapp')->where('campaign', 'voucher_delivery')->count());
        $this->assertSame(1, DB::table('sms_logs')->where('type', '!=', 'whatsapp')->where('campaign', 'voucher_delivery')->count());
    }

    public function test_platform_whatsapp_settings_are_main_admin_only(): void
    {
        $r = $this->as($this->ownerToken)->putJson('/api/admin/whatsapp/settings', ['provider' => 'whatsapp_meta']);
        $this->assertSame(403, $r->status(), $r->content());
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $token = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;
        $r = $this->as($token)->putJson('/api/admin/whatsapp/settings', ['provider' => 'whatsapp_africastalking', 'api_key' => 'platform-key-1', 'username' => 'netbill', 'wa_number' => '+254700000009', 'enabled' => true, 'is_active' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('platform', $r->json('settings.source'));
        $this->assertSame('whatsapp_africastalking', DB::table('sms_provider_settings')->where('scope_key', 'whatsapp:platform')->value('provider'));
    }
}
