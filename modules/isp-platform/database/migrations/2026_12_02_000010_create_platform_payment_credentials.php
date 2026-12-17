<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reseller self-service payment of platform invoices (5.38): the platform's own M-Pesa STK credentials and the payment trail on each invoice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_payment_credentials', function (Blueprint $t) {
            $t->id(); $t->string('scope_key', 64)->unique(); $t->string('provider', 40); $t->text('credentials_encrypted'); $t->boolean('enabled')->default(true); $t->timestamps();
        });
        Schema::table('platform_invoices', function (Blueprint $t) {
            $t->string('checkout_request_id', 96)->nullable()->after('paid_at');
            $t->string('payment_phone', 32)->nullable()->after('checkout_request_id');
            $t->string('payment_method', 32)->nullable()->after('payment_phone');
            $t->string('payment_reference', 120)->nullable()->after('payment_method');
            $t->json('payment_claim')->nullable()->after('payment_reference');
            $t->index('checkout_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', function (Blueprint $t) { $t->dropIndex(['checkout_request_id']); $t->dropColumn(['checkout_request_id', 'payment_phone', 'payment_method', 'payment_reference', 'payment_claim']); });
        Schema::dropIfExists('platform_payment_credentials');
    }
};
