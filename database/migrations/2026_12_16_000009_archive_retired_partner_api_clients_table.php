<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve legacy partner records for audit/export; the Remitova API authenticates
        // against scoped, hashed credentials in remitova_api_credentials instead.
        if (Schema::hasTable('api_clients') && ! Schema::hasTable('retired_api_clients')) {
            Schema::rename('api_clients', 'retired_api_clients');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('retired_api_clients') && ! Schema::hasTable('api_clients')) {
            Schema::rename('retired_api_clients', 'api_clients');
        }
    }
};
