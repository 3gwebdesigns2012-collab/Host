<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class TenantPaymentGateway extends Model
{
    protected $fillable = [
        'tenant_id', 'gateway_slug', 'display_name', 'provider', 'credentials_json',
        'is_active', 'is_default', 'is_test_mode', 'priority', 'fee_percent', 'fee_fixed',
        'supported_currencies_json', 'min_amount', 'max_amount', 'webhook_secret',
        'health_status', 'last_checked_at', 'updated_by',
    ];

    protected $hidden = ['credentials_json', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'is_test_mode' => 'boolean',
            'supported_currencies_json' => 'array',
            'fee_percent' => 'decimal:2',
            'fee_fixed' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'last_checked_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Encrypt and store gateway credentials array safely in MariaDB.
     *
     * @param  array<string, mixed>  $creds
     */
    public function setEncryptedCredentials(array $creds): void
    {
        $clean = array_filter($creds, static fn ($v) => $v !== null && $v !== '');
        $this->credentials_json = $clean === [] ? null : Crypt::encryptString(json_encode($clean));
        $this->health_status = $clean === [] ? 'unconfigured' : 'healthy';
    }

    /**
     * Decrypt stored credentials array.
     *
     * @return array<string, string>
     */
    public function getDecryptedCredentials(): array
    {
        if (empty($this->credentials_json)) {
            return [];
        }
        try {
            $decoded = json_decode(Crypt::decryptString((string) $this->credentials_json), true);

            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Return masked credential preview for safe admin rendering.
     *
     * @return array<string, string>
     */
    public function maskedCredentials(): array
    {
        $out = [];
        foreach ($this->getDecryptedCredentials() as $k => $v) {
            $s = (string) $v;
            $out[$k] = strlen($s) <= 6 ? str_repeat('*', max(4, strlen($s))) : substr($s, 0, 3).'***'.substr($s, -3);
        }

        return $out;
    }

    public function hasCredentials(): bool
    {
        return ! empty($this->credentials_json);
    }
}
