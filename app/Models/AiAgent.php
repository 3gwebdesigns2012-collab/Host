<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAgent extends Model
{
    protected $fillable = [
        'slug', 'name', 'department', 'provider_slug', 'model_override',
        'trigger_mode', 'description', 'system_prompt',
        'is_active', 'runs_count', 'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'runs_count' => 'integer',
            'last_run_at' => 'datetime',
        ];
    }
}
