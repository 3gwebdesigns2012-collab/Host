<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_domains') && Schema::hasColumn('remitova_domains', 'auto_renew')) {
            // Renewal is opt-in; legacy defaults must not silently authorize future registrar calls.
            DB::table('remitova_domains')->update(['auto_renew' => false]);
        }
        if (! Schema::hasTable('remitova_domain_renewal_runs')) return;

        Schema::table('remitova_domain_renewal_runs', function (Blueprint $table): void {
            if (! Schema::hasColumn('remitova_domain_renewal_runs', 'status')) $table->string('status', 24)->default('invoice_created');
            if (! Schema::hasColumn('remitova_domain_renewal_runs', 'provider_reference')) $table->string('provider_reference', 180)->nullable();
            if (! Schema::hasColumn('remitova_domain_renewal_runs', 'failure_message')) $table->string('failure_message', 500)->nullable();
            if (! Schema::hasColumn('remitova_domain_renewal_runs', 'attempts')) $table->unsignedSmallInteger('attempts')->default(0);
            if (! Schema::hasColumn('remitova_domain_renewal_runs', 'renewed_at')) $table->timestamp('renewed_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('remitova_domain_renewal_runs')) return;
        foreach (['renewed_at', 'attempts', 'failure_message', 'provider_reference', 'status'] as $column) {
            if (Schema::hasColumn('remitova_domain_renewal_runs', $column)) {
                Schema::table('remitova_domain_renewal_runs', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
