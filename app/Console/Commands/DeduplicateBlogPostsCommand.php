<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Console\Commands;

use App\Support\BlogDuplicateDetector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeduplicateBlogPostsCommand extends Command
{
    protected $signature = 'blog:deduplicate
        {--rewrite : Archive obsolete legacy boilerplate and preserve its URL slug}
        {--tenant= : Optional tenant ID to scope cleanup}
        {--dry-run : Report findings without modifying any database rows}';

    protected $description = 'Scan blog posts, archive obsolete legacy boilerplate, backfill duplicate-detection hashes, and unpublish duplicate posts.';

    public function handle(): int
    {
        $rewrite = (bool) $this->option('rewrite');
        $dryRun = (bool) $this->option('dry-run');
        $tenantOpt = $this->option('tenant');
        $tenantId = ($tenantOpt !== null && $tenantOpt !== '') ? (int) $tenantOpt : null;

        $this->info(sprintf(
            'Scanning blog posts (rewrite=%s, dry-run=%s, tenant=%s)...',
            $rewrite ? 'yes' : 'no',
            $dryRun ? 'yes' : 'no',
            $tenantId !== null ? (string) $tenantId : 'all'
        ));

        $stats = BlogDuplicateDetector::cleanDuplicates(
            tenantId: $tenantId,
            rewriteLegacy: $rewrite,
            dryRun: $dryRun,
        );

        if (! $dryRun) {
            Cache::forget('seo.sitemap.xml');
            if ($tenantId !== null) {
                Cache::forget('blog.categories.t'.$tenantId);
            } elseif (Schema::hasTable('tenants')) {
                foreach (DB::table('tenants')->pluck('id') as $tid) {
                    Cache::forget('blog.categories.t'.(int) $tid);
                }
            } else {
                Cache::forget('blog.categories.t1');
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Posts scanned', $stats['scanned']],
                ['Legacy boilerplate archived (same URL)', $stats['rewritten']],
                ['Duplicate posts unpublished to Draft', $stats['unpublished']],
                ['Fingerprints backfilled', $stats['fingerprinted']],
            ]
        );

        if ($stats['details'] !== []) {
            $preview = array_slice($stats['details'], 0, 25);
            foreach ($preview as $line) {
                $this->line('  • '.(is_string($line) ? $line : json_encode($line)));
            }
            if (count($stats['details']) > 25) {
                $this->comment('...and '.(count($stats['details']) - 25).' more entries.');
            }
        }

        $this->info($dryRun ? 'Dry run completed — no rows modified.' : 'Blog deduplication finished & caches cleared.');

        return self::SUCCESS;
    }
}
