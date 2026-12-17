<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\EmailTrackingLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\BrandingConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Outbound email open-tracking pixel engine.
 * - Tracks IP, location, device/OS/browser, and minutes elapsed since sent_at.
 * - Notifies admin email upon open.
 * - Strictly EXCLUDES admin opens (logged-in admins, admin-alert emails, preview renders).
 */
class EmailTrackingService
{
    /** 1x1 transparent GIF binary */
    public const TRANSPARENT_GIF_BASE64 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function registerOutbound(string $recipientEmail, string $subject, string $templateKey = 'general'): ?EmailTrackingLog
    {
        try {
            if (! Schema::hasTable('email_tracking_logs')) {
                return null;
            }
            if (! (bool) Setting::getValue('email_tracking.enabled', true)) {
                return null;
            }

            $clean = strtolower(trim($recipientEmail));
            if ($clean === '' || ! str_contains($clean, '@')) {
                return null;
            }

            // Never track alert emails sent to admin users or admin alert address
            $adminAlert = strtolower(trim(BrandingConfig::site()['admin_alert_email'] ?? ''));
            if ($adminAlert !== '' && $clean === $adminAlert) {
                return null;
            }
            if (User::query()->where('email', $clean)->whereIn('role', ['admin', 'moderator', 'support', 'analyst'])->exists()) {
                return null;
            }

            return EmailTrackingLog::query()->create([
                'token' => Str::random(40),
                'recipient_email' => $clean,
                'subject' => Str::limit($subject, 240),
                'template_key' => Str::limit($templateKey, 75),
                'exclude_admin_opens' => true,
                'sent_at' => now(),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    public function pixelUrl(?EmailTrackingLog $log): ?string
    {
        if (! $log) {
            return null;
        }

        return url('/t/email-open/'.$log->token.'.gif');
    }

    public function recordOpen(string $token, Request $request): ?EmailTrackingLog
    {
        $log = EmailTrackingLog::query()->where('token', $token)->first();
        if (! $log) {
            return null;
        }

        // CRITICAL: Never track when an Admin opens the email
        $skipAdmin = (bool) Setting::getValue('email_tracking.skip_admin_opens', true);
        if ($skipAdmin && $log->exclude_admin_opens) {
            $viewer = $request->user();
            if ($viewer && $viewer->isAdmin()) {
                return $log;
            }
            if ($request->boolean('admin_preview') || $request->header('X-Remitova-Admin-Preview') === '1' || $request->header('X-KAD-Admin-Preview') === '1') {
                return $log;
            }
        }

        $ip = (string) ($request->ip() ?? 'unknown');
        $ua = (string) ($request->userAgent() ?? '');
        $device = $this->parseDevice($ua);
        $location = $this->resolveLocation($request, $ip);
        $now = now();
        $isFirst = $log->first_opened_at === null;
        $minutes = $log->sent_at ? max(0, (int) floor($log->sent_at->diffInSeconds($now, false) / 60)) : 0;

        $log->forceFill([
            'open_count' => (int) $log->open_count + 1,
            'first_opened_at' => $log->first_opened_at ?? $now,
            'last_opened_at' => $now,
            'minutes_to_first_open' => $log->minutes_to_first_open ?? $minutes,
            'last_open_ip' => Str::limit($ip, 60),
            'last_open_location' => Str::limit($location, 175),
            'last_open_device' => Str::limit($device, 175),
            'last_user_agent' => Str::limit($ua, 390),
        ])->save();

        if ($isFirst && ! $log->admin_notified && (bool) Setting::getValue('email_tracking.notify_admin_on_open', true)) {
            $this->notifyAdmin($log, $minutes, $ip, $location, $device);
        }

        return $log;
    }

    public function parseDevice(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown Device / Email Client';
        }
        $lower = strtolower($ua);
        $type = 'Desktop';
        if (str_contains($lower, 'googleimageproxy')) {
            return 'Gmail Image Proxy (Desktop/Mobile)';
        }
        if (str_contains($lower, 'iphone') || str_contains($lower, 'android') && str_contains($lower, 'mobile')) {
            $type = 'Mobile';
        } elseif (str_contains($lower, 'ipad') || str_contains($lower, 'tablet')) {
            $type = 'Tablet';
        }

        $os = match (true) {
            str_contains($lower, 'iphone') || str_contains($lower, 'ipad') => 'iOS',
            str_contains($lower, 'android') => 'Android',
            str_contains($lower, 'windows') => 'Windows',
            str_contains($lower, 'mac os') || str_contains($lower, 'macintosh') => 'macOS',
            str_contains($lower, 'linux') => 'Linux',
            default => 'Other OS',
        };

        $browser = match (true) {
            str_contains($lower, 'outlook') => 'Outlook',
            str_contains($lower, 'applewebkit') && str_contains($lower, 'safari') && ! str_contains($lower, 'chrome') => 'Safari / Apple Mail',
            str_contains($lower, 'edg') => 'Edge',
            str_contains($lower, 'chrome') => 'Chrome',
            str_contains($lower, 'firefox') => 'Firefox',
            default => 'Mail Client',
        };

        return "{$type} · {$os} · {$browser}";
    }

    public function resolveLocation(Request $request, string $ip): string
    {
        $city = trim((string) ($request->header('CF-IPCity') ?: $request->header('X-Geo-City', '')));
        $country = trim((string) ($request->header('CF-IPCountry') ?: $request->header('X-Geo-Country', '')));
        if ($city !== '' && $country !== '') {
            return "{$city}, {$country}";
        }
        if ($country !== '' && strtoupper($country) !== 'XX') {
            return $country;
        }
        if (in_array($ip, ['127.0.0.1', '::1', 'localhost', ''], true) || str_starts_with($ip, '10.') || str_starts_with($ip, '192.168.')) {
            return 'Local / Private Network';
        }

        return 'IP '.$ip.' (Geo Header Unavailable)';
    }

    protected function notifyAdmin(EmailTrackingLog $log, int $minutes, string $ip, string $location, string $device): void
    {
        $site = BrandingConfig::site();
        $adminEmail = trim((string) ($site['admin_alert_email'] ?: $site['email_primary'] ?: ''));
        if ($adminEmail === '' || ! str_contains($adminEmail, '@')) {
            return;
        }

        try {
            $body = "Email Open Alert ({$site['trade_name']})\n\n"
                ."Recipient: {$log->recipient_email}\n"
                ."Subject: {$log->subject}\n"
                ."Opened After: {$minutes} minute(s) from sending\n"
                ."Opened At: ".now()->toDateTimeString()." EAT\n"
                ."IP Address: {$ip}\n"
                ."Location: {$location}\n"
                ."Device: {$device}\n\n"
                ."Note: This admin notification itself is NOT tracked.";

            $alertSubject = "[Email Opened] {$log->recipient_email} opened \"{$log->subject}\" ({$minutes} min after sent)";
            Mail::send('emails.trigger-generic', [
                'title' => "Email Open Alert ({$site['trade_name']})",
                'banner' => 'Email Tracking Alert',
                'bodyText' => "A tracked recipient just opened your outbound email. Note: This admin notification itself is NOT tracked.",
                'highlights' => [
                    'Recipient' => (string) $log->recipient_email,
                    'Subject' => (string) $log->subject,
                    'Opened After' => "{$minutes} minute(s) from sending",
                    'Opened At' => now()->toDateTimeString().' EAT',
                    'IP Address' => (string) $ip,
                    'Location' => (string) $location,
                    'Device' => (string) $device,
                ],
                'actionUrl' => \App\Support\SiteUrl::baseUrl().'/admin/communications/email-tracking',
                'actionLabel' => 'View Email Tracking Logs →',
                'recipientEmail' => $adminEmail,
            ], static function ($m) use ($adminEmail, $alertSubject): void {
                $m->to($adminEmail)->subject($alertSubject);
            });

            $log->update(['admin_notified' => true]);
        } catch (Throwable) {
            // Do not break the 1x1 GIF response if SMTP is unconfigured
        }
    }
}
