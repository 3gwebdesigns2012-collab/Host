<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantComplianceProfile extends Model
{
    protected $fillable = [
        'tenant_id', 'primary_law_code', 'primary_law_name', 'regulator_name',
        'gdpr_enabled', 'ccpa_enabled', 'dsar_sla_days', 'breach_notify_hours',
        'data_retention_days', 'minimum_user_age', 'dpo_name', 'dpo_email',
        'cookie_consent_required', 'ai_training_opt_out_default', 'subprocessors_json',
    ];

    protected $casts = [
        'gdpr_enabled' => 'boolean',
        'ccpa_enabled' => 'boolean',
        'cookie_consent_required' => 'boolean',
        'ai_training_opt_out_default' => 'boolean',
        'subprocessors_json' => 'array',
    ];
}
