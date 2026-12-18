<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_domain_pricing') && ! Schema::hasColumn('remitova_domain_pricing', 'registrar_provider')) {
            Schema::table('remitova_domain_pricing', function (Blueprint $table) {
                $table->string('registrar_provider', 40)->default('manual')->after('min_years')->index();
            });
        }
        if (Schema::hasTable('remitova_domain_requests') && ! Schema::hasColumn('remitova_domain_requests', 'registrant_contact')) {
            Schema::table('remitova_domain_requests', function (Blueprint $table) {
                $table->text('registrant_contact')->nullable()->after('customer_note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_domain_requests') && Schema::hasColumn('remitova_domain_requests', 'registrant_contact')) {
            Schema::table('remitova_domain_requests', fn (Blueprint $table) => $table->dropColumn('registrant_contact'));
        }
        if (Schema::hasTable('remitova_domain_pricing') && Schema::hasColumn('remitova_domain_pricing', 'registrar_provider')) {
            Schema::table('remitova_domain_pricing', function (Blueprint $table) {
                $table->dropIndex(['registrar_provider']);
                $table->dropColumn('registrar_provider');
            });
        }
    }
};
