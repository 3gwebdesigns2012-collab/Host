<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentRequirementRule extends Model
{
    protected $fillable = [
        'scope', 'document_key', 'label', 'description',
        'is_required', 'is_active', 'max_size_mb', 'allowed_formats',
        'retention_years', 'sort_order',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'is_active' => 'boolean',
    ];
}
