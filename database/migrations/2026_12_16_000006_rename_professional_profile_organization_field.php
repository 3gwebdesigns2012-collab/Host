<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('professional_profiles')) {
            return;
        }

        if (! Schema::hasColumn('professional_profiles', 'organization_name')) {
            Schema::table('professional_profiles', function (Blueprint $table): void {
                $table->string('organization_name', 160)->nullable();
            });
        }

        if (Schema::hasColumn('professional_profiles', 'company_or_garage')) {
            DB::table('professional_profiles')
                ->whereNull('organization_name')
                ->whereNotNull('company_or_garage')
                ->update(['organization_name' => DB::raw('company_or_garage')]);
        }
    }

    public function down(): void
    {
        // Keep the copied business identity in place for safe rollback; the old compatibility
        // column is deliberately retained until a later data-retention review.
        if (Schema::hasTable('professional_profiles') && Schema::hasColumn('professional_profiles', 'organization_name')) {
            Schema::table('professional_profiles', function (Blueprint $table): void {
                $table->dropColumn('organization_name');
            });
        }
    }
};
