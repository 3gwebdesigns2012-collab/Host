<?php
namespace App\Services\Auth;

use App\Services\Platform\PlatformSettings;
use App\Services\Sms\AfricasTalkingService;
use App\Services\Sms\PlatformSmsProviderSelector;
use App\Services\Sms\VertextService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/** Sends account codes by e-mail unless the main admin enables SMS; then tries platform SMS providers before e-mail fallback. */
final class OtpDeliveryService
{
    public function __construct(
        private readonly VertextService $vertext,
        private readonly AfricasTalkingService $africasTalking,
        private readonly PlatformSmsProviderSelector $platformSenders,
    ) {}

    /** @param object{phone?:string|null,email?:string|null} $user */
    public function deliver(object $user, string $code): string
    {
        $email = trim((string) ($user->email ?? ''));
        if (! PlatformSettings::otpSmsEnabled()) {
            return $this->email($email, $code);
        }

        $phone = $this->phoneForSms((string) ($user->phone ?? ''));
        $senders = [];
        try {
            // Randomize the first attempt, but do not abandon the OTP if another active provider is available.
            $senders = $this->platformSenders->randomizedActivePlatformSenders();
        } catch (Throwable $e) {
            report($e);
        }

        foreach ($senders as $setting) {
            if ($this->tryPlatformSender($setting, $phone, $code)) {
                return 'sms';
            }
        }

        // Legacy .env configuration remains supported only when no database sender is active.
        if ($senders === []) {
            $key = trim((string) config('services.vertext.key'));
            if ($key !== '' && $this->tryVertextSms($phone, $code, $key)) {
                return 'sms';
            }
        }

        // E-mail is the final fallback after every active platform SMS option has failed to accept the handoff.
        return $this->email($email, $code);
    }

    private function tryPlatformSender(object $setting, string $phone, string $code): bool
    {
        if ($phone === '') { return false; }
        try {
            $decoded = $setting->credentials_encrypted
                ? json_decode(Crypt::decryptString((string) $setting->credentials_encrypted), true)
                : [];
            $credentials = is_array($decoded) ? $decoded : [];
        } catch (Throwable $e) {
            report($e);
            return false;
        }

        if ($setting->provider === 'vertext') {
            return $this->tryVertextSms($phone, $code, (string) ($credentials['api_key'] ?? ''));
        }
        if ($setting->provider === 'africas_talking') {
            return $this->tryAfricasTalkingSms($phone, $code, $credentials);
        }
        return false;
    }

    private function tryVertextSms(string $phone, string $code, string $key): bool
    {
        $key = trim($key);
        if ($phone === '' || $key === '') { return false; }
        $balance = $this->vertextBalance($key);
        // A known empty balance is a definite SMS failure; an unavailable/unparseable balance must not
        // block a real send attempt because the provider's send response is authoritative.
        if ($balance !== null && $balance < 1) { return false; }

        try {
            $result = $this->vertext->send($phone, $this->message($code), 'otp', null, $key, true);
            $this->assertVertextAccepted($result);
            return true;
        } catch (Throwable $e) {
            report($e);
            return false;
        }
    }

    /** @param array<string,mixed> $credentials */
    private function tryAfricasTalkingSms(string $phone, string $code, array $credentials): bool
    {
        $username = trim((string) ($credentials['username'] ?? ''));
        $key = trim((string) ($credentials['api_key'] ?? ''));
        if ($phone === '' || $username === '' || $key === '') { return false; }
        $balance = $this->africasTalkingBalance($username, $key);
        // Only a confirmed zero/negative balance blocks the send; provider acceptance decides when
        // the balance endpoint is unavailable or returns an unfamiliar response shape.
        if ($balance !== null && $balance < 1) { return false; }

        try {
            $result = $this->africasTalking->send($credentials, [$phone], $this->message($code), 'Account verification', null, true);
            $recipients = $result['SMSMessageData']['Recipients'] ?? [];
            foreach ($recipients as $recipient) {
                if (is_array($recipient) && in_array((int) ($recipient['statusCode'] ?? 0), [101, 102], true)) {
                    return true;
                }
            }
            throw new RuntimeException("Africa's Talking did not accept the verification message.");
        } catch (Throwable $e) {
            report($e);
            return false;
        }
    }

    private function vertextBalance(string $key): ?float
    {
        try {
            return $this->numericBalance($this->vertext->balance($key));
        } catch (Throwable $e) {
            // Balance is advisory; a send attempt still decides whether the provider can accept the SMS.
            report($e);
            return null;
        }
    }

