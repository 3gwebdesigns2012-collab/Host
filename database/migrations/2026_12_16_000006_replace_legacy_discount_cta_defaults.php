<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('video_templates') && Schema::hasColumn('video_templates', 'cta_template')) {
            Schema::table('video_templates', function (Blueprint $table): void {
                $table->string('cta_template', 140)->default('Start a project brief at {tenant_domain}')->change();
            });
            $updates = ['cta_template' => 'Start a project brief at {tenant_domain}'];
            if (Schema::hasColumn('video_templates', 'updated_at')) {
                $updates['updated_at'] = now();
            }
            DB::table('video_templates')->where(function ($query): void {
                $query->where('cta_template', 'like', '%10% OFF%')
                    ->orWhere('cta_template', 'like', '%{coupon_code}%');
            })->update($updates);
        }

        if (Schema::hasTable('sales_agent_banner_templates') && Schema::hasColumn('sales_agent_banner_templates', 'cta_text')) {
            Schema::table('sales_agent_banner_templates', function (Blueprint $table): void {
                $table->string('cta_text', 120)->default('Explore Remitova services')->change();
            });
            $updates = ['cta_text' => 'Explore Remitova services'];
            if (Schema::hasColumn('sales_agent_banner_templates', 'updated_at')) {
                $updates['updated_at'] = now();
            }
            DB::table('sales_agent_banner_templates')->where(function ($query): void {
                $query->where('cta_text', 'like', '%10% OFF%')
                    ->orWhere('cta_text', 'like', '%{coupon}%');
            })->update($updates);
        }
    }

    public function down(): void
    {
        // Keep Remitova-safe call-to-action defaults on rollback; restoring marketplace discount copy
        // would reintroduce customer-facing content unrelated to the active service catalog.
    }
};
