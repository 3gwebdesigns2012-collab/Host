<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Console theme per reseller (12.06): 'light' (default, the existing design unchanged) or 'dark'. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $t) { $t->string('console_theme', 10)->default('light')->after('billing_settings'); });
    }

    public function down(): void
    {
        Schema::table('resellers', function (Blueprint $t) { $t->dropColumn('console_theme'); });
    }
};
