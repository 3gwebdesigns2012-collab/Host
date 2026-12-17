<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiScope extends Model
{
    protected $fillable = [
        'scope',
        'group_name',
        'label',
        'description',
        'risk_level',
        'default_rate_limit',
        'is_active',
        'requires_admin_approval',
    ];

    protected $casts = [
        'default_rate_limit' => 'integer',
        'is_active' => 'boolean',
        'requires_admin_approval' => 'boolean',
    ];
}
