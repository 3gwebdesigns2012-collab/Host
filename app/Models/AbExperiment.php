<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbExperiment extends Model
{
    protected $fillable = [
        'key', 'name', 'variant_a_label', 'variant_b_label', 'traffic_split_b',
        'impressions_a', 'impressions_b', 'conversions_a', 'conversions_b', 'is_active',
    ];

    protected $casts = [
        'traffic_split_b' => 'integer',
        'is_active' => 'boolean',
    ];
}
