<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiThreshold extends Model
{
    protected $fillable = [
        'metric_key', 'label', 'unit', 'comparison',
        'target_value', 'warning_value', 'critical_value', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'target_value' => 'float',
            'warning_value' => 'float',
            'critical_value' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
