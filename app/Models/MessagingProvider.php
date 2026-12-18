<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class MessagingProvider extends Model
{
    protected $fillable = [
        'tenant_id', 'channel', 'slug', 'name', 'region_focus', 'api_base_url', 'auth_type',
        'api_key_encrypted', 'api_secret_encrypted', 'account_sid', 'sender_id',
        'webhook_secret_encrypted', 'balance_endpoint', 'extra_config_json',
        'is_active', 'priority', 'credit_balance', 'cost_per_message', 'balance_currency',
        'min_balance_threshold', 'supports_international', 'supported_countries_json',
        'excluded_countries_json', 'supported_telcos_json', 'supports_templates',
        'supports_media', 'supports_otp', 'sent_count', 'failed_count',
        'consecutive_failures', 'last_balance_check_at', 'last_used_at', 'last_error',
    ];

    protected $hidden = ['api_key_encrypted', 'api_secret_encrypted', 'webhook_secret_encrypted'];

    protected $casts = [
        'extra_config_json' => 'array',
        'supported_countries_json' => 'array',
        'excluded_countries_json' => 'array',
        'supported_telcos_json' => 'array',
        'is_active' => 'boolean',
        'supports_international' => 'boolean',
        'supports_templates' => 'boolean',
        'supports_media' => 'boolean',
        'supports_otp' => 'boolean',
        'credit_balance' => 'decimal:4',
        'cost_per_message' => 'decimal:4',
        'min_balance_threshold' => 'decimal:4',
        'last_balance_check_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function setPlainApiKey(?string $value): void
    {
        $v = trim((string) $value);
        if ($v !== '') {
            $this->api_key_encrypted = Crypt::encryptString($v);
        }
    }

    public function plainApiKey(): string
    {
        if (empty($this->api_key_encrypted)) {
            return '';
        }
        try {
            return Crypt::decryptString((string) $this->api_key_encrypted);
        } catch (Throwable) {
            return '';
        }
    }

    public function setPlainApiSecret(?string $value): void
    {
        $v = trim((string) $value);
        if ($v !== '') {
            $this->api_secret_encrypted = Crypt::encryptString($v);
        }
    }

    public function plainApiSecret(): string
    {
        if (empty($this->api_secret_encrypted)) {
            return '';
        }
        try {
            return Crypt::decryptString((string) $this->api_secret_encrypted);
        } catch (Throwable) {
            return '';
        }
    }

    public function hasSufficientBalance(): bool
    {
        $needed = max((float) $this->cost_per_message, (float) $this->min_balance_threshold);

        return (float) $this->credit_balance >= $needed && (float) $this->credit_balance > 0;
    }

    public function hasUsableBalance(): bool
    {
        return $this->hasSufficientBalance();
    }

    public function maskedApiKey(): string
    {
        $plain = $this->plainApiKey();
        if ($plain === '') {
            return 'not set';
        }
        $len = strlen($plain);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($plain, 0, 3).'***'.substr($plain, -3);
    }

    public function supportsCountry(string $isoCode, string $homeCountry = 'KE'): bool
    {
        $iso = strtoupper($isoCode);
        $excluded = array_map('strtoupper', (array) ($this->excluded_countries_json ?? []));
        if (in_array($iso, $excluded, true)) {
            return false;
        }
        if ($iso !== strtoupper($homeCountry) && ! $this->supports_international) {
            $supported = array_map('strtoupper', (array) ($this->supported_countries_json ?? []));

            return in_array($iso, $supported, true);
        }
        $supported = array_map('strtoupper', (array) ($this->supported_countries_json ?? ['*']));
        if ($supported === [] || in_array('*', $supported, true)) {
            return true;
        }

        return in_array($iso, $supported, true);
    }

    public function supportsTelco(string $telco): bool
    {
        $t = strtolower(trim($telco));
        if ($t === '' || $t === 'unknown') {
            return true;
        }
        $list = array_map('strtolower', (array) ($this->supported_telcos_json ?? ['*']));
        if ($list === [] || in_array('*', $list, true)) {
            return true;
        }

        return in_array($t, $list, true);
    }
}
