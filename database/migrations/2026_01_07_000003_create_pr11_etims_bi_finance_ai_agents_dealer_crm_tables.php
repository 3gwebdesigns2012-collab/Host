<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Optional KRA eTIMS configs (both Platform Admin & Individual Dealers)
        if (! Schema::hasTable('etims_configs')) {
            Schema::create('etims_configs', function (Blueprint $table) {
                $table->id();
                $table->string('owner_type', 20)->default('platform')->index(); // platform | organization
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->boolean('is_enabled')->default(false)->index();
                $table->string('environment', 20)->default('sandbox'); // sandbox | production
                $table->string('kra_pin', 32)->nullable();
                $table->string('taxpayer_name', 160)->nullable();
                $table->string('branch_id', 16)->default('00');
                $table->string('device_serial', 80)->nullable();
                $table->text('cmc_key_encrypted')->nullable();
                $table->string('api_base_url', 191)->nullable();
                $table->boolean('vat_registered')->default(false);
                $table->string('default_tax_code', 8)->default('B'); // A=Exempt, B=16% VAT, C=Zero-Rated, E=8%
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
                $table->unique(['owner_type', 'user_id']);
            });
        }

        if (! Schema::hasTable('etims_invoices')) {
            Schema::create('etims_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_no', 64)->unique();
                $table->foreignId('etims_config_id')->nullable()->constrained('etims_configs')->nullOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedBigInteger('transaction_id')->nullable()->index();
                $table->string('customer_name', 160);
                $table->string('customer_pin', 32)->nullable();
                $table->string('customer_email', 160)->nullable();
                $table->string('currency', 8)->default('KES');
                $table->decimal('subtotal_kes', 14, 2)->default(0);
                $table->decimal('vat_kes', 14, 2)->default(0);
                $table->decimal('total_kes', 14, 2)->default(0);
                $table->string('tax_code', 8)->default('B');
                $table->json('items_json')->nullable();
                $table->string('status', 24)->default('draft')->index(); // draft|submitted|accepted|failed|cancelled
                $table->string('cu_invoice_no', 80)->nullable();
                $table->string('scu_receipt_no', 80)->nullable();
                $table->string('internal_data_sig', 120)->nullable();
                $table->text('qr_payload')->nullable();
                $table->json('response_json')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        // Accounting Ledger (platform & dealer)
        if (! Schema::hasTable('accounting_entries')) {
            Schema::create('accounting_entries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('scope', 20)->default('platform')->index(); // platform | dealer
                $table->string('entry_type', 24)->index(); // income|expense|tax_remittance|asset|liability
                $table->string('category', 80)->index();
                $table->string('reference', 80)->nullable();
                $table->string('description', 255);
                $table->decimal('amount_kes', 14, 2);
                $table->decimal('vat_kes', 14, 2)->default(0);
                $table->decimal('wht_kes', 14, 2)->default(0);
                $table->string('tax_treatment', 32)->default('standard_16'); // standard_16|zero|exempt|tot_3|non_taxable
                $table->date('entry_date')->index();
                $table->boolean('is_reconciled')->default(false);
                $table->timestamps();
            });
        }

        // Personal & Dealer Budgeting App (/account/budget)
        if (! Schema::hasTable('user_budgets')) {
            Schema::create('user_budgets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('month_key', 7)->index(); // YYYY-MM
                $table->string('kind', 24)->default('expense')->index(); // income|expense|savings|car_goal
                $table->string('category', 80);
                $table->decimal('planned_kes', 14, 2)->default(0);
                $table->decimal('actual_kes', 14, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'month_key']);
            });
        }

        // Part 35: BI Reporting, KPI Thresholds, Alert Rules, 32 AI Agents, Automation Rules, Customer Journeys
        if (! Schema::hasTable('report_definitions')) {
            Schema::create('report_definitions', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 150);
                $table->string('module', 60)->index(); // revenue|inventory|dealers|imports|professionals|fraud|compliance|marketing
                $table->string('schedule', 32)->default('weekly'); // realtime|daily|weekly|monthly
                $table->string('format', 16)->default('csv'); // csv|pdf|json
                $table->string('description', 255)->nullable();
                $table->json('metrics_json')->nullable();
                $table->json('filters_json')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_run_at')->nullable();
                $table->unsignedInteger('run_count')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('kpi_thresholds')) {
            Schema::create('kpi_thresholds', function (Blueprint $table) {
                $table->id();
                $table->string('metric_key', 80)->unique();
                $table->string('label', 140);
                $table->string('unit', 24)->default('KES');
                $table->string('comparison', 12)->default('below'); // below | above
                $table->decimal('target_value', 14, 2)->default(0);
                $table->decimal('warning_value', 14, 2)->default(0);
                $table->decimal('critical_value', 14, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('alert_rules')) {
            Schema::create('alert_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('metric_key', 80)->index();
                $table->string('severity', 20)->default('warning'); // info|warning|critical
                $table->string('channel', 24)->default('email'); // email|sms|whatsapp|in_app
                $table->string('recipient', 160)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_triggered_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_agents')) {
            Schema::create('ai_agents', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 90)->unique();
                $table->string('name', 140);
                $table->string('department', 60)->index(); // sales|pricing|imports|fraud|finance|seo|dealers|support|compliance|operations
                $table->string('provider_slug', 64)->nullable()->index();
                $table->string('model_override', 120)->nullable();
                $table->string('trigger_mode', 24)->default('event'); // event|scheduled|on_demand
                $table->string('description', 255)->nullable();
                $table->text('system_prompt')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('runs_count')->default(0);
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('automation_rules')) {
            Schema::create('automation_rules', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 150);
                $table->string('trigger_event', 80)->index();
                $table->json('conditions_json')->nullable();
                $table->json('actions_json')->nullable();
                $table->string('agent_slug', 90)->nullable();
                $table->unsignedSmallInteger('priority')->default(10);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('executions_count')->default(0);
                $table->timestamp('last_executed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('journey_templates')) {
            Schema::create('journey_templates', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 150);
                $table->string('audience', 48)->default('buyers'); // buyers|dealers|importers|professionals|salvage_buyers
                $table->string('entry_trigger', 80)->index();
                $table->json('supported_triggers_json')->nullable();
                $table->json('steps_json')->nullable();
                $table->string('goal_metric', 80)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('enrolled_count')->default(0);
                $table->unsignedInteger('converted_count')->default(0);
                $table->timestamps();
            });
        }

        // Part 36: 5-Step Dealer Onboarding, Kanban Dealer CRM & Performance Scorecard (0-100)
        if (! Schema::hasTable('dealer_onboarding_checklists')) {
            Schema::create('dealer_onboarding_checklists', function (Blueprint $table) {
                $table->id();
                $table->string('item_key', 80)->unique();
                $table->unsignedTinyInteger('step_number')->index(); // 1..5
                $table->string('step_title', 100);
                $table->string('title', 150);
                $table->string('description', 255)->nullable();
                $table->boolean('is_required')->default(true);
                $table->unsignedSmallInteger('points_value')->default(10);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_onboarding_progress')) {
            Schema::create('dealer_onboarding_progress', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('current_step')->default(1);
                $table->json('completed_keys_json')->nullable();
                $table->json('data_json')->nullable();
                $table->unsignedTinyInteger('percent_complete')->default(0);
                $table->string('status', 24)->default('in_progress')->index(); // in_progress|submitted|approved|needs_info
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_crm_deals')) {
            Schema::create('dealer_crm_deals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('dealer_user_id')->nullable()->index();
                $table->unsignedBigInteger('owner_admin_id')->nullable()->index();
                $table->string('dealership_name', 160);
                $table->string('contact_name', 120)->nullable();
                $table->string('contact_phone', 40)->nullable();
                $table->string('contact_email', 160)->nullable();
                $table->string('county', 80)->default('Nairobi')->index();
                $table->string('stage', 32)->default('lead')->index(); // lead|contacted|onboarding|trial|active_paid|expansion|at_risk|churned
                $table->decimal('deal_value_kes', 14, 2)->default(0);
                $table->unsignedTinyInteger('probability_percent')->default(25);
                $table->date('next_followup_date')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_scorecards')) {
            Schema::create('dealer_scorecards', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('overall_score')->default(0)->index(); // 0..100
                $table->unsignedTinyInteger('response_speed_score')->default(0);
                $table->unsignedTinyInteger('listing_quality_score')->default(0);
                $table->unsignedTinyInteger('verification_score')->default(0);
                $table->unsignedTinyInteger('conversion_score')->default(0);
                $table->unsignedTinyInteger('review_score')->default(0);
                $table->string('tier', 24)->default('Bronze')->index(); // Platinum|Gold|Silver|Bronze|Watchlist
                $table->unsignedInteger('active_listings_count')->default(0);
                $table->unsignedInteger('sold_listings_count')->default(0);
                $table->decimal('avg_rating', 3, 2)->default(0);
                $table->timestamp('calculated_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_scorecards');
        Schema::dropIfExists('dealer_crm_deals');
        Schema::dropIfExists('dealer_onboarding_progress');
        Schema::dropIfExists('dealer_onboarding_checklists');
        Schema::dropIfExists('journey_templates');
        Schema::dropIfExists('automation_rules');
        Schema::dropIfExists('ai_agents');
        Schema::dropIfExists('alert_rules');
        Schema::dropIfExists('kpi_thresholds');
        Schema::dropIfExists('report_definitions');
        Schema::dropIfExists('user_budgets');
        Schema::dropIfExists('accounting_entries');
        Schema::dropIfExists('etims_invoices');
        Schema::dropIfExists('etims_configs');
    }
};
