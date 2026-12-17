<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfessionalPointLog extends Model
{
    protected $fillable = ['profile_id', 'points_delta', 'reason', 'awarded_by'];

    protected $casts = ['points_delta' => 'integer'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProfessionalProfile::class, 'profile_id');
    }
}
