<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order flow, recording and post-payment visibility backbone:
 *  - remitova_orders gains lifecycle timestamps + source + status index (doc Part 3/8)
 *  - remitova_order_items (line items, backfilled from immutable invoice lines)
 *  - remitova_order_status_history (every transition, actor + reason + metadata)
 *  - remitova_order_fulfillments (idempotent queue ledger, backoff retries, dead-letter)
 *  - remitova_entitlements (digital product licenses / downloads / credits)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remitova_orders', function (Blueprint $t): void {
            if (! Schema::hasColumn('remitova_orders', 'paid_at')) {
                $t->timestamp('paid_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('remitova_orders', 'activated_at')) {
                $t->timestamp('activated_at')->nullable()->after('paid_at');
            }
            if (! Schema::hasColumn('remitova_orders', 'cancelled_at')) {
                $t->timestamp('cancelled_at')->nullable()->after('activated_at');
            }
            if (! Schema::hasColumn('remitova_orders', 'source')) {
                $t->string('source', 24)->default('storefront')->after('cancelled_at');
            }
            $t->index('status', 'remitova_orders_status_index');
        });

        Schema::create('remitova_order_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained('remitova_orders')->cascadeOnDelete();
            $t->foreignId('service_instance_id')->nullable()->constrained('remitova_service_instances')->nullOnDelete();
            $t->string('description', 191);
            $t->string('product_type', 64)->default('service');
            $t->unsignedInteger('quantity')->default(1);
            $t->decimal('unit_price', 14, 2)->default(0);
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('currency', 3)->default('USD');
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['order_id', 'product_type']);
        });

        Schema::create('remitova_order_status_history', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained('remitova_orders')->cascadeOnDelete();
            $t->string('from_status', 24)->nullable();
            $t->string('to_status', 24)->index();
            $t->string('actor_type', 24)->default('system'); // system, customer, admin, cron, gateway
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_label', 191)->nullable();
            $t->string('reason', 500)->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at')->useCurrent();

            $t->index(['order_id', 'created_at']);
        });

        Schema::create('remitova_order_fulfillments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained('remitova_orders')->cascadeOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained('remitova_order_items')->nullOnDelete();
            $t->string('type', 64);                 // hosting_provision, domain_register, digital_delivery, ...
            $t->string('module', 191)->default(''); // service/provider contract identifier
            $t->string('idempotency_key', 191)->unique();
            $t->string('status', 24)->default('queued')->index(); // queued, processing, retrying, completed, failed, dead_letter
            $t->tinyInteger('attempts')->unsigned()->default(0);
            $t->tinyInteger('max_attempts')->unsigned()->default(5);
            $t->timestamp('next_retry_at')->nullable()->index();
            $t->text('last_error')->nullable();
            $t->json('result')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();

            $t->index(['order_id', 'status']);
        });

        Schema::create('remitova_entitlements', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('remitova_orders')->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained('remitova_invoices')->nullOnDelete();
            $t->foreignId('service_instance_id')->nullable()->constrained('remitova_service_instances')->nullOnDelete();
            $t->string('type', 64)->index();        // download, license, credit, feature
            $t->string('name', 191);
            $t->string('license_key', 191)->nullable()->index();
            $t->string('file_path', 255)->nullable(); // storage-relative digital product asset
            $t->boolean('unlimited')->default(false);
            $t->decimal('quantity', 14, 2)->default(0);
            $t->decimal('used_quantity', 14, 2)->default(0);
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamp('granted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();

            $t->index(['user_id', 'type']);
        });

        // Backfill line items from immutable invoice lines (existing orders only; new orders write items at creation).
        if (Schema::hasTable('remitova_invoices') && Schema::hasTable('remitova_orders') && ! $this->backfillDone()) {
            $invoices = DB::table('remitova_invoices')->whereNotNull('order_id')
                ->whereNotNull('lines')->orderBy('id')->get(['id', 'order_id', 'lines', 'currency']);
            foreach ($invoices as $invoice) {
                $lines = json_decode((string) $invoice->lines, true) ?: [];
                foreach ($lines as $line) {
                    if (! is_array($line) || trim((string) ($line['description'] ?? '')) === '') {
                        continue;
                    }
                    $amount = (float) ($line['amount'] ?? 0);
                    $quantity = max(1, (int) ($line['quantity'] ?? 1));
                    DB::table('remitova_order_items')->insert([
                        'order_id' => (int) $invoice->order_id,
                        'description' => mb_substr((string) $line['description'], 0, 191),
                        'product_type' => str_contains(mb_strtolower((string) $line['description']), 'tax') ? 'tax' : 'service',
                        'quantity' => $quantity,
                        'unit_price' => (float) ($line['unit_price'] ?? $amount / max(1, $quantity)),
                        'amount' => $amount,
                        'currency' => strtoupper((string) ($line['currency'] ?? $invoice->currency ?: 'USD')),
                        'metadata' => json_encode(['backfilled_from_invoice' => (int) $invoice->id]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    private function backfillDone(): bool
    {
        try {
            return DB::table('remitova_order_items')->where('metadata', 'like', '%backfilled_from_invoice%')->exists();
        } catch (Throwable) {
            return true;
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_entitlements');
        Schema::dropIfExists('remitova_order_fulfillments');
        Schema::dropIfExists('remitova_order_status_history');
        Schema::dropIfExists('remitova_order_items');
        Schema::table('remitova_orders', function (Blueprint $t): void {
            foreach (['paid_at', 'activated_at', 'cancelled_at', 'source'] as $column) {
                if (Schema::hasColumn('remitova_orders', $column)) {
                    $t->dropColumn($column);
                }
            }
        });
    }
};
