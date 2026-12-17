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

class AgentWallet extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'agent_id', 'user_id', 'balance', 'currency',
        'lifetime_credited', 'lifetime_withdrawn', 'status', 'status_reason',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'lifetime_credited' => 'decimal:2',
        'lifetime_withdrawn' => 'decimal:2',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(AgentWalletTransaction::class, 'wallet_id')->latest('id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
