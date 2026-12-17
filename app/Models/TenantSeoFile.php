<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSeoFile extends Model
{
    protected $fillable = [
        'tenant_id', 'file_type', 'content', 'is_custom', 'history_json', 'updated_by',
    ];

    protected $casts = [
        'is_custom' => 'boolean',
        'history_json' => 'array',
    ];
}
