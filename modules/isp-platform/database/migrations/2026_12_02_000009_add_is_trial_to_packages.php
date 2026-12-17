<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Free trial bundles (4.05 / 5.11): a package flagged as a trial may be used once per phone number and once per device MAC. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) { $t->boolean('is_trial')->default(false)->after('bonus_minutes'); });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) { $t->dropColumn('is_trial'); });
    }
};
