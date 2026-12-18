<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUGS = [
        'kenya-hotspot-billing-guide', 'mikrotik-router-setup', 'diagnose-internet-outages',
        'routing-fundamentals', 'wifi-interference-guide', 'mpesa-reconciliation-for-isps',
        'isp-uptime-checklist', 'captive-portal-guide', 'vlan-segmentation',
        'fiber-link-troubleshooting', 'pppoe-vs-hotspot', 'network-monitoring-basics',
        'quality-of-service-for-small-isps', 'router-backup-and-recovery',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('site_pages')) {
            throw new RuntimeException('Cannot update seeded navigation before the base site_pages table exists. Run the base CMS migration first.');
        }

        DB::table('site_pages')->whereIn('slug', self::SLUGS)->where('is_blog_post', false)
            ->update(['show_in_nav' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('site_pages')) {
            return;
        }

        DB::table('site_pages')->whereIn('slug', self::SLUGS)->where('is_blog_post', false)
            ->update(['show_in_nav' => false]);
    }
};
