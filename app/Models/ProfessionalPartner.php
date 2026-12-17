<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfessionalPartner extends Model
{
    protected $fillable = [
        'category', 'name', 'slug', 'county', 'coverage', 'contact_name', 'phone',
        'whatsapp', 'email', 'website', 'license_no', 'commission_rate',
        'starting_fee_kes', 'lead_routing_priority', 'api_available', 'api_endpoint',
        'services_summary', 'rating', 'is_featured', 'is_active',
    ];

    protected $casts = [
        'commission_rate' => 'float',
        'starting_fee_kes' => 'float',
        'api_available' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'rating' => 'float',
    ];
}
