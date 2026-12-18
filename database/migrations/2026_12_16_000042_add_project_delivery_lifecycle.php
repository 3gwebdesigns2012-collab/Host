<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remitova_project_briefs', function (Blueprint $table) {
            $table->string('delivery_status', 24)->default('not_started')->after('status')->index();
        });
        DB::table('remitova_project_briefs')->where('status', 'completed')->update(['delivery_status' => 'completed']);

        Schema::create('remitova_project_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->string('note', 1000)->nullable();
            $table->string('idempotency_key', 36)->unique();
            $table->string('payload_hash', 64);
            $table->timestamps();
            $table->index(['tenant_id', 'project_brief_id', 'created_at'], 'rple_tenant_brief_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_lifecycle_events');
        Schema::table('remitova_project_briefs', function (Blueprint $table) {
            $table->dropIndex(['delivery_status']);
            $table->dropColumn('delivery_status');
        });
    }
};
