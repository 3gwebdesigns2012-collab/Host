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

class JobPosting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'title', 'slug', 'department', 'location', 'work_mode',
        'employment_type', 'target_user_type', 'description',
        'requirements', 'responsibilities',
        'salary_range_min', 'salary_range_max', 'is_salary_visible',
        'auto_create_account', 'application_fee_override', 'experience_level',
        'screening_questions_json', 'ai_sort_prompt_override', 'parse_resume_enabled',
        'deadline', 'is_active', 'is_featured',
        'posted_by', 'views_count', 'applications_count',
    ];

    protected $casts = [
        'salary_range_min' => 'decimal:2',
        'salary_range_max' => 'decimal:2',
        'application_fee_override' => 'decimal:2',
        'screening_questions_json' => 'array',
        'parse_resume_enabled' => 'boolean',
        'is_salary_visible' => 'boolean',
        'auto_create_account' => 'boolean',
        'deadline' => 'date',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'views_count' => 'integer',
        'applications_count' => 'integer',
    ];

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'job_posting_id');
    }

    public function getEmploymentTypeLabelAttribute(): string
    {
        return match ($this->employment_type) {
            'full_time' => 'Full-Time',
            'part_time' => 'Part-Time',
            'contract' => 'Contract',
            'commission' => 'Commission-Based',
            'internship' => 'Internship',
            default => ucfirst(str_replace('_', ' ', (string) $this->employment_type)),
        };
    }

    public function getSchemaEmploymentTypeAttribute(): string
    {
        return match ($this->employment_type) {
            'full_time' => 'FULL_TIME',
            'part_time' => 'PART_TIME',
            'contract', 'commission' => 'CONTRACTOR',
            'internship' => 'INTERN',
            default => 'OTHER',
        };
    }

    public function getSalaryDisplayAttribute(): string
    {
        if (! $this->is_salary_visible) {
            return 'Competitive';
        }
        if ($this->salary_range_min && $this->salary_range_max) {
            $suffix = $this->employment_type === 'commission' ? '/mo est. commission' : '/month';

            return 'KES '.number_format((float) $this->salary_range_min).' – '.number_format((float) $this->salary_range_max).$suffix;
        }
        if ($this->salary_range_min) {
            return 'From KES '.number_format((float) $this->salary_range_min).'/month';
        }

        return 'Commission + Performance Bonuses';
    }

    public function isExpired(): bool
    {
        return $this->deadline !== null && $this->deadline->isPast();
    }
}
