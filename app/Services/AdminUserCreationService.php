<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AdminUserCreation;
use App\Models\AdminUserCreationSetting;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminUserCreationService
{
    public function __construct(
        private readonly SalesAgentService $salesAgentService,
        private readonly NotificationTriggerService $triggers,
    ) {}

    public function settings(): AdminUserCreationSetting
    {
        return AdminUserCreationSetting::current();
    }

    /**
     * Generate a strong random password with upper, lower, digit, and special character.
     */
    public function generateStrongPassword(?int $length = null): string
    {
        $len = max(10, min(32, $length ?? (int) ($this->settings()->password_length ?: 12)));
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*?';
        $all = $upper.$lower.$digits.$symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        for ($i = count($chars); $i < $len; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        // Fisher-Yates shuffle with CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Check admin hourly rate limit (default 100 creations/hour).
     */
    public function checkRateLimit(?int $adminId, int $requestedCount = 1): array
    {
        $max = max(1, (int) ($this->settings()->max_creations_per_hour ?: 100));
        if (! $adminId) {
            return ['allowed' => true, 'used' => 0, 'limit' => $max];
        }

        $used = AdminUserCreation::query()
            ->where('admin_id', $adminId)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        return [
            'allowed' => ($used + $requestedCount) <= $max,
            'used' => $used,
            'limit' => $max,
            'remaining' => max(0, $max - $used),
        ];
    }

    /**
     * Create a pre-verified user account with optional referral-partner provisioning and welcome notifications.
     *
     * @return array{user:User,creation:AdminUserCreation,plain_password:string,agent_profile:?\App\Models\SalesAgentProfile}
     */
    public function createUser(array $data, ?User $admin = null): array
    {
        $settings = $this->settings();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Invalid email address: {$email}");
        }

        if (User::where('email', $email)->exists()) {
            throw new \RuntimeException("A user account with email {$email} already exists.");
        }

        $typeSlug = trim((string) ($data['user_type'] ?? 'individual-client'));
        $userType = Schema::hasTable('user_types')
            ? UserType::where('slug', $typeSlug)->orWhere('role', $typeSlug)->first()
            : null;
        $role = $userType?->role ?: $this->normalizeRole($typeSlug);

        $plainPassword = ! empty($data['custom_password'])
            ? (string) $data['custom_password']
            : $this->generateStrongPassword();

        $name = trim((string) ($data['full_name'] ?? $data['name'] ?? ''));
        if ($name === '') {
            $local = Str::before($email, '@');
            $name = Str::title(str_replace(['.', '_', '-', '+'], ' ', $local));
        }

        $phone = ! empty($data['phone']) ? trim((string) $data['phone']) : null;
        // `users.county` is NOT NULL with a 'Nairobi' default on every production schema, so an
        // admin leaving the optional County dropdown blank must still persist a concrete value —
        // otherwise MySQL rejects the INSERT ("Column 'county' cannot be null") and no user is created.
        $county = ! empty($data['county']) ? trim((string) $data['county']) : (string) config('kenya.default_county', 'Nairobi');
        $county = $county !== '' ? $county : 'Nairobi';
        $otpBypass = array_key_exists('otp_bypass', $data) ? (bool) $data['otp_bypass'] : (bool) $settings->default_otp_bypass;
        $forcePwChange = array_key_exists('force_password_change', $data) ? (bool) $data['force_password_change'] : (bool) $settings->default_force_password_change;
        $expiryDays = isset($data['expiry_days']) ? max(1, min(365, (int) $data['expiry_days'])) : max(1, (int) $settings->default_account_expiry_days);
        $rawLocale = (string) ($data['locale'] ?? 'en');
        $locale = in_array($rawLocale, ['en', 'sw'], true) ? $rawLocale : 'en';
        $trackingToken = Str::random(40);
        $now = now();

        [$user, $creation, $agentProfile] = DB::transaction(function () use (
            $email, $name, $phone, $county, $role, $typeSlug, $plainPassword,
            $otpBypass, $forcePwChange, $expiryDays, $locale, $trackingToken,
            $now, $admin, $data
        ) {
            // `users` uses SoftDeletes but keeps the UNIQUE email index, so a trashed account would
            // otherwise block re-inviting that address forever. Purge it inside the transaction —
            // a permanent delete frees the unique key without resurrecting stale credentials, and
            // it is rolled back automatically if this creation fails further down.
            $trashed = User::onlyTrashed()->where('email', $email)->first();
            if ($trashed) {
                $trashed->forceDelete();
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'county' => $county,
                'role' => $role,
                'status' => 'active',
                'password' => Hash::make($plainPassword),
                'email_verified_at' => $otpBypass ? $now : null,
                'phone_verified_at' => ($otpBypass && $phone) ? $now : null,
                'otp_verified_at' => $otpBypass ? $now : null,
                'account_verified_at' => $otpBypass ? $now : null,
                'is_verified' => $otpBypass,
                'created_by_admin_id' => $admin?->id,
                'is_admin_created' => true,
                'profile_completion_status' => 'pending',
                'welcome_email_token' => $trackingToken,
                'must_change_password' => $forcePwChange,
                'referred_by_agent_id' => ! empty($data['referred_by_agent_id']) ? (int) $data['referred_by_agent_id'] : null,
            ]);

            $agentProfile = null;
            if ($role === 'sales_agent') {
                $agentProfile = $this->salesAgentService->provisionAgentProfile($user, [
                    'mpesa_number' => $phone,
                    'mpesa_name' => $name,
                    'coupon_percent' => $data['coupon_percent'] ?? null,
                    'manager_id' => $admin?->id,
                ]);
            }

            $creation = AdminUserCreation::create([
                'admin_id' => $admin?->id,
                'user_id' => $user->id,
                'email' => $email,
                'phone' => $phone,
                'full_name' => $name,
                'user_type' => $typeSlug,
                'county' => $county,
                'notes' => $data['notes'] ?? null,
                'temporary_password_encrypted' => Crypt::encryptString($plainPassword),
                'tracking_token' => $trackingToken,
                'locale' => $locale,
                'otp_verified_at' => $otpBypass ? $now : null,
                'profile_completion_required' => true,
                'expires_at' => $now->copy()->addDays($expiryDays),
                'status' => 'pending',
            ]);

            return [$user, $creation, $agentProfile];
        });

        $sendEmail = array_key_exists('send_welcome_email', $data) ? (bool) $data['send_welcome_email'] : (bool) $settings->default_send_welcome_email;
        $sendSms = array_key_exists('send_welcome_sms', $data) ? (bool) $data['send_welcome_sms'] : (bool) $settings->default_send_welcome_sms;
        $sendWhatsapp = array_key_exists('send_welcome_whatsapp', $data) ? (bool) $data['send_welcome_whatsapp'] : (bool) $settings->default_send_welcome_whatsapp;

        if ($sendEmail || $sendSms || $sendWhatsapp) {
            $this->dispatchWelcomeNotifications($creation, $user, $plainPassword, $sendEmail, $sendSms, $sendWhatsapp, $agentProfile);
        }

        return [
            'user' => $user,
            'creation' => $creation,
            'plain_password' => $plainPassword,
            'agent_profile' => $agentProfile,
        ];
    }

    /**
     * Dispatch welcome HTML email (with open-tracking pixel) + optional SMS / WhatsApp via trigger service.
     */
    public function dispatchWelcomeNotifications(
        AdminUserCreation $creation,
        User $user,
        string $plainPassword,
        bool $sendEmail = true,
        bool $sendSms = false,
        bool $sendWhatsapp = false,
        ?\App\Models\SalesAgentProfile $agentProfile = null,
    ): void {
        $settings = $this->settings();
        $company = Setting::getValue('brand.trade_name', config('app.name', 'Remitova'));
        $supportEmail = \App\Support\BrandingConfig::site()['email_support'];
        $supportWa = Setting::getValue('general.whatsapp', '+254710496209');
        $loginUrl = url('/login?welcome='.urlencode((string) $creation->tracking_token));
        $expiryLabel = $creation->expires_at ? $creation->expires_at->format('d M Y') : now()->addDays(30)->format('d M Y');
        $agentProfile = $agentProfile ?? $user->salesAgentProfile;

        $agentExtras = '';
        if ($agentProfile) {
            $couponCode = $agentProfile->coupon?->code ?? $agentProfile->referral_code;
            $refUrl = $agentProfile->referralUrl();
            $agentExtras = '<div style="background:#ecfdf5;border:1px solid #86efac;border-radius:10px;padding:14px;margin:14px 0;">'
                .'<p style="margin:4px 0;font-weight:bold;color:#166534;">Remitova Services Referral Kit</p>'
                .'<p style="margin:4px 0;"><strong>Partner Code:</strong> '.e($agentProfile->agent_code).'</p>'
                .'<p style="margin:4px 0;"><strong>Referral Link:</strong> <a href="'.e($refUrl).'">'.e($refUrl).'</a></p>'
                .'<p style="margin:4px 0;"><strong>Referral Discount Code:</strong> <code>'.e($couponCode).'</code></p>'
                .'</div>';
        }

        $vars = [
            '{name}' => e($user->name),
            '{email}' => e($user->email),
            '{password}' => e($plainPassword),
            '{user_type}' => e(Str::title(str_replace('_', ' ', (string) $creation->user_type))),
            '{login_url}' => e($loginUrl),
            '{expiry_date}' => e($expiryLabel),
            '{company_name}' => e($company),
            '{site_name}' => e($company),
            '{support_email}' => e($supportEmail),
            '{support_whatsapp}' => e($supportWa),
            '{agent_extras}' => $agentExtras,
        ];

        $subject = strtr($settings->welcome_email_subject ?: 'Welcome to {company_name}', [
            '{company_name}' => $company,
            '{site_name}' => $company,
            '{name}' => $user->name,
            '{user_type}' => Str::title(str_replace('_', ' ', (string) $creation->user_type)),
        ]);

        $rawBody = ($creation->locale === 'sw' && ! empty($settings->welcome_email_template_sw))
            ? $settings->welcome_email_template_sw
            : ($settings->welcome_email_template ?: AdminUserCreationSetting::defaultEnglishTemplate());

        $pixelUrl = rtrim(\App\Support\SiteUrl::baseUrl(), '/').'/track/welcome/'.urlencode((string) $creation->tracking_token).'.gif';
        $innerHtml = strtr($rawBody, $vars);

        $updates = [];
        if ($sendEmail && ! empty($user->email)) {
            try {
                Mail::send('emails.raw-html-wrapper', [
                    'title' => $subject,
                    'banner' => 'Welcome — Account Credentials',
                    'htmlBody' => $innerHtml,
                    'trackingPixelUrl' => $pixelUrl,
                    'recipientEmail' => $user->email,
                    'user' => $user,
                ], function ($msg) use ($user, $subject) {
                    $msg->to($user->email, $user->name)->subject($subject);
                });
                $updates['welcome_email_sent_at'] = now();
            } catch (\Throwable $e) {
                Log::warning('AdminUserCreation welcome email failed', ['email' => $user->email, 'error' => $e->getMessage()]);
            }
        }

        if (($sendSms || $sendWhatsapp) && ! empty($user->phone)) {
            try {
                $this->triggers->fire('admin_user_welcome', $user, [
                    'name' => $user->name,
                    'email' => $user->email,
                    'password' => $plainPassword,
                    'user_type' => Str::title(str_replace('_', ' ', (string) $creation->user_type)),
                    'expiry_date' => $expiryLabel,
                    'url' => $loginUrl,
                ], overrideEmail: '', overridePhone: $user->phone);

                if ($sendSms) {
                    $updates['welcome_sms_sent_at'] = now();
                }
                if ($sendWhatsapp) {
                    $updates['welcome_whatsapp_sent_at'] = now();
                }
            } catch (\Throwable $e) {
                Log::warning('AdminUserCreation SMS/WhatsApp trigger failed', ['email' => $user->email, 'error' => $e->getMessage()]);
            }
        }

        if ($updates !== []) {
            $creation->forceFill($updates)->save();
        }
    }

    /**
     * Parse pasted email list or CSV rows into normalized candidates with validation status.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseBulkRows(string $rawText, string $defaultUserType = 'individual-client', ?string $defaultCounty = null): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawText)) ?: [];
        $seen = [];
        $rows = [];
        $existingEmails = [];

        $candidateEmails = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = str_getcsv($line);
            $first = strtolower(trim((string) ($parts[0] ?? '')));
            if (filter_var($first, FILTER_VALIDATE_EMAIL)) {
                $candidateEmails[] = $first;
            }
        }

        if ($candidateEmails !== []) {
            // Trashed (soft-deleted) accounts are purged on create, so they must NOT be reported
            // as "Already exists in system" — otherwise admins can never re-invite them.
            $existingEmails = User::whereIn('email', array_unique($candidateEmails))
                ->pluck('email')
                ->map(fn ($e) => strtolower((string) $e))
                ->flip()
                ->all();
        }

        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line);
            $email = strtolower(trim((string) ($cols[0] ?? '')));

            // Skip header line
            if ($idx === 0 && in_array($email, ['email', 'email_address', 'e-mail'], true)) {
                continue;
            }

            $userType = trim((string) ($cols[1] ?? '')) ?: $defaultUserType;
            $fullName = trim((string) ($cols[2] ?? ''));
            $phone = trim((string) ($cols[3] ?? ''));
            $county = trim((string) ($cols[4] ?? '')) ?: ($defaultCounty ?: (string) config('kenya.default_county', 'Nairobi'));

            $error = null;
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Invalid email format';
            } elseif (isset($seen[$email])) {
                $error = 'Duplicate in batch';
            } elseif (isset($existingEmails[$email])) {
                $error = 'Already exists in system';
            } elseif (mb_strlen($email) > 160) {
                $error = 'Email exceeds 160 characters';
            } elseif (mb_strlen($fullName) > 120) {
                $error = 'Full name exceeds 120 characters';
            } elseif (mb_strlen($phone) > 40) {
                $error = 'Phone exceeds 40 characters';
            } elseif (mb_strlen($county) > 80) {
                $error = 'County exceeds 80 characters';
            } elseif (mb_strlen($userType) > 48) {
                $error = 'User type exceeds 48 characters';
            }
            $seen[$email] = true;

            $rows[] = [
                'email' => $email,
                'user_type' => $userType,
                'full_name' => $fullName,
                'phone' => $phone,
                'county' => $county,
                'valid' => $error === null,
                'error' => $error,
            ];
        }

        return $rows;
    }

    /**
     * Reset temporary password and resend welcome message.
     */
    public function regenerateAndResend(AdminUserCreation $creation): string
    {
        $user = $creation->user;
        if (! $user) {
            throw new \RuntimeException('Associated user account no longer exists.');
        }

        $newPassword = $this->generateStrongPassword();
        $user->forceFill([
            'password' => Hash::make($newPassword),
            'must_change_password' => true,
            'status' => 'active',
        ])->save();

        $creation->forceFill([
            'temporary_password_encrypted' => Crypt::encryptString($newPassword),
            'status' => 'pending',
            'expires_at' => now()->addDays(max(1, (int) ($this->settings()->default_account_expiry_days ?: 30))),
        ])->save();

        $this->dispatchWelcomeNotifications($creation, $user, $newPassword, true, false, false);

        return $newPassword;
    }

    /**
     * Expire pending admin-created accounts whose login window elapsed without first sign-in.
     */
    public function expirePendingAccounts(): int
    {
        if (! Schema::hasTable('admin_user_creations')) {
            return 0;
        }

        return AdminUserCreation::query()
            ->where('status', 'pending')
            ->whereNull('first_login_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function normalizeRole(string $slug): string
    {
        return match (strtolower($slug)) {
            'buyer', 'individual', 'individual-client', 'user' => 'user',
            'dealer', 'business-client', 'organization' => 'organization',
            'agent', 'implementation-partner', 'broker' => 'agent',
            'sales_agent', 'sales-agent', 'services-referral-partner', 'affiliate' => 'sales_agent',
            'mechanic', 'technology-specialist', 'technical-specialist', 'inspector' => 'technical_specialist',
            'consultant', 'it-consultant' => 'consultant',
            'valuer', 'technology-assessor' => 'technology_assessor',
            'insurance_agent', 'solutions-partner', 'insurance' => 'solutions_partner',
            'support', 'staff' => 'support',
            'moderator' => 'moderator',
            'analyst' => 'analyst',
            'admin', 'administrator' => 'admin',
            default => 'user',
        };
    }
}
