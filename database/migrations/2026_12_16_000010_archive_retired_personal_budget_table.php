<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Retain legacy records for audit/export while removing the old budgeting feature.
        if (Schema::hasTable('user_budgets') && ! Schema::hasTable('retired_user_budgets')) {
            Schema::rename('user_budgets', 'retired_user_budgets');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('retired_user_budgets') && ! Schema::hasTable('user_budgets')) {
            Schema::rename('retired_user_budgets', 'user_budgets');
        }
    }
};
