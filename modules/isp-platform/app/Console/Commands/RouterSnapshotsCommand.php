<?php
namespace App\Console\Commands;

use App\Services\Routeros\RouterSnapshotService;
use Illuminate\Console\Command;

/** Nightly configuration snapshots for every enabled router (8.07); stores a new one only when the export changed. */
final class RouterSnapshotsCommand extends Command
{
    protected $signature='router:snapshots {--force : Store a snapshot even when the configuration did not change}';
    protected $description='Capture a /export configuration snapshot of every enabled router whose configuration changed since the last snapshot';

    public function handle(RouterSnapshotService $snapshots): int
    {
        $result=$snapshots->sweep((bool)$this->option('force'));
        foreach ($result['errors'] as $error) { $this->error($error); }
        $this->line(sprintf('snapshots: %d captured, %d unchanged, %d failed', $result['captured'], $result['unchanged'], $result['failed']));
        return self::SUCCESS;
    }
}
