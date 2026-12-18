<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesAgentPayout extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'agent_id', 'batch_id', 'gross_amount', 'wht_amount', 'fee_amount', 'gateway_fee',
        'amount', 'currency', 'method', 'payout_network', 'recipient_type',
        'gateway', 'destination', 'reference', 'gateway_reference', 'network_receipt',
        'idempotency_key', 'status', 'auto_disbursed', 'failure_reason', 'admin_id',
        'notes', 'provider_payload_json', 'paid_at', 'wallet_refunded_at',
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'wht_amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'gateway_fee' => 'decimal:2',
        'amount' => 'decimal:2',
        'auto_disbursed' => 'boolean',
        'provider_payload_json' => 'array',
        'paid_at' => 'datetime',
        'wallet_refunded_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(SalesAgentEarning::class, 'payout_id');
    }
}
