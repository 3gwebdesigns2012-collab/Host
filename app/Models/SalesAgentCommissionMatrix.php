<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesAgentCommissionMatrix extends Model
{
    protected $fillable = [
        'event_key', 'label', 'description', 'commission_type',
        'bronze_value', 'silver_value', 'gold_value', 'platinum_value',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'bronze_value' => 'decimal:2',
        'silver_value' => 'decimal:2',
        'gold_value' => 'decimal:2',
        'platinum_value' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function valueForTier(string $tier): float
    {
        return match (strtolower($tier)) {
            'platinum' => (float) $this->platinum_value,
            'gold' => (float) $this->gold_value,
            'silver' => (float) $this->silver_value,
            default => (float) $this->bronze_value,
        };
    }
}
