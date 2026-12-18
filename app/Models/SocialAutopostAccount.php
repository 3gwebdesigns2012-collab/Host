<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\SocialPlatformCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SocialAutopostAccount extends Model
{
    use BelongsToTenant;

    protected $table = 'social_autopost_accounts';

    protected $fillable = [
        'tenant_id',
        'platform',
        'label',
        'connection_mode',
        'is_enabled',
        'auto_post_new_blogs',
        'max_posts_per_day',
        'max_posts_per_run',
        'min_interval_minutes',
        'include_image',
        'caption_template',
        'extra_hashtags',
        'categories_filter',
        'public_config',
        'credentials_encrypted',
        'oauth_expires_at',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
        'last_posted_at',
        'posts_sent_today',
        'posts_sent_today_date',
        'total_posts_sent',
        'consecutive_failures',
        'last_error',
    ];

    protected $hidden = ['credentials_encrypted'];

    protected $casts = [
        'tenant_id' => 'integer',
        'is_enabled' => 'boolean',
        'auto_post_new_blogs' => 'boolean',
        'max_posts_per_day' => 'integer',
        'max_posts_per_run' => 'integer',
        'min_interval_minutes' => 'integer',
        'include_image' => 'boolean',
        'categories_filter' => 'array',
        'public_config' => 'array',
        'oauth_expires_at' => 'datetime',
        'last_tested_at' => 'datetime',
        'last_posted_at' => 'datetime',
        'posts_sent_today' => 'integer',
        'posts_sent_today_date' => 'date',
        'total_posts_sent' => 'integer',
        'consecutive_failures' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(static function (self $account): void {
            try {
                SocialAutopostLog::query()
                    ->withoutGlobalScope(\App\Models\Scopes\TenantScope::class)
                    ->where('account_id', $account->id)
                    ->delete();
            } catch (Throwable) {
                // Best-effort log cleanup when database lacks foreign-key cascade
            }
        });
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SocialAutopostLog::class, 'account_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function platformMeta(): array
    {
        return SocialPlatformCatalog::get((string) $this->platform) ?? [
            'slug' => (string) $this->platform,
            'name' => ucfirst((string) $this->platform),
            'short_name' => ucfirst((string) $this->platform),
            'icon' => '📣',
            'badge_bg' => 'bg-slate-100 text-slate-800 border-slate-200',
            'accent' => '#334155',
            'group' => 'bridge',
            'difficulty' => '🔌 Custom',
            'recommended_daily' => 10,
            'max_chars' => 2000,
            'default_mode' => 'webhook_bridge',
            'supports_native_api' => false,
            'supports_oauth' => false,
            'supports_webhook_bridge' => true,
            'docs_url' => '',
            'summary' => '',
            'public_fields' => [],
            'secret_fields' => [],
            'easy_steps' => [],
            'rss_tip' => '',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getCredentials(): array
    {
        if (empty($this->credentials_encrypted)) {
            return [];
        }

        try {
            $json = Crypt::decryptString((string) $this->credentials_encrypted);
            $decoded = json_decode($json, true);

            return is_array($decoded) ? array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $decoded) : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function credential(string $key, string $default = ''): string
    {
        return trim((string) ($this->getCredentials()[$key] ?? $default));
    }

    public function publicValue(string $key, string $default = ''): string
    {
        $cfg = is_array($this->public_config) ? $this->public_config : [];

        return trim((string) ($cfg[$key] ?? $default));
    }

    /**
     * Merge non-empty incoming secrets into encrypted storage (blank input preserves saved secret!).
     *
     * @param  array<string, mixed>  $incoming
     * @param  array<int, string>  $clearKeys
     */
    public function mergeCredentials(array $incoming, array $clearKeys = []): void
    {
        $current = $this->getCredentials();

        foreach ($clearKeys as $ck) {
            unset($current[$ck]);
        }

        foreach ($incoming as $k => $v) {
            $clean = trim((string) $v);
            if ($clean !== '') {
                $current[(string) $k] = $clean;
            }
        }

        $this->credentials_encrypted = $current === []
            ? null
            : Crypt::encryptString((string) json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Safe masked summary of stored secret keys for admin UI (never returns raw secrets).
     *
     * @return array<string, string>
     */
    public function maskedCredentials(): array
    {
        $out = [];
        foreach ($this->getCredentials() as $k => $v) {
            $len = strlen($v);
            if ($len <= 0) {
                continue;
            }
            $tail = $len >= 4 ? substr($v, -4) : str_repeat('•', $len);
            $out[$k] = '••••••••'.$tail;
        }

        return $out;
    }

    public function hasAnyCredentials(): bool
    {
        return $this->getCredentials() !== [];
    }

    public function isReadyToDispatch(): bool
    {
        if ($this->connection_mode === 'rss_only') {
            return false;
        }

        $creds = $this->getCredentials();
        if ($this->connection_mode === 'webhook_bridge') {
            return trim((string) ($creds['bridge_webhook_url'] ?? '')) !== '';
        }

        $meta = $this->platformMeta();
        if (empty($meta['supports_native_api'])) {
            return trim((string) ($creds['bridge_webhook_url'] ?? '')) !== '';
        }

        return match ((string) $this->platform) {
            'telegram' => ($creds['bot_token'] ?? '') !== '' && $this->publicValue('chat_id') !== '',
            'discord', 'slack' => ($creds['webhook_url'] ?? '') !== '',
            'bluesky' => $this->publicValue('handle') !== '' && ($creds['app_password'] ?? '') !== '',
            'mastodon' => $this->publicValue('instance_url') !== '' && ($creds['access_token'] ?? '') !== '',
            'devto' => ($creds['api_key'] ?? '') !== '',
            'hashnode' => $this->publicValue('publication_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'wordpress' => $this->publicValue('site_url') !== '' && $this->publicValue('username') !== '' && ($creds['app_password'] ?? '') !== '',
            'ghost' => $this->publicValue('site_url') !== '' && str_contains((string) ($creds['admin_api_key'] ?? ''), ':'),
            'raindrop', 'medium', 'tiktok' => ($creds['access_token'] ?? '') !== '',
            'facebook' => $this->publicValue('page_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'instagram' => $this->publicValue('ig_user_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'threads' => $this->publicValue('threads_user_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'tumblr' => $this->publicValue('blog_identifier') !== '' && (($creds['access_token'] ?? '') !== '' || (($creds['refresh_token'] ?? '') !== '' && $this->publicValue('client_id') !== '')),
            'twitter' => ($creds['access_token'] ?? '') !== '',
            'linkedin' => $this->publicValue('author_urn') !== '' && ($creds['access_token'] ?? '') !== '',
            'pinterest' => $this->publicValue('board_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'reddit' => $this->publicValue('subreddit') !== '' && (($creds['access_token'] ?? '') !== '' || (($creds['refresh_token'] ?? '') !== '' && $this->publicValue('client_id') !== '' && ($creds['client_secret'] ?? '') !== '')),
            'blogger' => $this->publicValue('blog_id') !== '' && (($creds['access_token'] ?? '') !== '' || ($creds['refresh_token'] ?? '') !== ''),
            'whatsapp_channel' => $this->publicValue('phone_number_id') !== '' && $this->publicValue('recipient_phone') !== '' && ($creds['access_token'] ?? '') !== '',
            'vk' => $this->publicValue('owner_id') !== '' && ($creds['access_token'] ?? '') !== '',
            'google_business' => $this->publicValue('location_name') !== '' && (($creds['access_token'] ?? '') !== '' || ($creds['refresh_token'] ?? '') !== ''),
            default => false,
        };
    }

    public function effectiveSentToday(?Carbon $now = null): int
    {
        $today = ($now ?? now())->toDateString();
        $recorded = $this->posts_sent_today_date?->toDateString();

        return $recorded === $today ? (int) $this->posts_sent_today : 0;
    }

    public function remainingDailyQuota(?Carbon $now = null): int
    {
        return max(0, (int) $this->max_posts_per_day - $this->effectiveSentToday($now));
    }

    public function isCoolingDown(?Carbon $now = null): bool
    {
        $mins = max(0, (int) $this->min_interval_minutes);
        if ($mins === 0 || $this->last_posted_at === null) {
            return false;
        }

        return ($now ?? now())->lt($this->last_posted_at->copy()->addMinutes($mins));
    }

    public function acceptsCategory(?string $category): bool
    {
        $filter = is_array($this->categories_filter) ? array_values(array_filter(array_map('trim', $this->categories_filter))) : [];
        if ($filter === []) {
            return true;
        }

        return in_array(strtolower(trim((string) $category)), array_map('strtolower', $filter), true);
    }

    public function recordSuccessfulSend(?Carbon $now = null): void
    {
        $ts = $now ?? now();
        $today = $ts->toDateString();
        $countToday = ($this->posts_sent_today_date?->toDateString() === $today)
            ? ((int) $this->posts_sent_today + 1)
            : 1;

        $this->forceFill([
            'last_posted_at' => $ts,
            'posts_sent_today' => $countToday,
            'posts_sent_today_date' => $today,
            'total_posts_sent' => (int) $this->total_posts_sent + 1,
            'consecutive_failures' => 0,
            'last_error' => null,
        ])->save();
    }

    public function recordFailedSend(string $error): void
    {
        $this->forceFill([
            'consecutive_failures' => (int) $this->consecutive_failures + 1,
            'last_error' => mb_substr($error, 0, 1000),
        ])->save();
    }
}
