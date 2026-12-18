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

class IntegrationClient extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'category',
        'auth_type',
        'region',
        'base_url',
        'docs_url',
        'description',
        'credentials_encrypted',
        'config_json',
        'webhook_url',
        'is_active',
        'is_sandbox',
        'health_status',
        'last_synced_at',
        'sort_order',
    ];

    protected $casts = [
        'config_json' => 'array',
        'is_active' => 'boolean',
        'is_sandbox' => 'boolean',
        'last_synced_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    public function setCredentialsArray(array $credentials): void
    {
        $this->credentials_encrypted = Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR));
    }

    public function hasCredentials(): bool
    {
        return is_string($this->credentials_encrypted) && $this->credentials_encrypted !== '';
    }

    public function getCredentialsArray(): array
    {
        if (! $this->hasCredentials()) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($this->credentials_encrypted), true);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
