<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_products', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 80)->unique();
            $table->string('slug', 180)->unique();
            $table->string('name', 190);
            $table->string('brand', 100)->nullable();
            $table->string('category', 80);
            $table->string('summary', 500)->nullable();
            $table->longText('description');
            $table->unsignedBigInteger('reference_price_minor')->nullable();
            $table->unsignedBigInteger('price_minor');
            $table->unsignedBigInteger('markup_minor')->default(100000);
            $table->text('price_source_url')->nullable();
            $table->timestamp('price_checked_at')->nullable();
            $table->json('images');
            $table->unsignedInteger('stock_on_hand')->default(0);
            $table->boolean('stock_verified')->default(false);
            $table->boolean('is_published')->default(false);
            $table->boolean('is_on_sale')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['is_published', 'is_on_sale', 'deleted_at'], 'shop_products_public_idx');
            $table->index(['category', 'deleted_at'], 'shop_products_category_idx');
        });

        Schema::create('shop_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 48)->unique();
            $table->string('customer_name', 190);
            $table->string('customer_email', 190);
            $table->string('customer_phone', 40);
            $table->string('delivery_region', 100);
            $table->text('delivery_address');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('delivery_fee_minor');
            $table->unsignedBigInteger('total_minor');
            $table->string('currency', 3)->default('KES');
            $table->string('order_status', 24)->default('pending');
            $table->string('payment_status', 24)->default('pending');
            $table->string('payment_method', 40)->nullable();
            $table->string('gateway', 32)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->string('gateway_reference', 140)->nullable();
            $table->string('checkout_request_id', 96)->nullable();
            $table->string('payment_phone', 40)->nullable();
            $table->json('payment_metadata')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('stock_released_at')->nullable();
            $table->timestamp('confirmation_email_sent_at')->nullable();
            $table->timestamp('payment_email_sent_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->index(['order_status', 'created_at'], 'shop_orders_status_created_idx');
            $table->index(['payment_status', 'created_at'], 'shop_orders_payment_created_idx');
            $table->index('checkout_request_id', 'shop_orders_checkout_idx');
            $table->index('payment_reference', 'shop_orders_payment_ref_idx');
            $table->index('gateway_reference', 'shop_orders_gateway_ref_idx');
            $table->index(['customer_email', 'customer_phone'], 'shop_orders_customer_idx');
        });

        Schema::create('shop_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('shop_product_id')->nullable()->constrained('shop_products')->nullOnDelete();
            $table->string('sku', 80);
            $table->string('product_name', 190);
            $table->string('image_url', 500)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();
            $table->index(['shop_order_id', 'shop_product_id'], 'shop_order_items_product_idx');
        });

        Schema::create('shop_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('delivery_fee_minor')->nullable();
            $table->json('delivery_regions')->nullable();
            $table->boolean('cash_on_delivery_enabled')->default(true);
            $table->json('enabled_online_methods')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_settings');
        Schema::dropIfExists('shop_order_items');
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('shop_products');
    }
};