    private function africasTalkingBalance(string $username, string $key): ?float
    {
        try {
            $body = $this->africasTalking->balance(['username' => $username, 'api_key' => $key]);
            return $this->numericBalance($body['UserData']['balance'] ?? $body['balance'] ?? null);
        } catch (Throwable $e) {
            report($e);
            return null;
        }
    }

    private function numericBalance(mixed $value): ?float
    {
        if (is_array($value)) {
            foreach (['available', 'balance', 'credits', 'amount'] as $key) {
                if (array_key_exists($key, $value)) {
                    $parsed = $this->numericBalance($value[$key]);
                    if ($parsed !== null) { return $parsed; }
                }
            }
            return null;
        }
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return (float) $value;
        }
        if (! is_string($value)) { return null; }
        $normal = str_replace(',', '', trim($value));
        if (! preg_match('/-?\d+(?:\.\d+)?/', $normal, $matches)) { return null; }
        return (float) $matches[0];
    }

    /** Trust a successful HTTP response unless Vertext explicitly reports rejection. */
    private function assertVertextAccepted(array $result): void
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $statusValue = $result['status'] ?? $data['status'] ?? null;
        $status = is_scalar($statusValue) ? strtolower(trim((string) $statusValue)) : '';
        $success = $result['success'] ?? $result['accepted'] ?? $data['success'] ?? $data['accepted'] ?? null;
        $error = $result['error'] ?? $result['errors'] ?? $data['error'] ?? $data['errors'] ?? null;
        $hasError = $error !== null && $error !== '' && $error !== [] && $error !== false && $error !== 0 && $error !== '0';
        $rejection = '/\\b(?:fail(?:ed|ure)?|unsuccessful|reject(?:ed)?|declin(?:ed|e)|error|unable|insufficient|invalid|denied|blocked|undeliverable|no\\s+credits|not\\s+enough\\s+(?:credits|balance)|not\\s+(?:successful|sent|accepted|delivered))\\b/';

        if ($hasError || in_array($status, ['false', 'no'], true) || preg_match($rejection, $status)) {
            throw new RuntimeException('Vertext rejected the verification message.');
        }

        if ($success !== null) {
            $successValue = is_scalar($success) ? strtolower(trim((string) $success)) : '';
            if (! in_array($successValue, ['true', '1', 'yes', 'ok', 'success', 'successful', 'accepted', 'sent', 'queued', 'delivered', 'processed', '200', '201', '202'], true)) {
                throw new RuntimeException('Vertext did not confirm the verification message.');
            }
        }

        $messageValue = $result['message'] ?? $data['message'] ?? '';
        $message = is_scalar($messageValue) ? strtolower(trim((string) $messageValue)) : '';
        if ($message !== '' && preg_match($rejection, $message)) {
            throw new RuntimeException('Vertext rejected the verification message.');
        }

        // VertextService only returns after an HTTP 2xx response. Preserve its established contract:
        // an empty 2xx body is accepted; an explicit provider rejection above triggers email fallback.
    }

    /**
     * Registration stores the phone as entered, so normalize the common Kenyan formats here before
     * handing the OTP to either SMS provider. In particular, 07…/01… must not be sent as a local number.
     */
    private function phoneForSms(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\\D+/', '', $phone) ?? '';
        if ($digits === '') { return ''; }
        if (str_starts_with($digits, '00')) { return '+'.substr($digits, 2); }
        if (preg_match('/^2540([17]\\d{8})$/', $digits, $matches)) { return '+254'.$matches[1]; }
        if (str_starts_with($digits, '254')) { return '+'.$digits; }
        if (preg_match('/^0[17]\\d{8}$/', $digits)) { return '+254'.substr($digits, 1); }
        if (preg_match('/^[17]\\d{8}$/', $digits)) { return '+254'.$digits; }
        return str_starts_with($phone, '+') ? '+'.$digits : $digits;
    }

    private function email(string $email, string $code): string
    {
        if ($email === '') { throw new RuntimeException('No e-mail address is available for verification-code delivery.'); }
        Mail::raw($this->message($code), static function ($message) use ($email): void {
            $message->to($email)->subject('Your RemitOva verification code');
        });
        return 'email';
    }

    private function message(string $code): string
    {
        return 'Your RemitOva verification code is '.$code.'. It expires in 10 minutes.';
    }
}
