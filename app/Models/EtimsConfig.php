<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EtimsConfig extends Model
{
    protected $fillable = [
        'owner_type', 'user_id', 'is_enabled', 'environment', 'kra_pin',
        'taxpayer_name', 'branch_id', 'device_serial', 'cmc_key_encrypted',
        'api_base_url', 'vat_registered', 'default_tax_code', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'vat_registered' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(EtimsInvoice::class, 'etims_config_id');
    }

    public function hasCmcKey(): bool
    {
        return ! empty($this->cmc_key_encrypted);
    }
}
