<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax invoices (KRA-style numbering, 16% VAT lines) issued per reseller, plus the dunning reminder log.
 * Resellers keep their invoice/VAT profile in resellers.billing_settings (see InvoiceService::DEFAULTS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('isp_client_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('billing_payment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 40);
            $t->string('status', 20)->default('issued'); // issued | paid | void
            $t->string('currency', 8)->default('KES');
            $t->unsignedBigInteger('subtotal_minor')->default(0);
            $t->unsignedBigInteger('vat_minor')->default(0);
            $t->unsignedBigInteger('total_minor')->default(0);
            $t->unsignedSmallInteger('vat_rate_bp')->default(0);
            $t->boolean('tax_inclusive')->default(true);
            $t->json('lines');
            $t->json('buyer')->nullable();
            $t->json('seller')->nullable();
            $t->timestamp('issued_at');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->string('paid_reference', 60)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['reseller_id', 'number']);
            $t->index(['reseller_id', 'status']);
            $t->index(['reseller_id', 'issued_at']);
            $t->index('billing_payment_id');
            $t->index('isp_client_id');
        });
        Schema::table('resellers', function (Blueprint $t) { $t->json('billing_settings')->nullable(); });
        Schema::create('billing_invoice_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 20);
            $t->string('channel', 20); // sms | log | failed
            $t->unsignedBigInteger('sms_log_id')->nullable();
            $t->string('recipient', 32)->nullable();
            $t->string('message')->nullable();
            $t->timestamps();
            $t->unique(['invoice_id', 'stage', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoice_reminders');
        Schema::table('resellers', function (Blueprint $t) { $t->dropColumn('billing_settings'); });
        Schema::dropIfExists('billing_invoices');
    }
};
