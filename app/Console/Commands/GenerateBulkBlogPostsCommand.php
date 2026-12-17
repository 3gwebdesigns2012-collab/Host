<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Retired bulk-content command; publishing is handled through the reviewed newsroom workflow. */
class GenerateBulkBlogPostsCommand extends Command
{
    protected $signature = 'blog:generate-bulk';

    protected $description = 'Retired legacy editorial generator; use reviewed IT-services articles in the Remitova newsroom.';

    public function handle(): int
    {
        $this->error('Bulk article generation is disabled. Publish reviewed technology and service articles through the Remitova newsroom.');

        return self::FAILURE;
    }
}
