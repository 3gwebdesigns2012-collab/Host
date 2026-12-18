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

class Transaction extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'gateway',
        'purpose',
        'fee_type',
        'amount',
        'fee_amount',
        'refunded_amount',
        'currency',
        'reference',
        'idempotency_key',
        'gateway_reference',
        'status',
        'payer_phone',
        'payer_email',
        'payer_name',
        'retry_count',
        'is_test',
        'is_manual',
        'verification_code',
        'etims_invoice_no',
        'metadata_json',
        'fee_context_json',
        'webhook_payload_json',
        'paid_at',
        'refunded_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'retry_count' => 'integer',
        'is_test' => 'boolean',
        'is_manual' => 'boolean',
        'metadata_json' => 'array',
        'fee_context_json' => 'array',
        'webhook_payload_json' => 'array',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'success';
    }
}
