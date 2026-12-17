<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Loyalty bonus (5.29): every Nth purchase of a package adds bonus minutes to the buyer's live bundle. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) {
            $t->unsignedSmallInteger('bonus_after_purchases')->nullable()->after('throttle_speed_mbps');
            $t->unsignedInteger('bonus_minutes')->nullable()->after('bonus_after_purchases');
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) { $t->dropColumn(['bonus_after_purchases', 'bonus_minutes']); });
    }
};
