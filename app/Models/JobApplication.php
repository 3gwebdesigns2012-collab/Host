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
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'application_code', 'job_posting_id', 'user_id',
        'applicant_name', 'applicant_email', 'applicant_phone', 'applicant_county', 'applicant_country',
        'resume_path', 'cover_letter', 'referred_by_agent_id', 'referral_code_used',
        'status', 'interview_at', 'interview_link', 'interview_location', 'interview_feedback_json',
        'offer_salary_kes', 'offer_letter_html', 'offer_signed_at', 'offer_signature_data',
        'employee_id_code', 'rejection_reason', 'notes', 'applied_at',
        'application_fee_paid', 'application_fee_amount', 'application_fee_currency',
        'application_fee_transaction_id', 'application_fee_paid_at',
        'application_fee_gateway', 'application_fee_gateway_reference', 'application_fee_invoice_no',
        'fee_waiver_code', 'fee_discount_amount', 'fee_acknowledged_at', 'fee_refunded_at', 'fee_dispute_status',
        'screening_answers_json', 'auto_created_user_id',
        'resume_raw_text', 'resume_parsed_json', 'resume_parse_confidence',
        'ai_sort_score', 'ai_sort_summary', 'ai_sort_recommendation', 'ai_sort_feedback', 'ai_sort_processed_at',
        'timeline_json', 'archived_at', 'withdrawn_at',
    ];

    protected $casts = [
        'interview_at' => 'datetime',
        'applied_at' => 'datetime',
        'offer_salary_kes' => 'decimal:2',
        'application_fee_paid' => 'boolean',
        'application_fee_amount' => 'decimal:2',
        'fee_discount_amount' => 'decimal:2',
        'application_fee_paid_at' => 'datetime',
        'fee_acknowledged_at' => 'datetime',
        'fee_refunded_at' => 'datetime',
        'ai_sort_processed_at' => 'datetime',
        'offer_signed_at' => 'datetime',
        'archived_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'screening_answers_json' => 'array',
        'resume_parsed_json' => 'array',
        'interview_feedback_json' => 'array',
        'timeline_json' => 'array',
        'ai_sort_score' => 'integer',
        'resume_parse_confidence' => 'integer',
    ];

    public function autoCreatedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auto_created_user_id');
    }

    public function feeTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'application_fee_transaction_id');
    }

    public function appendTimeline(string $event, string $detail = '', ?string $actor = null): void
    {
        $items = is_array($this->timeline_json) ? $this->timeline_json : [];
        $items[] = [
            'at' => now()->toIso8601String(),
            'event' => $event,
            'detail' => $detail,
            'actor' => $actor ?? (auth()->user()?->name ?: 'System'),
        ];
        $this->update(['timeline_json' => $items]);
    }

    public function aiScoreBadgeClass(): string
    {
        $score = $this->ai_sort_score;
        if ($score === null) {
            return 'bg-slate-100 text-slate-600';
        }
        if ($score >= 70) {
            return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
        }
        if ($score >= 40) {
            return 'bg-amber-100 text-amber-800 border border-amber-200';
        }

        return 'bg-red-100 text-red-800 border border-red-200';
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function referringAgent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'referred_by_agent_id');
    }

    public function timelineNotes(): HasMany
    {
        return $this->hasMany(JobApplicationNote::class, 'application_id')->latest();
    }
}
