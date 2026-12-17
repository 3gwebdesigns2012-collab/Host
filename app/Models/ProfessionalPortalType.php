<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfessionalPortalType extends Model
{
    protected $fillable = [
        'slug', 'name', 'icon', 'tagline', 'description',
        'commission_percent', 'requires_kyc',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'commission_percent' => 'decimal:2',
        'requires_kyc' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function profiles(): HasMany
    {
        return $this->hasMany(ProfessionalProfile::class, 'portal_type_id');
    }

}
