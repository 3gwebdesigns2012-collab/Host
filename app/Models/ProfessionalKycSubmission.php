<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfessionalKycSubmission extends Model
{
    protected $fillable = [
        'profile_id', 'requirement_code', 'file_path', 'original_name', 'status', 'reviewer_note',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProfessionalProfile::class, 'profile_id');
    }
}
