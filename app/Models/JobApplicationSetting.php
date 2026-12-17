<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class JobApplicationSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'application_fee_amount', 'application_fee_currency',
        'fee_min_amount', 'fee_max_amount', 'fee_required',
        'fee_refundable_for_applications', 'fee_refundable_for_agents',
        'gateway_fee_passed_to_applicant', 'gateway_fee_percent', 'vat_percent',
        'fee_collected_at_step', 'fee_cap_days', 'prevent_duplicate_fee',
        'waive_for_internal_referrals', 'fee_payment_gateways_json',
        'fee_description_html', 'fee_acknowledgment_required',
        'auto_create_account_on_application', 'auto_approve_sales_agent_after_verification',
        'require_otp_on_first_login', 'application_status_default',
        'invoice_prefix', 'invoice_sequence',
        'ai_resume_parsing_enabled', 'ai_resume_model', 'ai_resume_token_limit', 'ai_redact_pii',
        'ai_sort_enabled', 'ai_sort_model', 'ai_sort_prompt',
        'shortlist_threshold_score', 'maybe_threshold_score', 'retention_years',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'application_fee_amount' => 'decimal:2',
        'fee_min_amount' => 'decimal:2',
        'fee_max_amount' => 'decimal:2',
        'gateway_fee_percent' => 'decimal:2',
        'vat_percent' => 'decimal:2',
        'fee_required' => 'boolean',
        'fee_refundable_for_applications' => 'boolean',
        'fee_refundable_for_agents' => 'boolean',
        'gateway_fee_passed_to_applicant' => 'boolean',
        'prevent_duplicate_fee' => 'boolean',
        'waive_for_internal_referrals' => 'boolean',
        'fee_acknowledgment_required' => 'boolean',
        'auto_create_account_on_application' => 'boolean',
        'auto_approve_sales_agent_after_verification' => 'boolean',
        'require_otp_on_first_login' => 'boolean',
        'ai_resume_parsing_enabled' => 'boolean',
        'ai_redact_pii' => 'boolean',
        'ai_sort_enabled' => 'boolean',
        'fee_payment_gateways_json' => 'array',
    ];

    public const DEFAULT_AI_SORT_PROMPT = 'You are an expert HR analyst. Analyze this job application for the role of {job_title} at {company}. Score the candidate 0-100 based on fit. Consider: relevant experience, skills match, education, certifications, and screening answers. Provide a 3-sentence summary and recommendation (shortlist/maybe/reject). Be objective and avoid bias based on gender, age, ethnicity, or religion. Return JSON.';

    public static function forCurrentTenant(bool $createIfMissing = false): ?self
    {
        if (! Schema::hasTable('job_application_settings')) {
            return null;
        }
        $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $row = static::withoutGlobalScopes()->where('tenant_id', $tid)->first();
        if (! $row && $createIfMissing) {
            $t = function_exists('tenant') ? tenant() : null;
            $cur = $t?->default_currency ?: 'KES';
            $row = static::withoutGlobalScopes()->create([
                'tenant_id' => $tid,
                'application_fee_amount' => 0.00,
                'application_fee_currency' => $cur,
                'fee_required' => false,
                'fee_refundable_for_applications' => false,
                'fee_refundable_for_agents' => true,
                'fee_payment_gateways_json' => ['mpesa_stk', 'snapcashpay', 'airtel_money', 'paystack'],
                'fee_description_html' => '<p>Remitova never charges candidates to apply for employment. Recruitment application fees are disabled.</p>',
                'ai_sort_prompt' => self::DEFAULT_AI_SORT_PROMPT,
            ]);
        }

        return $row;
    }

    public function nextInvoiceNumber(): string
    {
        $seq = max(1000, (int) $this->invoice_sequence) + 1;
        $this->update(['invoice_sequence' => $seq]);

        return strtoupper($this->invoice_prefix ?: 'APP').'-'.date('Y').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }
}
