<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'whmcs_client_id')) {
            Schema::table('users', function (Blueprint $table): void {
                // WHMCS tblclients.ID for this user (NULL until first sync/SSO).
                $table->unsignedBigInteger('whmcs_client_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'whmcs_client_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex(['whmcs_client_id']);
                $table->dropColumn('whmcs_client_id');
            });
        }
    }
};
