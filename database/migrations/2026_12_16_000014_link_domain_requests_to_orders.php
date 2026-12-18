<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_domain_requests')) return;
        if (! Schema::hasColumn('remitova_domain_requests', 'order_id')) {
            Schema::table('remitova_domain_requests', function (Blueprint $table) {
                $table->foreignId('order_id')->nullable()->after('user_id')->constrained('remitova_orders')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('remitova_domain_requests', 'invoice_id')) {
            Schema::table('remitova_domain_requests', function (Blueprint $table) {
                $table->foreignId('invoice_id')->nullable()->after('order_id')->constrained('remitova_invoices')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('remitova_domain_requests')) return;
        foreach (['invoice_id', 'order_id'] as $column) {
            if (Schema::hasColumn('remitova_domain_requests', $column)) {
                Schema::table('remitova_domain_requests', function (Blueprint $table) use ($column) {
                    $table->dropForeign([$column]);
                    $table->dropColumn($column);
                });
            }
        }
    }
};
