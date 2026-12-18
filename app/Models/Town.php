<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Town extends Model
{
    protected $fillable = [
        'county_id',
        'name',
        'slug',
        'latitude',
        'longitude',
        'is_major_town',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'is_major_town' => 'boolean',
    ];

    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

}
