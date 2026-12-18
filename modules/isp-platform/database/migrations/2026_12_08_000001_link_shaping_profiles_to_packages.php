<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A package may point at a shaping profile; provisioning then gives its customers that profile instead of the package speed. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) {
            if (! Schema::hasColumn('internet_packages', 'shaping_profile_id')) { $t->unsignedBigInteger('shaping_profile_id')->nullable()->after('speed_up_mbps'); }
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) {
            if (Schema::hasColumn('internet_packages', 'shaping_profile_id')) { $t->dropColumn('shaping_profile_id'); }
        });
    }
};
