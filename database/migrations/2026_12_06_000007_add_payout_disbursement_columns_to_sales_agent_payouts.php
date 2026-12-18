<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_agent_payouts')) {
            return;
        }

        Schema::table('sales_agent_payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_agent_payouts', 'gateway_reference')) {
                $table->string('gateway_reference', 120)->nullable()->after('reference')->index('idx_sapo_gw_ref');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'network_receipt')) {
                $table->string('network_receipt', 120)->nullable()->after('gateway_reference');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->after('network_receipt')->index('idx_sapo_idem');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'payout_network')) {
                $table->string('payout_network', 24)->nullable()->after('method');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'recipient_type')) {
                $table->string('recipient_type', 24)->default('mobile')->after('payout_network');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'currency')) {
                $table->string('currency', 8)->default('KES')->after('amount');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'gateway_fee')) {
                $table->decimal('gateway_fee', 10, 2)->default(0)->after('fee_amount');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'auto_disbursed')) {
                $table->boolean('auto_disbursed')->default(false)->after('status');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'wallet_refunded_at')) {
                $table->timestamp('wallet_refunded_at')->nullable()->after('paid_at');
            }
            if (! Schema::hasColumn('sales_agent_payouts', 'provider_payload_json')) {
                $table->json('provider_payload_json')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales_agent_payouts')) {
            return;
        }

        $cols = [
            'gateway_reference',
            'network_receipt',
            'idempotency_key',
            'payout_network',
            'recipient_type',
            'currency',
            'gateway_fee',
            'auto_disbursed',
            'wallet_refunded_at',
            'provider_payload_json',
        ];

        Schema::table('sales_agent_payouts', function (Blueprint $table) use ($cols) {
            foreach ($cols as $col) {
                if (Schema::hasColumn('sales_agent_payouts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
