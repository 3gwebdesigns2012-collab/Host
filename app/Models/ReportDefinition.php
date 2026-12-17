<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportDefinition extends Model
{
    protected $fillable = [
        'slug', 'name', 'module', 'schedule', 'format',
        'description', 'metrics_json', 'filters_json',
        'is_active', 'last_run_at', 'run_count',
    ];

    protected function casts(): array
    {
        return [
            'metrics_json' => 'array',
            'filters_json' => 'array',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'run_count' => 'integer',
        ];
    }
}
