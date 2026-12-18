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

class SalesAgentReferral extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'agent_id', 'referred_user_id', 'referral_code_used',
        'signup_ip', 'signup_device', 'signup_country',
        'utm_source', 'utm_medium', 'utm_campaign', 'landing_page',
        'signup_at', 'first_purchase_at', 'total_spent',
        'status', 'notes', 'tags',
    ];

    protected $casts = [
        'signup_at' => 'datetime',
        'first_purchase_at' => 'datetime',
        'total_spent' => 'decimal:2',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(SalesAgentEarning::class, 'referral_id');
    }
}
