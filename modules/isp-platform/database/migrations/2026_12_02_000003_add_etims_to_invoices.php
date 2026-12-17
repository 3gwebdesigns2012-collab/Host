<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** KRA eTIMS submission state per invoice and the reseller's encrypted OSC credentials. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $t) { $t->text('etims_credentials_encrypted')->nullable(); });
        Schema::table('billing_invoices', function (Blueprint $t) {
            $t->string('etims_status', 16)->default('pending'); // pending | submitted | failed
            $t->string('etims_receipt_no', 60)->nullable();
            $t->text('etims_qr')->nullable();
            $t->timestamp('etims_submitted_at')->nullable();
            $t->string('etims_error', 255)->nullable();
            $t->json('etims_response')->nullable();
            $t->index(['reseller_id', 'etims_status']);
        });
    }

    public function down(): void
    {
        Schema::table('billing_invoices', function (Blueprint $t) {
            $t->dropIndex(['reseller_id', 'etims_status']);
            foreach (['etims_status', 'etims_receipt_no', 'etims_qr', 'etims_submitted_at', 'etims_error', 'etims_response'] as $column) { $t->dropColumn($column); }
        });
        Schema::table('resellers', function (Blueprint $t) { $t->dropColumn('etims_credentials_encrypted'); });
    }
};
