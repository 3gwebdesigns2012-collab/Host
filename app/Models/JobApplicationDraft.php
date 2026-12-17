<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplicationDraft extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_posting_id', 'user_id', 'draft_token',
        'applicant_email', 'applicant_name', 'current_step',
        'payload_json', 'resume_path', 'resume_parsed_json',
        'abandoned_at_fee_step', 'recovery_emails_sent',
        'last_reminded_at', 'completed_at', 'expires_at',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'resume_parsed_json' => 'array',
        'abandoned_at_fee_step' => 'boolean',
        'last_reminded_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }
}
