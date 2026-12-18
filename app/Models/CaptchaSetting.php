<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaptchaSetting extends Model
{
    protected $fillable = [
        'form_key', 'label', 'method', 'min_submit_seconds', 'v3_score_threshold', 'is_enabled',
    ];

    protected $casts = [
        'min_submit_seconds' => 'integer',
        'v3_score_threshold' => 'decimal:2',
        'is_enabled' => 'boolean',
    ];
}
