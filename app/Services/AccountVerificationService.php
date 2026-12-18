<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Mail\AccountVerificationOtpMail;
use App\Models\AccountVerificationCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sms\SmsManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Smart Registration & Account Verification OTP Engine.
 *
 * Rules (100% admin-configurable via `settings` table):
 * - Admin can toggle Phone OTP (`security.phone_otp_enabled`) and Email OTP (`security.email_otp_enabled`) independently.
 * - When registering:
 *   1. If Phone OTP is enabled and user has a phone, check live SMS provider balance (when `security.otp_check_sms_balance` is ON).
 *   2. If SMS has balance -> prioritize Phone OTP FIRST (single-recipient SMS, never bulk). Optional dual copy to email if `security.otp_also_email_when_sms_sent` is enabled.
 *   3. If SMS has NO balance (or fails / unconfigured) -> automatically send Email OTP ONLY and record `fallback_reason`.
 *   4. On the verification screen, if a user does not receive SMS on phone, they can click "Switch to Email OTP" (or back to Phone OTP) using `switchChannel()`.
 */
class AccountVerificationService
{
    public function __construct(
        protected SmsManager $smsManager,
    ) {}

    public function isPhoneOtpEnabled(): bool
    {
        return Setting::getBool('security.phone_otp_enabled', true);
    }

    public function isEmailOtpEnabled(): bool
    {
        return Setting::getBool('security.email_otp_enabled', true);
    }

    public function isBalanceCheckEnabled(): bool
    {
        return (bool) Setting::getValue('security.otp_check_sms_balance', true);
    }

    public function minSmsBalance(): float
    {
        return max(0.0, (float) Setting::getValue('security.otp_min_sms_balance', 1.0));
    }

