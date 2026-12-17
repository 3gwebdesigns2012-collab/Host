<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('isp_main_reseller_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('main_transaction_id')->unique();
            $table->unsignedBigInteger('main_user_id')->index();
            $table->unsignedBigInteger('isp_reseller_id')->index();
            $table->unsignedBigInteger('platform_subscription_id')->nullable();
            $table->unsignedBigInteger('platform_invoice_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isp_main_reseller_orders');
    }
};
