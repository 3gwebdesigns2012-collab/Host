<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'description',
        'discount_type',
        'discount_value',
        'applicable_to',
        'min_amount_kes',
        'max_discount_kes',
        'max_uses',
        'per_user_limit',
        'used_count',
        'starts_at',
        'expires_at',
        'is_active',
        'agent_id',
        'created_by',
        'is_stackable',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'min_amount_kes' => 'decimal:2',
        'max_discount_kes' => 'decimal:2',
        'max_uses' => 'integer',
        'per_user_limit' => 'integer',
        'used_count' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'is_stackable' => 'boolean',
    ];

    public function agent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
