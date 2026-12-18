<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfessionalKycRequirement extends Model
{
    protected $fillable = [
        'code', 'portal_type_slug', 'title', 'description',
        'is_required', 'accepted_mimes', 'max_size_kb', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'max_size_kb' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
