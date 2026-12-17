<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_application_settings')) {
            DB::table('job_application_settings')->update([
                'fee_required' => false,
                'application_fee_amount' => 0,
                'fee_min_amount' => 0,
                'fee_max_amount' => 0,
                'fee_acknowledgment_required' => false,
                'fee_refundable_for_applications' => false,
                'gateway_fee_passed_to_applicant' => false,
                'gateway_fee_percent' => 0,
                'vat_percent' => 0,
                'fee_collected_at_step' => 0,
                'fee_cap_days' => 0,
                'prevent_duplicate_fee' => false,
                'waive_for_internal_referrals' => false,
                'fee_payment_gateways_json' => null,
                'fee_description_html' => '<p>Remitova never charges candidates to apply for employment.</p>',
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('job_fee_waiver_codes')) {
            DB::table('job_fee_waiver_codes')->update(['is_active' => false]);
        }

        if (Schema::hasTable('job_postings') && Schema::hasColumn('job_postings', 'application_fee_override')) {
            DB::table('job_postings')->whereNotNull('application_fee_override')->update([
                'application_fee_override' => null,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Deliberately do not restore applicant charges or per-job fee overrides.
    }
};
