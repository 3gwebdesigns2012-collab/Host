<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponRedemption extends Model
{
    protected $fillable = [
        'coupon_id',
        'user_id',
        'transaction_id',
        'transaction_reference',
        'package_type',
        'package_slug',
        'original_amount_kes',
        'discount_amount_kes',
        'final_amount_kes',
    ];

    protected $casts = [
        'original_amount_kes' => 'decimal:2',
        'discount_amount_kes' => 'decimal:2',
        'final_amount_kes' => 'decimal:2',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
