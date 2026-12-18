<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Nightly database dump. Nothing else in the platform can bring the data back after a bad migration, a dropped
 * table or a compromised host, and a dump that is only on the same host is not a backup: copy the files off the
 * server (the directory is storage/app/backups, outside the web root).
 */
final class BackupDatabaseCommand extends Command
{
    protected $signature = 'platform:backup
        {--binary=mysqldump : the mysqldump executable}
        {--keep=7 : how many dumps to keep}
        {--path= : directory for the dumps (default: storage/app/backups)}
        {--force : write a dump even when one already exists for today}';

    protected $description = 'Dump the MySQL database into storage/app/backups (gzip) and keep the newest dumps';

    public function handle(): int
    {
        $config = (array) config('database.connections.'.config('database.default'), []);
        if (($config['driver'] ?? '') !== 'mysql') { $this->error('platform:backup supports MySQL/MariaDB only.'); return self::FAILURE; }

        $dir = (string) ($this->option('path') ?: storage_path('app/backups'));
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) { $this->error('Cannot create the backup directory '.$dir.'.'); return self::FAILURE; }

        // One dump per day: the schedule, the HTTP scheduler fallback and an operator must not pile up copies.
        $today = now()->format('Ymd');
        if (! $this->option('force') && ($existing = glob($dir.'/db-'.$today.'-*.sql.gz') ?: [])) {
            $this->info('Today\'s dump already exists ('.basename($existing[0]).'); use --force to write another one.');
            return self::SUCCESS;
        }
        $file = $dir.'/db-'.$today.'-'.now()->format('His').'-'.bin2hex(random_bytes(2)).'.sql.gz';
        $base = [
            (string) $this->option('binary'), '--single-transaction', '--quick', '--routines', '--triggers',
            '--host='.$config['host'], '--port='.(string) ($config['port'] ?? 3306), '--user='.$config['username'], (string) $config['database'],
        ];
        // --no-tablespaces avoids the PROCESS privilege error of MySQL 8 clients; a client older than 8.0.21 does not know the option.
        $ok = false; $error = '';
        foreach ([['--no-tablespaces'], []] as $index => $extra) {
            $gz = @gzopen($file, 'wb9');
            if ($gz === false) { $this->error('Cannot write '.$file.'.'); return self::FAILURE; }
            $error = '';
            try {
                $process = new Process(array_merge($base, $extra), null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
                $process->setTimeout(3600);
                $process->run(function (string $type, string $buffer) use ($gz, &$error): void {
                    if ($type === Process::OUT) { gzwrite($gz, $buffer); return; }
                    $error .= $buffer;
                });
                $ok = $process->isSuccessful();
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
            gzclose($gz);
            if ($ok || $index === 1 || ! str_contains(strtolower($error), 'no-tablespaces')) { break; }
        }
        if (! $ok || ! is_file($file) || filesize($file) === 0) {
            @unlink($file);
            $this->error('mysqldump failed: '.trim($error));
            return self::FAILURE;
        }
        @chmod($file, 0640);

        $keep = max(1, (int) $this->option('keep'));
        $dumps = glob($dir.'/db-*.sql.gz') ?: [];
        sort($dumps);   // the name starts with the date, so the oldest come first
        foreach (array_slice($dumps, 0, max(0, count($dumps) - $keep)) as $old) { @unlink($old); }

        $this->info('Backup written: '.$file.' ('.number_format(filesize($file) / 1024, 1).' kB); '.count($dumps).' dump(s) kept.');
        try { @file_put_contents(storage_path('app/last-backup.txt'), now()->toIso8601String()); } catch (Throwable) {}
        Log::info('platform.backup', ['file' => basename($file), 'bytes' => filesize($file)]);
        return self::SUCCESS;
    }
}