    /**
     * Dispatch a fresh 6-digit verification code honoring admin toggles & live SMS balance.
     *
     * @param  string|null  $preferredChannel  null (auto: phone-first if balance > 0) | 'sms' | 'email'
     */
    public function sendUnifiedCode(User $user, ?string $preferredChannel = null): AccountVerificationCode
    {
        $expiryMinutes = max(5, (int) Setting::getValue('security.otp_expiry_minutes', 15));
        $siteName = (string) Setting::getValue('general.site_name', config('app.name', 'Remitova'));
        $phoneEnabled = $this->isPhoneOtpEnabled();
        $emailEnabled = $this->isEmailOtpEnabled();
        // Requirement: the SAME 6-digit code goes to BOTH email and phone on
        // registration, and whichever arrives is valid. Default to ON so a user
        // is never left waiting on a single channel.
        $alsoEmail = (bool) Setting::getValue('security.otp_also_email_when_sms_sent', true);

        // Invalidate previous unverified codes for this user
        AccountVerificationCode::query()
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->delete();

        $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        $emailSent = false;
        $smsSent = false;
        $smsProvider = $this->smsManager->activeProviderName();
        $primaryChannel = 'email';
        $fallbackReason = null;
        $balanceSnapshot = null;

        $wantSms = $phoneEnabled
            && ! empty($user->phone)
            && $preferredChannel !== 'email';

        if (! $phoneEnabled && $preferredChannel !== 'email') {
            $fallbackReason = 'phone_otp_disabled_by_admin';
        } elseif (empty($user->phone) && $preferredChannel !== 'email') {
            $fallbackReason = 'no_phone_number';
        }

        // Step 1: Prioritize Phone OTP FIRST if enabled and provider has balance
        if ($wantSms) {
            $canSendSms = true;
            if ($this->isBalanceCheckEnabled()) {
                $bal = $this->smsManager->hasAvailableBalance($this->minSmsBalance());
                $smsProvider = $bal['provider'];
                $balanceSnapshot = $bal['balance'] !== null ? (string) $bal['balance'] : '0';
                if (! $bal['has_balance']) {
                    $canSendSms = false;
                    $fallbackReason = $bal['reason'] ?? 'insufficient_sms_balance';
                    Log::info('SMS OTP skipped due to insufficient balance; falling back to email OTP', [
                        'user_id' => $user->id,
                        'provider' => $smsProvider,
                        'balance' => $balanceSnapshot,
                    ]);
                }
            }

            if ($canSendSms) {
                $smsBody = "{$siteName}: Your verification code is {$code}. Valid for {$expiryMinutes} minutes. Do not share this code.";
                $log = $this->smsManager->sendSingle(
                    to: $user->phone,
                    message: $smsBody,
                    type: 'otp',
                    userId: $user->id,
                    sentBy: null
                );
                $smsSent = in_array($log->status, ['sent', 'simulated'], true);
                $smsProvider = $log->provider;

                if ($smsSent) {
                    $primaryChannel = 'sms';
                } else {
                    $fallbackReason = 'sms_delivery_failed';
                }
            }
        } elseif ($preferredChannel === 'email') {
            $fallbackReason = 'user_selected_email';
        }

        // Step 2: Send Email OTP when:
        // - SMS had no balance / failed / was disabled / user chose email (when email OTP enabled)
        // - OR admin enabled optional dual copy (`otp_also_email_when_sms_sent`)
        // - OR neither channel ended up active (safe fallback so user is never locked out)
        $shouldSendEmail = ($emailEnabled && (! $smsSent || $alsoEmail || $preferredChannel === 'email'))
            || (! $smsSent && ! $phoneEnabled && ! $emailEnabled);

        if ($shouldSendEmail && ! empty($user->email)) {
            $emailSent = $this->dispatchEmailOtp($user, $code, $expiryMinutes);
            if (! $smsSent && $emailSent) {
                $primaryChannel = 'email';
            }
        }

        return AccountVerificationCode::query()->create([
            'user_id' => $user->id,
            'code' => $code,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_sent' => $emailSent,
            'sms_sent' => $smsSent,
            'sms_provider' => $smsProvider,
            'primary_channel' => $primaryChannel,
            'fallback_reason' => $fallbackReason,
            'sms_balance_snapshot' => $balanceSnapshot,
            'attempts' => 0,
            'expires_at' => now()->addMinutes($expiryMinutes),
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * Switch an active verification flow between Phone SMS OTP and Email OTP.
     * Reuses the active valid 6-digit code if unexpired so either message works seamlessly.
     *
     * @return array{success:bool,channel:string,message:string,record:?AccountVerificationCode}
     */
    public function switchChannel(User $user, string $targetChannel): array
    {
        $channel = strtolower(trim($targetChannel)) === 'sms' ? 'sms' : 'email';
        $expiryMinutes = max(5, (int) Setting::getValue('security.otp_expiry_minutes', 15));

        if ($channel === 'email' && ! $this->isEmailOtpEnabled()) {
            return [
                'success' => false,
                'channel' => 'sms',
                'message' => 'Email OTP is currently disabled by the site administrator. Please verify via phone SMS.',
                'record' => null,
            ];
        }

        if ($channel === 'sms' && ! $this->isPhoneOtpEnabled()) {
            return [
                'success' => false,
                'channel' => 'email',
                'message' => 'Phone SMS OTP is currently disabled by the site administrator. Please verify via email.',
                'record' => null,
            ];
        }

        if ($channel === 'sms' && empty($user->phone)) {
            return [
                'success' => false,
                'channel' => 'email',
                'message' => 'No mobile phone number is saved on your account. Please verify using Email OTP.',
                'record' => null,
            ];
        }

        $record = AccountVerificationCode::query()
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $record || $record->isExpired()) {
            $fresh = $this->sendUnifiedCode($user, $channel);

            return [
                'success' => $channel === 'email' ? $fresh->email_sent : $fresh->sms_sent,
                'channel' => $fresh->primary_channel,
                'message' => $this->describeDelivery($fresh),
                'record' => $fresh,
            ];
        }

        if ($channel === 'email') {
            $sent = $this->dispatchEmailOtp($user, $record->code, $expiryMinutes);
            $record->update([
                'email_sent' => $record->email_sent || $sent,
                'primary_channel' => 'email',
                'fallback_reason' => 'user_switched_to_email',
            ]);

            return [
                'success' => $sent,
                'channel' => 'email',
                'message' => $sent
                    ? 'Switched to Email OTP! We sent your 6-digit verification code to your email address.'
                    : 'We could not dispatch the email right now. Please try again shortly.',
                'record' => $record->fresh(),
            ];
        }

        // Switching to SMS: verify balance first
        if ($this->isBalanceCheckEnabled()) {
            $bal = $this->smsManager->hasAvailableBalance($this->minSmsBalance());
            if (! $bal['has_balance']) {
                return [
                    'success' => false,
                    'channel' => 'email',
                    'message' => 'SMS service currently has insufficient balance. Please use Email OTP instead.',
                    'record' => $record,
                ];
            }
        }

        $siteName = (string) Setting::getValue('general.site_name', config('app.name', 'Remitova'));
        $log = $this->smsManager->sendSingle(
            to: (string) $user->phone,
            message: "{$siteName}: Your verification code is {$record->code}. Valid for {$expiryMinutes} minutes.",
            type: 'otp',
            userId: $user->id,
            sentBy: null
        );
        $sent = in_array($log->status, ['sent', 'simulated'], true);
        $record->update([
            'sms_sent' => $record->sms_sent || $sent,
            'sms_provider' => $log->provider,
            'primary_channel' => $sent ? 'sms' : $record->primary_channel,
            'fallback_reason' => $sent ? 'user_switched_to_sms' : 'sms_delivery_failed',
        ]);

        return [
            'success' => $sent,
            'channel' => $sent ? 'sms' : 'email',
            'message' => $sent
                ? 'SMS OTP sent to your phone number! Enter the 6-digit code below.'
                : 'SMS delivery failed. Please verify using your Email OTP.',
            'record' => $record->fresh(),
        ];
    }

    public function describeDelivery(AccountVerificationCode $record): string
    {
        if ($record->primary_channel === 'sms' && $record->sms_sent) {
            return $record->email_sent
                ? 'We sent your 6-digit verification code to your phone FIRST (and a backup copy to your email). Enter it below.'
                : 'We sent a 6-digit SMS verification code to your phone number first. Didn\'t receive it? Switch to Email OTP below.';
        }

        if ($record->email_sent) {
            if (in_array($record->fallback_reason, ['insufficient_sms_balance', 'sms_balance_unavailable'], true)) {
                return 'SMS credit is currently unavailable, so we automatically sent your 6-digit verification code to your email address.';
            }
            if ($record->fallback_reason === 'phone_otp_disabled_by_admin') {
                return 'We sent your 6-digit verification code to your email address.';
            }

            return 'We sent a 6-digit verification code to your email address. Check your inbox (and spam folder) and enter it below.';
        }

        return 'Verification code generated. Click Resend or switch verification channel if you have not received it.';
    }

    protected function dispatchEmailOtp(User $user, string $code, int $expiryMinutes): bool
    {
        try {
            Mail::to($user->email)->send(new AccountVerificationOtpMail($user, $code, $expiryMinutes));

            return true;
        } catch (Throwable $e) {
            Log::warning('Account verification OTP email dispatch failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Verify the 6-digit code (whether user received it via SMS or email).
     *
     * @return array{verified:bool,message:string}
     */
    public function verifyCode(User $user, string $inputCode): array
    {
        $cleanCode = preg_replace('/\D+/', '', trim($inputCode)) ?? '';
        if (strlen($cleanCode) !== 6) {
            return ['verified' => false, 'message' => 'Please enter the exact 6-digit verification code.'];
        }

        $record = AccountVerificationCode::query()
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $record) {
            return ['verified' => false, 'message' => 'No active verification code found. Click "Resend Code" to get a fresh one.'];
        }

        if ($record->isExpired()) {
            return ['verified' => false, 'message' => 'This verification code has expired. Please request a new 6-digit code.'];
        }

        if ($record->attempts >= 8) {
            return ['verified' => false, 'message' => 'Too many incorrect attempts. Please request a fresh verification code.'];
        }

        if (! hash_equals($record->code, $cleanCode)) {
            $record->increment('attempts');

            return ['verified' => false, 'message' => 'Invalid 6-digit verification code. Check your SMS or email and try again.'];
        }

        $now = now();
        $record->update(['verified_at' => $now]);

        $channel = $record->primary_channel === 'sms' ? 'phone_otp' : 'email_otp';

        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? $now,
            'phone_verified_at' => $user->phone ? ($user->phone_verified_at ?? $now) : null,
            'account_verified_at' => $now,
            'verification_channel' => $channel,
        ])->save();

        return ['verified' => true, 'message' => 'Account verified successfully! Redirecting to your dashboard.'];
    }
}
