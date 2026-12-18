<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reseller package payments through more than M-Pesa: one credentials row per platform gateway
 * (mpesa_daraja, paystack, paypal, snapcashpay) and the gateway trail on each platform invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_payment_credentials', function (Blueprint $t) {
            $t->dropUnique(['scope_key']);
            $t->unique(['scope_key', 'provider']);
        });
        Schema::table('platform_invoices', function (Blueprint $t) {
            $t->string('gateway', 32)->nullable()->after('payment_claim');
            $t->string('gateway_reference', 140)->nullable()->after('gateway');
            $t->string('payment_note', 255)->nullable()->after('gateway_reference');
            $t->index('gateway_reference');
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', function (Blueprint $t) { $t->dropIndex(['gateway_reference']); $t->dropColumn(['gateway', 'gateway_reference', 'payment_note']); });
        Schema::table('platform_payment_credentials', function (Blueprint $t) {
            $t->dropUnique(['scope_key', 'provider']);
            $t->unique('scope_key');
        });
    }
};
