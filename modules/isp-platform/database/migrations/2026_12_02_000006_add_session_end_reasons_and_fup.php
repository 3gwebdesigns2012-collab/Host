<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Disconnection reasons (5.25), fair-usage throttle marker (5.12) and the per-package throttle speed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_sessions', function (Blueprint $t) {
            $t->string('ended_reason', 40)->nullable()->after('status');
            $t->timestamp('throttled_at')->nullable()->after('paid_until');
            $t->index(['reseller_id', 'ended_reason']);
        });
        Schema::table('internet_packages', function (Blueprint $t) {
            $t->unsignedSmallInteger('throttle_speed_mbps')->nullable()->after('data_cap_mb');
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) { $t->dropColumn('throttle_speed_mbps'); });
        Schema::table('client_sessions', function (Blueprint $t) { $t->dropIndex(['reseller_id', 'ended_reason']); $t->dropColumn(['ended_reason', 'throttled_at']); });
    }
};
