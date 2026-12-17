<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Static IP allocations (5.22): a client may keep one address across sessions; applied as a hotspot IP binding and as the PPPoE remote address. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isp_clients', function (Blueprint $t) {
            $t->string('static_ip', 45)->nullable()->after('mac_address');
            $t->index(['reseller_id', 'static_ip']);
        });
    }

    public function down(): void
    {
        Schema::table('isp_clients', function (Blueprint $t) { $t->dropIndex(['reseller_id', 'static_ip']); $t->dropColumn('static_ip'); });
    }
};
