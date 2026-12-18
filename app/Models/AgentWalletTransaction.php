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

class AgentWalletTransaction extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'wallet_id', 'agent_id', 'type', 'amount',
        'balance_before', 'balance_after', 'reference_type',
        'reference_id', 'description', 'status', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(AgentWallet::class, 'wallet_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }
}
