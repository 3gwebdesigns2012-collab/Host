<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Sms\AfricasTalkingSmsService;
use App\Services\Sms\VertextSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Regression cover for two live complaints:
 *   - "Saving Africa's Talking settings gives a 504"
 *   - "Vertext check balance still says connected instead of a real balance"
 */
class SmsGatewayBalanceAndTimeoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_vertext_never_reports_a_balance_it_did_not_receive(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        // Gateway answers 200 but with a payload carrying no monetary figure.
        Http::fake(['*' => Http::response(['status' => 'ok', 'message' => 'Success'], 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertFalse($result['success'], 'A 200 with no balance must not be reported as success.');
        $this->assertNull($result['balance']);
        $this->assertStringNotContainsStringIgnoringCase(
            'connected',
            (string) $result['message'],
            'The word "connected" must never stand in for a real balance.'
        );
        $this->assertStringContainsString('no balance field', (string) $result['message']);
    }

    public function test_vertext_reports_an_empty_success_body_as_empty_not_as_a_balance(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        // This is the exact live failure: HTTP 200 with a completely empty body.
        Http::fake(['*' => Http::response('', 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertFalse($result['success']);
        $this->assertNull($result['balance']);
        $this->assertStringContainsStringIgnoringCase('empty', (string) $result['message']);
        $this->assertStringNotContainsStringIgnoringCase('connected', (string) $result['message']);
    }

    public function test_vertext_tries_every_credential_style_before_giving_up(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        // Reject the first two styles, then answer properly on a later one.
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return $calls <= 2
                ? Http::response(['error' => 'unauthorized'], 401)
                : Http::response(['balance' => 'KES 777.00'], 200);
        });

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertTrue($result['success'], 'A later credential style must be able to succeed.');
        $this->assertSame('777.00', $result['balance']);
        $this->assertGreaterThan(2, $calls);
    }

    public function test_vertext_stops_probing_after_a_non_auth_failure(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return Http::response('', 404);
        });

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertFalse($result['success']);
        $this->assertSame(1, $calls, 'A 404 means the endpoint does not exist; probing further is pointless.');
        $this->assertStringContainsString('404', (string) $result['message']);
    }

    public function test_an_unreadable_balance_does_not_silently_block_sms_otp(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Setting::setValue('security.otp_check_sms_balance', true, 'security', 'boolean');

        // Gateway cannot report a balance at all.
        Http::fake(['*' => Http::response('', 200)]);

        $availability = app(\App\Services\Sms\SmsManager::class)->hasAvailableBalance(1.0, 'vertext');

        $this->assertTrue(
            $availability['has_balance'],
            'A balance we could not read is not a zero balance; SMS must still be attempted.'
        );
        $this->assertTrue($availability['unverified'] ?? false);
    }

    public function test_vertext_returns_the_real_balance_from_a_nested_payload(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        Http::fake(['*' => Http::response(['data' => ['balance' => 'KES 12,345.67']], 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertTrue($result['success']);
        $this->assertSame('12,345.67', $result['balance']);
        $this->assertSame('KES', $result['currency']);
        $this->assertSame(12345.67, $result['units']);
    }

    public function test_vertext_handles_a_bare_numeric_balance_and_ksh_prefix(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        Http::fake(['*' => Http::response(['credits' => 'KSh 4,500'], 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertTrue($result['success']);
        $this->assertSame('KES', $result['currency'], 'KSh must normalise to KES.');
        $this->assertSame(4500.0, $result['units']);
    }

    public function test_vertext_balance_call_completes_against_a_fake_gateway(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);

        Http::fake(['*' => Http::response(['balance' => 'KES 10'], 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sms/balance'));
        $this->assertTrue($result['success']);
    }

    public function test_vertext_single_send_posts_real_json_with_a_string_recipient(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Http::fake(['*' => Http::response(['success' => true, 'message_id' => 'abc123'], 200)]);

        app(VertextSmsService::class)->sendSingle('0712345678', 'Hello from Vertext!');

        Http::assertSent(function ($request) {
            $body = $request->data();

            return str_ends_with($request->url(), '/v1/sms/send')
                && $request->hasHeader('X-API-Key', 'test-key')
                && is_string($body['to'] ?? null)
                && ($body['to'] ?? '') === '0712345678'
                && ($body['message'] ?? '') === 'Hello from Vertext!';
        });
    }

    public function test_vertext_bulk_send_posts_a_json_array_of_recipients(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        app(VertextSmsService::class)->sendBulk(['0712345678', '0723456789'], 'Hello everyone!', 'Promo Oct');

        Http::assertSent(function ($request) {
            $body = $request->data();

            return str_ends_with($request->url(), '/v1/sms/bulk')
                && is_array($body['to'] ?? null)
                && count($body['to']) === 2
                && ($body['campaign'] ?? '') === 'Promo Oct';
        });
    }

    public function test_vertext_balance_accepts_the_documented_flat_balance_key(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Http::fake(['*' => Http::response(['balance' => 12345], 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertTrue($result['success']);
        $this->assertSame(12345.0, $result['units']);
    }

    public function test_vertext_balance_accepts_a_bare_numeric_body(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Http::fake(['*' => Http::response('12345', 200)]);

        $result = app(VertextSmsService::class)->checkBalance();

        $this->assertTrue($result['success']);
        $this->assertSame(12345.0, $result['units']);
    }

    public function test_vertext_balance_sends_x_api_key_header(): void
    {
        Setting::setValue('sms.vertext_api_key', 'my-vertext-key', 'sms', 'string', true);
        Http::fake(['*' => Http::response(['balance' => 'KES 500'], 200)]);

        app(VertextSmsService::class)->checkBalance();

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/v1/sms/balance')
                && $request->method() === 'GET'
                && $request->hasHeader('X-API-Key', 'my-vertext-key');
        });
    }

    public function test_registration_sends_the_same_code_to_email_and_phone(): void
    {
        Setting::setValue('sms.vertext_api_key', 'test-key', 'sms', 'string', true);
        Setting::setValue('security.otp_also_email_when_sms_sent', true, 'security', 'boolean');
        Setting::setValue('security.otp_check_sms_balance', false, 'security', 'boolean');

        Http::fake(['*' => Http::response(['success' => true, 'message_id' => 'm1'], 200)]);
        Mail::fake();

        $user = \App\Models\User::create([
            'tenant_id' => 1,
            'name' => 'OTP Dual Channel',
            'email' => 'verify-me@example.com',
            'phone' => '0712345678',
            'password' => \Illuminate\Support\Facades\Hash::make('Password#2026'),
            'role' => 'user',
            'status' => 'active',
        ]);

        $record = app(\App\Services\AccountVerificationService::class)->sendUnifiedCode($user);

        $this->assertTrue($record->sms_sent, 'The code must go out over SMS.');
        $this->assertTrue($record->email_sent, 'The same code must also go out by email.');
        $this->assertSame(6, strlen($record->code));

        Mail::assertSent(\App\Mail\AccountVerificationOtpMail::class, function ($mail) use ($record) {
            return $mail->hasTo('verify-me@example.com') && $mail->code === $record->code;
        });

        // The SMS must be the documented single-recipient JSON call, never bulk.
        Http::assertSent(function ($request) {
            $body = $request->data();

            return str_ends_with($request->url(), '/v1/sms/send')
                && is_string($body['to'] ?? null)
                && str_contains((string) ($body['message'] ?? ''), 'verification code');
        });

        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/v1/sms/bulk'));
    }

    public function test_africas_talking_balance_returns_units_for_the_real_reply_shape(): void
    {
        Setting::setValue('sms.at_username', 'kenyaautodeals', 'sms');
        Setting::setValue('sms.at_api_key', 'atsk_test', 'sms', 'string', true);

        Http::fake([
            '*' => Http::response([
                'UserData' => ['balance' => 'KES 9876.50'],
            ], 200),
        ]);

        $result = app(AfricasTalkingSmsService::class)->checkBalance();

        $this->assertTrue($result['success']);
        $this->assertSame('9876.50', $result['balance']);
        $this->assertSame('KES', $result['currency']);
        $this->assertSame(9876.5, $result['units']);
    }

    public function test_africas_talking_uses_the_live_host_for_a_real_username(): void
    {
        Setting::setValue('sms.at_username', 'kenyaautodeals', 'sms');
        Setting::setValue('sms.at_api_key', 'atsk_test', 'sms', 'string', true);

        Http::fake(['*' => Http::response(['UserData' => ['balance' => 'KES 1']], 200)]);

        app(AfricasTalkingSmsService::class)->checkBalance();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.africastalking.com')
                && ! str_contains($request->url(), 'sandbox');
        });
    }

    public function test_sms_center_index_does_not_call_the_gateway_while_rendering(): void
    {
        // The page must not perform an outbound HTTP call during render; doing so
        // is what exhausted workers and produced the 504 on the following POST.
        // Rendering itself is covered by the admin smoke tests; here we assert the
        // controller no longer triggers a gateway call by construction.
        $source = file_get_contents(app_path('Http/Controllers/Admin/SmsController.php'));
        $indexBody = substr($source, strpos($source, 'public function index'), 2000);
        $this->assertStringNotContainsString(
            'checkBalance(',
            $indexBody,
            'SmsController::index must not call the gateway while rendering.'
        );
    }
}
