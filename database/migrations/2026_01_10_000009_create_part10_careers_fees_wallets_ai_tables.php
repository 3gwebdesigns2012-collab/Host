<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 10 (Parts 62–69):
 * - Careers Application Fee System (job_application_settings, job_fee_waiver_codes, job_application_drafts)
 * - AI Resume Parsing & Profile Population (job_applications additions)
 * - Sales Agent Verification Gate & Wallet System (agent_wallets, agent_wallet_transactions)
 * - Per-Tenant Payout Cycle & Minimum Withdrawal (agent_payout_settings)
 * - AI Application Sorting & Shortlisting (job_applications scoring columns)
 * - Polite Branded Communication Templates (career_comm_templates — Email / SMS / WhatsApp)
 * - First-Login OTP Gate (users additions)
 * - Extended Transaction fee_type & fee_context_json
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_application_settings')) {
            Schema::create('job_application_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->unique('uq_jas_tenant');
                $table->decimal('application_fee_amount', 12, 2)->default(100.00);
                $table->string('application_fee_currency', 10)->default('KES');
                $table->decimal('fee_min_amount', 12, 2)->default(0.00);
                $table->decimal('fee_max_amount', 12, 2)->default(500000.00);
                $table->boolean('fee_required')->default(true);
                $table->boolean('fee_refundable_for_applications')->default(false);
                $table->boolean('fee_refundable_for_agents')->default(true);
                $table->boolean('gateway_fee_passed_to_applicant')->default(false);
                $table->decimal('gateway_fee_percent', 5, 2)->default(0.00);
                $table->decimal('vat_percent', 5, 2)->default(0.00);
                $table->unsignedTinyInteger('fee_collected_at_step')->default(6);
                $table->unsignedSmallInteger('fee_cap_days')->default(0); // 0 = per application; >0 = charge once per X days
                $table->boolean('prevent_duplicate_fee')->default(true);
                $table->boolean('waive_for_internal_referrals')->default(false);
                $table->json('fee_payment_gateways_json')->nullable();
                $table->longText('fee_description_html')->nullable();
                $table->boolean('fee_acknowledgment_required')->default(true);
                $table->boolean('auto_create_account_on_application')->default(true);
                $table->boolean('auto_approve_sales_agent_after_verification')->default(true);
                $table->boolean('require_otp_on_first_login')->default(true);
                $table->string('application_status_default', 24)->default('pending');
                $table->string('invoice_prefix', 16)->default('APP');
                $table->unsignedInteger('invoice_sequence')->default(1000);
                $table->boolean('ai_resume_parsing_enabled')->default(true);
                $table->string('ai_resume_model', 80)->default('gpt-4o-mini');
                $table->unsignedInteger('ai_resume_token_limit')->default(4000);
                $table->boolean('ai_redact_pii')->default(true);
                $table->boolean('ai_sort_enabled')->default(true);
                $table->string('ai_sort_model', 80)->default('gpt-4o-mini');
                $table->longText('ai_sort_prompt')->nullable();
                $table->unsignedTinyInteger('shortlist_threshold_score')->default(70);
                $table->unsignedTinyInteger('maybe_threshold_score')->default(40);
                $table->unsignedTinyInteger('retention_years')->default(7);
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->timestamps();

                $table->foreign('tenant_id', 'fk_jas_tenant')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('job_fee_waiver_codes')) {
            Schema::create('job_fee_waiver_codes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_jfw_tenant');
                $table->string('code', 40);
                $table->string('label', 120)->nullable();
                $table->string('discount_type', 16)->default('waiver'); // waiver|percent|fixed
                $table->decimal('discount_value', 12, 2)->default(100.00);
                $table->string('category', 32)->default('promo'); // promo|internal_referral|diversity|student|corporate
                $table->unsignedInteger('max_uses')->default(0); // 0 = unlimited
                $table->unsignedInteger('used_count')->default(0);
                $table->timestamp('expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by_admin_id')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'code'], 'uq_jfw_tenant_code');
                $table->foreign('tenant_id', 'fk_jfw_tenant')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('job_application_drafts')) {
            Schema::create('job_application_drafts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_jad_tenant');
                $table->unsignedBigInteger('job_posting_id')->index('idx_jad_job');
                $table->unsignedBigInteger('user_id')->nullable()->index('idx_jad_user');
                $table->string('draft_token', 64)->unique();
                $table->string('applicant_email', 160)->nullable()->index('idx_jad_email');
                $table->string('applicant_name', 120)->nullable();
                $table->unsignedTinyInteger('current_step')->default(1);
                $table->json('payload_json')->nullable();
                $table->string('resume_path', 255)->nullable();
                $table->json('resume_parsed_json')->nullable();
                $table->boolean('abandoned_at_fee_step')->default(false);
                $table->unsignedTinyInteger('recovery_emails_sent')->default(0);
                $table->timestamp('last_reminded_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->foreign('tenant_id', 'fk_jad_tenant')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('agent_wallets')) {
            Schema::create('agent_wallets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_aw_tenant');
                $table->unsignedBigInteger('agent_id')->unique('uq_aw_agent');
                $table->unsignedBigInteger('user_id')->index('idx_aw_user');
                $table->decimal('balance', 14, 2)->default(0.00);
                $table->string('currency', 10)->default('KES');
                $table->decimal('lifetime_credited', 14, 2)->default(0.00);
                $table->decimal('lifetime_withdrawn', 14, 2)->default(0.00);
                $table->string('status', 20)->default('active'); // active|frozen|closed
                $table->string('status_reason', 255)->nullable();
                $table->timestamps();

                $table->foreign('tenant_id', 'fk_aw_tenant')->references('id')->on('tenants')->cascadeOnDelete();
                $table->foreign('agent_id', 'fk_aw_agent')->references('id')->on('sales_agent_profiles')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_aw_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('agent_wallet_transactions')) {
            Schema::create('agent_wallet_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_awt_tenant');
                $table->unsignedBigInteger('wallet_id')->index('idx_awt_wallet');
                $table->unsignedBigInteger('agent_id')->index('idx_awt_agent');
                $table->string('type', 32)->index('idx_awt_type'); // verification_credit|commission|withdrawal|reversal|adjustment|fee_credit|refund|topup|spend
                $table->decimal('amount', 14, 2); // positive for credit, negative for debit
                $table->decimal('balance_before', 14, 2)->default(0.00);
                $table->decimal('balance_after', 14, 2)->default(0.00);
                $table->string('reference_type', 48)->nullable();
                $table->string('reference_id', 80)->nullable();
                $table->string('description', 300);
                $table->string('status', 20)->default('completed')->index('idx_awt_status'); // pending|completed|failed
                $table->string('created_by', 40)->default('system'); // system|admin:<id>|user:<id>
                $table->timestamps();

                $table->foreign('tenant_id', 'fk_awt_tenant')->references('id')->on('tenants')->cascadeOnDelete();
                $table->foreign('wallet_id', 'fk_awt_wallet')->references('id')->on('agent_wallets')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('agent_payout_settings')) {
            Schema::create('agent_payout_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->unique('uq_aps_tenant');
                $table->string('currency', 10)->default('KES');
                $table->boolean('verification_fee_required')->default(true);
                $table->decimal('verification_fee_amount', 12, 2)->default(100.00);
                $table->boolean('verification_fee_credit_to_wallet')->default(true);
                $table->boolean('auto_approve_after_verification')->default(true);
                $table->longText('verification_fee_description_html')->nullable();
                $table->json('verification_gateways_json')->nullable();
                $table->string('payout_cycle', 20)->default('weekly'); // weekly|biweekly|monthly|custom
                $table->unsignedSmallInteger('payout_cycle_custom_days')->nullable();
                $table->unsignedTinyInteger('payout_day_of_week')->default(5); // 0=Sunday..5=Friday..6=Saturday
                $table->unsignedTinyInteger('payout_day_of_month')->default(1);
                $table->string('payout_time', 8)->default('09:00');
                $table->string('payout_timezone', 60)->default('Africa/Nairobi');
                $table->decimal('minimum_withdrawal_amount', 14, 2)->default(1000.00);
                $table->decimal('maximum_withdrawal_amount', 14, 2)->nullable();
                $table->decimal('daily_withdrawal_limit', 14, 2)->nullable();
                $table->decimal('monthly_withdrawal_limit', 14, 2)->nullable();
                $table->unsignedTinyInteger('withdrawal_processing_days')->default(3);
                $table->decimal('withdrawal_fee_amount', 12, 2)->default(0.00);
                $table->decimal('withdrawal_fee_percentage', 5, 2)->default(0.00);
                $table->decimal('min_commission_before_withdrawal', 14, 2)->nullable();
                $table->decimal('withholding_tax_percent', 5, 2)->default(5.00);
                $table->decimal('vat_percent', 5, 2)->default(0.00);
                $table->boolean('require_2fa_for_withdrawal')->default(false);
                $table->boolean('require_kyc_for_withdrawal')->default(true);
                $table->boolean('auto_payout_enabled')->default(false);
                $table->decimal('auto_payout_threshold', 14, 2)->nullable();
                $table->boolean('wallet_spend_enabled')->default(true);
                $table->boolean('wallet_topup_enabled')->default(true);
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->timestamps();

                $table->foreign('tenant_id', 'fk_aps_tenant')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('career_comm_templates')) {
            Schema::create('career_comm_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_cct_tenant');
                $table->string('channel', 16)->index('idx_cct_channel'); // email|sms|whatsapp
                $table->string('template_key', 64);
                $table->string('language_code', 10)->default('en');
                $table->string('name', 140);
                $table->string('category', 40)->default('careers'); // careers|verification|wallet|payout|auth|marketplace
                $table->string('subject', 220)->nullable();
                $table->longText('body');
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'channel', 'template_key', 'language_code'], 'uq_cct_t_c_k_l');
                $table->foreign('tenant_id', 'fk_cct_tenant')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }

        // Extend job_postings
        if (Schema::hasTable('job_postings')) {
            Schema::table('job_postings', function (Blueprint $table) {
                if (! Schema::hasColumn('job_postings', 'application_fee_override')) {
                    $table->decimal('application_fee_override', 12, 2)->nullable()->after('auto_create_account');
                }
                if (! Schema::hasColumn('job_postings', 'experience_level')) {
                    $table->string('experience_level', 32)->nullable()->after('employment_type');
                }
                if (! Schema::hasColumn('job_postings', 'screening_questions_json')) {
                    $table->json('screening_questions_json')->nullable()->after('responsibilities');
                }
                if (! Schema::hasColumn('job_postings', 'ai_sort_prompt_override')) {
                    $table->text('ai_sort_prompt_override')->nullable()->after('screening_questions_json');
                }
                if (! Schema::hasColumn('job_postings', 'parse_resume_enabled')) {
                    $table->boolean('parse_resume_enabled')->default(true)->after('ai_sort_prompt_override');
                }
            });
        }

        // Extend job_applications
        if (Schema::hasTable('job_applications')) {
            Schema::table('job_applications', function (Blueprint $table) {
                if (! Schema::hasColumn('job_applications', 'application_fee_paid')) {
                    $table->boolean('application_fee_paid')->default(false)->index('idx_ja_fee_paid');
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_amount')) {
                    $table->decimal('application_fee_amount', 12, 2)->default(0.00);
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_currency')) {
                    $table->string('application_fee_currency', 10)->default('KES');
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_transaction_id')) {
                    $table->unsignedBigInteger('application_fee_transaction_id')->nullable()->index('idx_ja_fee_tx');
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_paid_at')) {
                    $table->timestamp('application_fee_paid_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_gateway')) {
                    $table->string('application_fee_gateway', 48)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_gateway_reference')) {
                    $table->string('application_fee_gateway_reference', 120)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'application_fee_invoice_no')) {
                    $table->string('application_fee_invoice_no', 60)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'fee_waiver_code')) {
                    $table->string('fee_waiver_code', 40)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'fee_discount_amount')) {
                    $table->decimal('fee_discount_amount', 12, 2)->default(0.00);
                }
                if (! Schema::hasColumn('job_applications', 'fee_acknowledged_at')) {
                    $table->timestamp('fee_acknowledged_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'fee_refunded_at')) {
                    $table->timestamp('fee_refunded_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'fee_dispute_status')) {
                    $table->string('fee_dispute_status', 24)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'screening_answers_json')) {
                    $table->json('screening_answers_json')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'auto_created_user_id')) {
                    $table->unsignedBigInteger('auto_created_user_id')->nullable()->index('idx_ja_auto_user');
                }
                if (! Schema::hasColumn('job_applications', 'resume_raw_text')) {
                    $table->longText('resume_raw_text')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'resume_parsed_json')) {
                    $table->json('resume_parsed_json')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'resume_parse_confidence')) {
                    $table->unsignedTinyInteger('resume_parse_confidence')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'ai_sort_score')) {
                    $table->unsignedTinyInteger('ai_sort_score')->nullable()->index('idx_ja_ai_score');
                }
                if (! Schema::hasColumn('job_applications', 'ai_sort_summary')) {
                    $table->text('ai_sort_summary')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'ai_sort_recommendation')) {
                    $table->string('ai_sort_recommendation', 16)->nullable()->index('idx_ja_ai_rec'); // shortlist|maybe|reject
                }
                if (! Schema::hasColumn('job_applications', 'ai_sort_feedback')) {
                    $table->string('ai_sort_feedback', 12)->nullable(); // up|down
                }
                if (! Schema::hasColumn('job_applications', 'ai_sort_processed_at')) {
                    $table->timestamp('ai_sort_processed_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'interview_location')) {
                    $table->string('interview_location', 220)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'interview_feedback_json')) {
                    $table->json('interview_feedback_json')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'offer_letter_html')) {
                    $table->longText('offer_letter_html')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'offer_signed_at')) {
                    $table->timestamp('offer_signed_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'offer_signature_data')) {
                    $table->string('offer_signature_data', 255)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'employee_id_code')) {
                    $table->string('employee_id_code', 40)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'timeline_json')) {
                    $table->json('timeline_json')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'applicant_country')) {
                    $table->string('applicant_country', 80)->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'archived_at')) {
                    $table->timestamp('archived_at')->nullable();
                }
                if (! Schema::hasColumn('job_applications', 'withdrawn_at')) {
                    $table->timestamp('withdrawn_at')->nullable();
                }
            });
        }

        // Extend transactions for fee_type & fee_context_json
        if (Schema::hasTable('transactions')) {
            Schema::table('transactions', function (Blueprint $table) {
                if (! Schema::hasColumn('transactions', 'fee_type')) {
                    $table->string('fee_type', 48)->nullable()->index('idx_tx_fee_type')->after('purpose');
                }
                if (! Schema::hasColumn('transactions', 'fee_context_json')) {
                    $table->json('fee_context_json')->nullable()->after('metadata_json');
                }
            });
        }

        // Extend users for first-login OTP confirmation gate
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'must_confirm_otp_on_first_login')) {
                    $table->boolean('must_confirm_otp_on_first_login')->default(false)->after('must_change_password');
                }
                if (! Schema::hasColumn('users', 'first_login_otp_code')) {
                    $table->string('first_login_otp_code', 12)->nullable()->after('must_confirm_otp_on_first_login');
                }
                if (! Schema::hasColumn('users', 'first_login_otp_expires_at')) {
                    $table->timestamp('first_login_otp_expires_at')->nullable()->after('first_login_otp_code');
                }
                if (! Schema::hasColumn('users', 'first_login_otp_confirmed_at')) {
                    $table->timestamp('first_login_otp_confirmed_at')->nullable()->after('first_login_otp_expires_at');
                }
            });
        }

        // Extend sales_agent_profiles for verification fee gate
        if (Schema::hasTable('sales_agent_profiles')) {
            Schema::table('sales_agent_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_gate_status')) {
                    $table->string('verification_gate_status', 28)->default('unverified')->index('idx_sap_vgate'); // unverified|kyc_submitted|fee_paid|verified|rejected
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_paid')) {
                    $table->boolean('verification_fee_paid')->default(false);
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_amount')) {
                    $table->decimal('verification_fee_amount', 12, 2)->default(0.00);
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_currency')) {
                    $table->string('verification_fee_currency', 10)->default('KES');
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_paid_at')) {
                    $table->timestamp('verification_fee_paid_at')->nullable();
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_transaction_id')) {
                    $table->unsignedBigInteger('verification_fee_transaction_id')->nullable();
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_gateway')) {
                    $table->string('verification_fee_gateway', 48)->nullable();
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_fee_acknowledged_at')) {
                    $table->timestamp('verification_fee_acknowledged_at')->nullable();
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_approved_at')) {
                    $table->timestamp('verification_approved_at')->nullable();
                }
                if (! Schema::hasColumn('sales_agent_profiles', 'verification_rejected_reason')) {
                    $table->string('verification_rejected_reason', 300)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('career_comm_templates');
        Schema::dropIfExists('agent_payout_settings');
        Schema::dropIfExists('agent_wallet_transactions');
        Schema::dropIfExists('agent_wallets');
        Schema::dropIfExists('job_application_drafts');
        Schema::dropIfExists('job_fee_waiver_codes');
        Schema::dropIfExists('job_application_settings');
    }
};
