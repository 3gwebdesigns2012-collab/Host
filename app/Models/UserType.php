<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserType extends Model
{
    protected $fillable = [
        'name', 'slug', 'role', 'description',
        'requires_kyc', 'has_public_profile', 'requires_verification_to_post',
        'can_earn_commission', 'has_coupon', 'default_package_slug',
        'redirect_after_login', 'withholding_tax_percent', 'inquiry_rate_limit_daily',
        'icon', 'color', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'requires_kyc' => 'boolean',
        'has_public_profile' => 'boolean',
        'requires_verification_to_post' => 'boolean',
        'can_earn_commission' => 'boolean',
        'has_coupon' => 'boolean',
        'withholding_tax_percent' => 'decimal:2',
        'inquiry_rate_limit_daily' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
