<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WafCustomRule extends Model
{
    protected $fillable = [
        'tenant_id', 'code', 'name', 'category', 'target_field',
        'pattern', 'action', 'severity', 'is_active', 'hits_count', 'last_hit_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_hit_at' => 'datetime',
    ];
}
