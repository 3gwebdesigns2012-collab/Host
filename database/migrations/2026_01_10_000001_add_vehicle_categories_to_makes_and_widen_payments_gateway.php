<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('makes')) {
            Schema::table('makes', function (Blueprint $table) {
                if (! Schema::hasColumn('makes', 'vehicle_categories')) {
                    $table->json('vehicle_categories')->nullable()->after('is_popular');
                }
                if (! Schema::hasColumn('makes', 'is_electric_brand')) {
                    $table->boolean('is_electric_brand')->default(false)->after('is_popular');
                }
            });
        }

        // Allow any Admin-activated gateway slug (mpesa, snapcashpay, intasend, paystack, etc.)
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'gateway')) {
                DB::statement("ALTER TABLE `payments` MODIFY COLUMN `gateway` VARCHAR(60) NOT NULL DEFAULT 'mpesa'");
            }
            if (Schema::hasTable('parts_import_bookings') && Schema::hasColumn('parts_import_bookings', 'payment_method')) {
                DB::statement('ALTER TABLE `parts_import_bookings` MODIFY COLUMN `payment_method` VARCHAR(60) NULL');
            }
            if (Schema::hasTable('import_payments') && Schema::hasColumn('import_payments', 'payment_method')) {
                DB::statement("ALTER TABLE `import_payments` MODIFY COLUMN `payment_method` VARCHAR(60) NOT NULL DEFAULT 'mpesa'");
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('makes')) {
            Schema::table('makes', function (Blueprint $table) {
                if (Schema::hasColumn('makes', 'vehicle_categories')) {
                    $table->dropColumn('vehicle_categories');
                }
                if (Schema::hasColumn('makes', 'is_electric_brand')) {
                    $table->dropColumn('is_electric_brand');
                }
            });
        }
    }
};
