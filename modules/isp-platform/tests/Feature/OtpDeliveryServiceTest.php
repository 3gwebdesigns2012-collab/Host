<?php
namespace Tests\Feature;

use App\Services\Auth\OtpDeliveryService;
use App\Services\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class OtpDeliveryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSettings::flush();
    }

    private function sender(string $provider, array $credentials, bool $enableOtpSms = true): void
    {
        if ($enableOtpSms) { PlatformSettings::put('auth', ['otp_sms_enabled' => true]); }
        DB::table('sms_provider_settings')->insert([
            'scope_key' => 'platform', 'provider' => $provider,
            'credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            'enabled' => true, 'is_active' => true, 'updated_at' => now(), 'created_at' => now(),
        ]);
    }

    private function expectEmail(string $email, string $code): void
    {
        Mail::shouldReceive('raw')->once()->withArgs(static function (string $message, callable $callback) use ($email, $code): bool {
            return str_contains($message, $code) && str_contains($message, 'expires in 10 minutes') && is_callable($callback);
        });
    }

    public function test_otp_is_email_only_by_default_even_with_an_active_sms_sender(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key'], false);
        Http::fake();
        $this->expectEmail('user@example.test', '123789');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '123789');

        self::assertSame('email', $channel);
        Http::assertSentCount(0);
        $this->assertDatabaseCount('sms_logs', 0);
    }

    public function test_vertext_sends_only_sms_when_balance_is_at_least_one(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 1], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response('', 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '123456');

        self::assertSame('sms', $channel);
        Http::assertSentCount(2);
        Http::assertSent(static fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/v1/sms/send') && ($request['message'] ?? null) === 'Your RemitOva verification code is 123456. It expires in 10 minutes.');
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'sent']);
        $log = DB::table('sms_logs')->where('provider', 'vertext')->first();
        self::assertSame('[verification message redacted]', $log->message);
        self::assertStringNotContainsString('123456', (string) $log->message);
        self::assertStringNotContainsString('123456', (string) $log->provider_response);
    }

    public function test_vertext_normalizes_a_local_kenyan_phone_for_account_verification(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 1], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['status' => 'sent'], 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '0712 345 678', 'email' => 'user@example.test'], '123987');

        self::assertSame('sms', $channel);
        Http::assertSent(static fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/v1/sms/send')
            && ($request['to'] ?? null) === '+254712345678');
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'sent']);
    }

    public function test_vertext_sms_rejection_falls_back_to_the_registered_email(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 1], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['error' => 'rejected'], 503),
        ]);
        $this->expectEmail('user@example.test', '456789');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '456789');

        self::assertSame('email', $channel);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'failed']);
    }

    public function test_vertext_falls_back_to_email_when_balance_is_below_one(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake(['https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 0], 200)]);
        $this->expectEmail('user@example.test', '654321');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '654321');

        self::assertSame('email', $channel);
        Http::assertSentCount(1);
        Http::assertSent(static fn ($request) => $request->method() === 'GET' && str_contains($request->url(), '/v1/sms/balance'));
        $this->assertDatabaseCount('sms_logs', 0);
    }

    public function test_vertext_attempts_sms_when_balance_cannot_be_confirmed(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['unexpected' => 'shape'], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['status' => 'sent'], 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '112233');

        self::assertSame('sms', $channel);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'sent']);
    }

    public function test_africas_talking_attempts_sms_when_balance_request_fails(): void
    {
        $this->sender('africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-talking-test-key']);
        Http::fake([
            'https://api.africastalking.com/version1/user*' => Http::response(['message' => 'temporarily unavailable'], 503),
            'https://api.africastalking.com/version1/messaging' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '+254712345678', 'statusCode' => 101]]]], 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '112244');

        self::assertSame('sms', $channel);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'africas_talking', 'recipient' => '+254712345678', 'status' => 'sent']);
    }

    public function test_africas_talking_recipient_rejection_falls_back_to_email(): void
    {
        $this->sender('africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-talking-test-key']);
        Http::fake([
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 10']], 200),
            'https://api.africastalking.com/version1/messaging' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '+254712345678', 'statusCode' => 404]]]], 200),
        ]);
        $this->expectEmail('user@example.test', '887766');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '887766');

        self::assertSame('email', $channel);
        Http::assertSentCount(2);
    }

    public function test_africas_talking_uses_the_active_platform_sender_instead_of_an_inactive_vertext_sender(): void
    {
        $this->sender('vertext', ['api_key' => 'inactive-vertext-key']);
        $this->sender('africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-talking-test-key']);
        DB::table('sms_provider_settings')->where('scope_key', 'platform')->where('provider', 'vertext')->update(['is_active' => false]);
        Http::fake([
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 1.0']], 200),
            'https://api.africastalking.com/version1/messaging' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '+254712345678', 'statusCode' => 101]]]], 200),
        ]);
        Mail::shouldReceive('raw')->never();

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '778899');

        self::assertSame('sms', $channel);
        Http::assertSentCount(2);
        Http::assertSent(static fn ($request) => $request->method() === 'GET' && str_contains($request->url(), '/version1/user'));
        Http::assertSent(static fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/version1/messaging'));
        $this->assertDatabaseHas('sms_logs', ['provider' => 'africas_talking', 'recipient' => '+254712345678', 'type' => 'single', 'status' => 'sent']);
        $log = DB::table('sms_logs')->where('provider', 'africas_talking')->first();
        self::assertSame('[verification message redacted]', $log->message);
        self::assertStringNotContainsString('778899', (string) $log->message);
        self::assertStringNotContainsString('778899', (string) $log->provider_response);
    }

    public function test_vertext_explicit_rejection_in_a_successful_http_response_falls_back_to_email(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 5], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['status' => 'rejected'], 200),
        ]);
        $this->expectEmail('user@example.test', '998877');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '998877');

        self::assertSame('email', $channel);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'failed']);
    }

    public function test_otp_tries_each_random_active_provider_before_email_fallback(): void
    {
        $this->sender('vertext', ['api_key' => 'vertext-test-key']);
        $this->sender('africas_talking', ['username' => 'sandbox', 'api_key' => 'africas-talking-test-key']);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => 5], 200),
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['error' => 'unavailable'], 503),
            'https://api.africastalking.com/version1/user*' => Http::response(['UserData' => ['balance' => 'KES 10']], 200),
            'https://api.africastalking.com/version1/messaging' => Http::response(['SMSMessageData' => ['Recipients' => [['number' => '+254712345678', 'statusCode' => 404]]]], 200),
        ]);
        $this->expectEmail('user@example.test', '443322');

        $channel = app(OtpDeliveryService::class)->deliver((object)['phone' => '+254712345678', 'email' => 'user@example.test'], '443322');

        self::assertSame('email', $channel);
        Http::assertSentCount(4);
        Http::assertSent(static fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/v1/sms/send'));
        Http::assertSent(static fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/version1/messaging'));
        $this->assertDatabaseHas('sms_logs', ['provider' => 'vertext', 'recipient' => '+254712345678', 'type' => 'otp', 'status' => 'failed']);
        $this->assertDatabaseHas('sms_logs', ['provider' => 'africas_talking', 'recipient' => '+254712345678', 'status' => 'failed']);
    }
}
