<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Referral codes for hotspot customers (5.30): every client gets a shareable code; a first purchase made with a code credits the referrer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isp_clients', function (Blueprint $t) {
            $t->string('referral_code', 12)->nullable()->after('static_ip');
            $t->unsignedBigInteger('referred_by')->nullable()->after('referral_code'); // isp_clients.id of the referrer
            $t->timestamp('referred_at')->nullable()->after('referred_by');
            $t->unique(['reseller_id', 'referral_code']);
            $t->index(['reseller_id', 'referred_by']);
        });
    }

    public function down(): void
    {
        Schema::table('isp_clients', function (Blueprint $t) { $t->dropUnique(['reseller_id', 'referral_code']); $t->dropIndex(['reseller_id', 'referred_by']); $t->dropColumn(['referral_code', 'referred_by', 'referred_at']); });
    }
};
