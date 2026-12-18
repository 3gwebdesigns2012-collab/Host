<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\NotificationTrigger;
use App\Models\TriggerDispatchLog;
use App\Models\User;
use App\Services\Sms\SmsManager;
use App\Support\BrandingConfig;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Multi-channel event trigger dispatcher (Email + SMS + WhatsApp) strictly backed by `notification_triggers`.
 * Admins edit templates, placeholders & activate/deactivate each trigger/channel in DB.
 */
class NotificationTriggerService
{
    public function __construct(
        protected EmailTrackingService $tracker,
        protected SmsManager $sms,
    ) {}

    /**
     * Fire a named trigger for a user with placeholder replacements.
     *
     * @param  array<string, string|int|float|null>  $vars
     * @return array{dispatched:bool,channels:list<string>,whatsapp_url:?string}
     */
    public function fire(string $eventKey, ?User $user, array $vars = [], ?string $overrideEmail = null, ?string $overridePhone = null): array
    {
        try {
            if (! Schema::hasTable('notification_triggers')) {
                return ['dispatched' => false, 'channels' => [], 'whatsapp_url' => null];
            }

            $trigger = NotificationTrigger::query()->where('event_key', $eventKey)->first();
            if (! $trigger || ! $trigger->is_active) {
                return ['dispatched' => false, 'channels' => [], 'whatsapp_url' => null];
            }

            $site = BrandingConfig::site();
            $baseUrl = \App\Support\SiteUrl::baseUrl();
            $vars = array_merge([
                'name' => $user?->name ?? 'Valued Customer',
                'email' => $overrideEmail ?? $user?->email ?? '',
                'site_name' => $site['trade_name'],
                'site_phone' => $site['phone_primary'],
                'site_email' => $site['email_primary'],
                'url' => $baseUrl,
            ], $vars);
            $email = trim((string) ($overrideEmail ?? $user?->email ?? ''));
            $phone = trim((string) ($overridePhone ?? $user?->whatsapp_number ?? $user?->phone ?? ''));
            $channels = [];
            $waUrl = null;

            // 1. Branded Email with open-tracking pixel
            if ($trigger->send_email && $email !== '' && str_contains($email, '@')) {
                $subject = $this->render($trigger->email_subject, $vars);
                $body = $this->render($trigger->email_body, $vars);
                $bannerMap = [
                    'package_upgraded' => 'Subscription Activated',
                    'package_expiring' => 'Subscription Expiry Reminder',
                    'package_expiry_reminder' => 'Subscription Expiry Reminder',
                    'package_expired' => 'Subscription Expired Notice',
                    'payment_received' => 'Payment Confirmation',
                    'kyc_approved' => 'KYC Verification Approved',
                    'kyc_rejected' => 'KYC Update Required',
                    'welcome_user' => 'Welcome to '.$site['trade_name'],
                    'new_inquiry' => 'New Service Enquiry',
                    'wishlist_added' => 'Saved Service',
                    'price_drop' => 'Service Price Update',
                ];
                $viewData = [
                    'title' => $subject,
                    'banner' => $bannerMap[$eventKey] ?? ($trigger->name ?: 'Account Notification'),
                    'bodyText' => $body,
                    'actionUrl' => (string) ($vars['url'] ?? $baseUrl),
                    'actionLabel' => (string) ($vars['action_label'] ?? ($eventKey === 'package_upgraded' ? 'Open Dashboard →' : 'View Details →')),
                    'trackingPixelUrl' => $pixelUrl = $this->tracker->pixelUrl($this->tracker->registerOutbound($email, $subject, "trigger:{$eventKey}")),
                    'recipientEmail' => $email,
                    'recipientUser' => $user,
                    'user' => $user,
                ];
                if ($eventKey === 'package_upgraded') {
                    $viewData['highlights'] = array_filter([
                        'Package' => $vars['package_name'] ?? null,
                        'Amount' => $vars['amount'] ?? null,
                        'Valid Until' => $vars['expires_at'] ?? null,
                        'Included Service Details' => $vars['service_details'] ?? null,
                    ], static fn ($v) => $v !== null && $v !== '');
                }
                $status = 'sent';
                try {
                    Mail::send('emails.trigger-generic', $viewData, static function ($m) use ($email, $subject): void {
                        $m->to($email)->subject($subject);
                    });
                } catch (Throwable $e) {
                    $smtpUser = trim((string) config('mail.mailers.smtp.username', ''));
                    $curFrom = strtolower(trim((string) config('mail.from.address', '')));
                    $fromName = trim((string) config('mail.from.name', $site['company_legal_name'] ?? $site['trade_name']));
                    if ($smtpUser !== '' && filter_var($smtpUser, FILTER_VALIDATE_EMAIL) && strtolower($smtpUser) !== $curFrom) {
                        try {
                            Mail::send('emails.trigger-generic', $viewData, static function ($m) use ($email, $subject, $smtpUser, $fromName): void {
                                $m->from($smtpUser, $fromName)->to($email)->subject($subject);
                            });
                        } catch (Throwable $retryErr) {
                            \Illuminate\Support\Facades\Log::warning('Trigger email failed after sender retry', ['event' => $eventKey, 'to' => $email, 'error' => $retryErr->getMessage()]);
                            $status = 'queued';
                        }
                    } else {
                        \Illuminate\Support\Facades\Log::warning('Trigger email dispatch failed', ['event' => $eventKey, 'to' => $email, 'error' => $e->getMessage()]);
                        $status = 'queued';
                    }
                }

                TriggerDispatchLog::query()->create([
                    'trigger_id' => $trigger->id,
                    'event_key' => $eventKey,
                    'user_id' => $user?->id,
                    'recipient_email' => $email,
                    'channel' => 'email',
                    'status' => $status,
                    'rendered_message' => $subject."\n".$body,
                ]);
                $channels[] = 'email';
            }

            // 2. SMS via SmsManager
            if ($trigger->send_sms && $phone !== '') {
                $smsText = $this->render($trigger->sms_body, $vars);
                $status = 'queued';
                try {
                    if ($this->sms->hasAvailableBalance()) {
                        $this->sms->send($phone, $smsText);
                        $status = 'sent';
                    } else {
                        $status = 'skipped';
                    }
                } catch (Throwable) {
                    $status = 'queued';
                }

                TriggerDispatchLog::query()->create([
                    'trigger_id' => $trigger->id,
                    'event_key' => $eventKey,
                    'user_id' => $user?->id,
                    'recipient_phone' => $phone,
                    'channel' => 'sms',
                    'status' => $status,
                    'rendered_message' => $smsText,
                ]);
                $channels[] = 'sms';
            }

            // 3. WhatsApp notification (Cloud API ready + wa.me deep link logged)
            if ($trigger->send_whatsapp && $phone !== '') {
                $waText = $this->render($trigger->whatsapp_body, $vars);
                $digits = preg_replace('/\D+/', '', $phone) ?? '';
                if (str_starts_with($digits, '0') && strlen($digits) === 10) {
                    $digits = '254'.substr($digits, 1);
                }
                $waUrl = null;
                if ($digits !== '') {
                    $prefix = 'https://wa.me/'.$digits.'?text=';
                    $encoded = rawurlencode($waText);
                    if (strlen($prefix.$encoded) > 500) {
                        // Keep full text in rendered_message; fit wa.me deep link safely within VARCHAR(500)
                        $shortText = mb_substr($waText, 0, 220);
                        while (strlen($prefix.rawurlencode($shortText.'...')) > 500 && mb_strlen($shortText) > 20) {
                            $shortText = mb_substr($shortText, 0, mb_strlen($shortText) - 15);
                        }
                        $encoded = rawurlencode(rtrim($shortText).'...');
                    }
                    $waUrl = substr($prefix.$encoded, 0, 500);
                }

                TriggerDispatchLog::query()->create([
                    'trigger_id' => $trigger->id,
                    'event_key' => $eventKey,
                    'user_id' => $user?->id,
                    'recipient_phone' => $phone,
                    'channel' => 'whatsapp',
                    'status' => 'sent',
                    'rendered_message' => $waText,
                    'whatsapp_url' => $waUrl,
                ]);
                $channels[] = 'whatsapp';
            }

            if ($channels !== []) {
                $trigger->forceFill([
                    'dispatched_count' => (int) $trigger->dispatched_count + 1,
                    'last_dispatched_at' => now(),
                ])->save();
            }

            return ['dispatched' => $channels !== [], 'channels' => $channels, 'whatsapp_url' => $waUrl];
        } catch (Throwable) {
            return ['dispatched' => false, 'channels' => [], 'whatsapp_url' => null];
        }
    }

    /**
     * @param  array<string, string|int|float|null>  $vars
     */
    public function render(string $template, array $vars): string
    {
        $replace = [];
        foreach ($vars as $k => $v) {
            $replace['{'.$k.'}'] = (string) ($v ?? '');
        }

        return strtr($template, $replace);
    }
}
