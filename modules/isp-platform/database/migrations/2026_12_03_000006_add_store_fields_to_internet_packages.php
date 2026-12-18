<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Package store (13.05): per-bundle badge ("Best Value"), promo note and category tab ("Wi-Fi", "Fibre", "Hourly"…) shown on the store-style portal layout. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) {
            $t->string('badge', 40)->nullable()->after('is_trial');
            $t->string('promo_note', 120)->nullable()->after('badge');
            $t->string('category', 40)->nullable()->after('promo_note');
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $t) { $t->dropColumn(['badge', 'promo_note', 'category']); });
    }
};
