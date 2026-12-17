<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Captive-portal customer verification: codes for NEW hotspot customers carry the reseller scope (user_id stays
 * NULL because a customer is not a console user). Existing rows keep reseller_id NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_codes', function (Blueprint $t) {
            $t->foreignId('reseller_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $t->index(['reseller_id', 'destination'], 'verification_codes_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::table('verification_codes', function (Blueprint $t) {
            $t->dropIndex('verification_codes_scope_idx');
            $t->dropForeign(['reseller_id']);
            $t->dropColumn('reseller_id');
        });
    }
};
