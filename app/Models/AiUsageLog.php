<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsageLog extends Model
{
    protected $fillable = [
        'provider_id', 'provider_slug', 'user_id', 'task', 'detected_language',
        'prompt_tokens', 'completion_tokens', 'estimated_cost_usd',
        'latency_ms', 'used_fallback', 'status',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'estimated_cost_usd' => 'decimal:6',
        'latency_ms' => 'integer',
        'used_fallback' => 'boolean',
    ];
}
