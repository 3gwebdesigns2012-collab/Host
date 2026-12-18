<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImageEnhancementLog extends Model
{
    protected $fillable = [
        'user_id', 'provider_used', 'original_backup_path',
        'enhanced_path', 'operations_json', 'status', 'reverted_at',
    ];

    protected $casts = [
        'operations_json' => 'array',
        'reverted_at' => 'datetime',
    ];
}
