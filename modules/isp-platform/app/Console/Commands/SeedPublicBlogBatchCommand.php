<?php

namespace App\Console\Commands;

use App\Support\BlogDraftBatchException;
use App\Support\PublicPageCatalog;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class SeedPublicBlogBatchCommand extends Command
{
    protected $signature = 'cms:seed-public-blog
                            {--target=1000000 : Total blog-post target; no more than one million}
                            {--batch-size=1000 : Posts to add in this invocation; maximum 10,100}';

    protected $description = 'Generate and publish one resumable batch of public blog posts.';

    public function handle(PublicContentSeeder $seeder): int
    {
        $target = filter_var($this->option('target'), FILTER_VALIDATE_INT);
        $batchSize = filter_var($this->option('batch-size'), FILTER_VALIDATE_INT);
        if (! is_int($target) || ! is_int($batchSize)) {
            $this->error('Both --target and --batch-size must be whole numbers.');
            return self::FAILURE;
        }
        if ($target < 0 || $target > PublicPageCatalog::BLOG_TARGET) {
            $this->error('The target must be between zero and '.number_format(PublicPageCatalog::BLOG_TARGET).'.');
            return self::FAILURE;
        }
        if ($batchSize < 1 || $batchSize > PublicPageCatalog::BLOG_SEED_MAX_BATCH_SIZE) {
            $this->error('The batch size must be between 1 and '.number_format(PublicPageCatalog::BLOG_SEED_MAX_BATCH_SIZE).'.');
            return self::FAILURE;
        }

        try {
            $result = $seeder->seedBlogBatch($target, $batchSize);
        } catch (InvalidArgumentException|BlogDraftBatchException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Published blog posts: %s before, %s after; created %s posts (target %s).',
            number_format($result['before']),
            number_format($result['after']),
            number_format($result['created']),
            number_format($result['target']),
        ));
        if ($result['created'] > 0) {
            $this->line(sprintf(
                'Generated sequence range: %s–%s. Posts are public immediately; verify technical guidance before relying on it in production.',
                number_format($result['sequence_from']),
                number_format($result['sequence_to']),
            ));
        }
        $this->line('Generated posts are published on /blog and included in the XML sitemap with topic-specific RemitOva-branded Open Graph images.');

        return self::SUCCESS;
    }
}
