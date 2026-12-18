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

class SalesAgentEarning extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'agent_id', 'referral_id', 'type', 'event_key',
        'reference_type', 'reference_id',
        'gross_amount', 'commission_rate', 'commission_amount',
        'wht_amount', 'net_amount', 'status', 'notes',
        'approved_by', 'approved_at', 'paid_at', 'payout_id',
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'wht_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(SalesAgentReferral::class, 'referral_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(SalesAgentPayout::class, 'payout_id');
    }
}
