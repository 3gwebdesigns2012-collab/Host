<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    protected $fillable = [
        'slug', 'name', 'trigger_event', 'conditions_json', 'actions_json',
        'agent_slug', 'priority', 'is_active', 'executions_count', 'last_executed_at',
    ];

    protected function casts(): array
    {
        return [
            'conditions_json' => 'array',
            'actions_json' => 'array',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'executions_count' => 'integer',
            'last_executed_at' => 'datetime',
        ];
    }
}
