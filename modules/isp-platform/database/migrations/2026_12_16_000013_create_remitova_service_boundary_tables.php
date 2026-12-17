<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('main_sso_tickets')) {
            Schema::create('main_sso_tickets', function (Blueprint $table): void {
                $table->id();
                $table->char('ticket_hash', 64)->unique();
                $table->text('ticket_ciphertext')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->unsignedBigInteger('main_user_id')->index();
                $table->string('main_name', 160);
                $table->string('main_email', 190)->index();
                $table->string('main_phone', 40)->nullable();
                $table->string('main_role', 40);
                $table->timestamp('main_email_verified_at')->nullable();
                $table->string('purpose', 24);
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
            });
        } else {
            Schema::table('main_sso_tickets', function (Blueprint $table): void {
                if (! Schema::hasColumn('main_sso_tickets', 'ticket_ciphertext')) $table->text('ticket_ciphertext')->nullable();
                if (! Schema::hasColumn('main_sso_tickets', 'idempotency_key')) $table->string('idempotency_key', 120)->nullable()->unique();
                if (! Schema::hasColumn('main_sso_tickets', 'main_name')) $table->string('main_name', 160)->default('');
                if (! Schema::hasColumn('main_sso_tickets', 'main_email')) $table->string('main_email', 190)->default('')->index();
                if (! Schema::hasColumn('main_sso_tickets', 'main_phone')) $table->string('main_phone', 40)->nullable();
                if (! Schema::hasColumn('main_sso_tickets', 'main_role')) $table->string('main_role', 40)->default('user');
                if (! Schema::hasColumn('main_sso_tickets', 'main_email_verified_at')) $table->timestamp('main_email_verified_at')->nullable();
            });
        }

        if (! Schema::hasTable('main_user_links')) {
            Schema::create('main_user_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('main_user_id')->unique();
                $table->unsignedBigInteger('isp_user_id')->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('main_client_links')) {
            Schema::create('main_client_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('main_user_id')->unique();
                $table->unsignedBigInteger('isp_client_id')->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('main_reseller_orders')) {
            Schema::create('main_reseller_orders', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('main_transaction_id')->unique();
                $table->unsignedBigInteger('main_user_id')->index();
                $table->string('plan_code', 60);
                $table->unsignedBigInteger('amount_minor');
                $table->string('currency', 3);
                $table->unsignedBigInteger('isp_reseller_id')->index();
                $table->unsignedBigInteger('platform_subscription_id')->nullable();
                $table->unsignedBigInteger('platform_invoice_id')->nullable();
                $table->timestamps();
            });
        } else {
            Schema::table('main_reseller_orders', function (Blueprint $table): void {
                if (! Schema::hasColumn('main_reseller_orders', 'plan_code')) $table->string('plan_code', 60)->default('');
                if (! Schema::hasColumn('main_reseller_orders', 'amount_minor')) $table->unsignedBigInteger('amount_minor')->default(0);
                if (! Schema::hasColumn('main_reseller_orders', 'currency')) $table->string('currency', 3)->default('KES');
            });
        }
    }

    public function down(): void
    {
        // Intentionally retain handoff and fulfillment records on rollback. These rows are
        // security/audit evidence and may predate this migration on upgraded installations.
    }
};
