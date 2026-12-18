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
        if (Schema::hasTable('models') && ! Schema::hasColumn('models', 'vehicle_category')) {
            Schema::table('models', function (Blueprint $table) {
                $table->string('vehicle_category', 40)->nullable()->index()->after('slug');
            });
        }

        // Legacy marketplace metadata is retained only for safe upgrades of existing databases.
        if (Schema::hasTable('models') && Schema::hasColumn('models', 'vehicle_category')
            && Schema::hasTable('makes') && Schema::hasColumn('makes', 'vehicle_categories')) {
            $makes = DB::table('makes')->select('id', 'vehicle_categories')->get();
            foreach ($makes as $mk) {
                $cats = json_decode((string) ($mk->vehicle_categories ?? ''), true);
                if (! is_array($cats) || $cats === [] || $cats === ['cars']) {
                    DB::table('models')
                        ->where('make_id', $mk->id)
                        ->whereNull('vehicle_category')
                        ->update(['vehicle_category' => 'cars']);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('models') && Schema::hasColumn('models', 'vehicle_category')) {
            Schema::table('models', function (Blueprint $table) {
                $table->dropIndex(['vehicle_category']);
                $table->dropColumn('vehicle_category');
            });
        }
    }
};
