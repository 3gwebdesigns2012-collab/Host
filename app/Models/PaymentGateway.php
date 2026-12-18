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

class PaymentGateway extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'provider',
        'environment',
        'is_active',
        'is_default',
        'credentials_json',
        'supported_currencies',
        'min_amount',
        'max_amount',
        'fee_percent',
        'fee_fixed_kes',
        'sort_order',
        'icon_path',
        'docs_url',
        'description',
        'last_success_at',
        'last_error_at',
        'last_error_message',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'supported_currencies' => 'array',
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'fee_percent' => 'decimal:3',
        'fee_fixed_kes' => 'decimal:2',
        'sort_order' => 'integer',
        'last_success_at' => 'datetime',
        'last_error_at' => 'datetime',
    ];

    protected $hidden = [
        'credentials_json',
    ];

    /**
     * Decrypt credentials_json safely into an associative array.
     *
     * @return array<string, mixed>
     */
    public function getDecryptedCredentials(): array
    {
        $raw = (string) ($this->attributes['credentials_json'] ?? '');
        if ($raw === '') {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($raw), true);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            $plain = json_decode($raw, true);

            return is_array($plain) ? $plain : [];
        }
    }

    /**
     * Encrypt and store gateway credentials.
     *
     * @param  array<string, mixed>  $creds
     */
    public function setEncryptedCredentials(array $creds): void
    {
        $this->attributes['credentials_json'] = Crypt::encryptString(json_encode($creds) ?: '{}');
    }

    public function credential(string $key, string $default = ''): string
    {
        $creds = $this->getDecryptedCredentials();

        return (string) ($creds[$key] ?? $default);
    }

    public function calculateFee(float $amount): float
    {
        return round(($amount * ((float) $this->fee_percent / 100)) + (float) $this->fee_fixed_kes, 2);
    }

    public function supportsCurrency(string $currency): bool
    {
        $supported = array_map('strtoupper', (array) ($this->supported_currencies ?? ['KES']));

        return in_array(strtoupper($currency), $supported, true);
    }
}
