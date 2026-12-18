<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JourneyTemplate extends Model
{
    protected $fillable = [
        'slug', 'name', 'audience', 'entry_trigger', 'supported_triggers_json',
        'steps_json', 'goal_metric', 'is_active', 'enrolled_count', 'converted_count',
    ];

    protected function casts(): array
    {
        return [
            'supported_triggers_json' => 'array',
            'steps_json' => 'array',
            'is_active' => 'boolean',
            'enrolled_count' => 'integer',
            'converted_count' => 'integer',
        ];
    }
}
