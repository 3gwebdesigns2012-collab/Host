<?php
namespace App\Services\Platform;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Request-driven fallback for the scheduler on a shared host whose control-panel cron has not been set up yet.
 *
 * Shared hosting runs PHP only when a request arrives, so the first request of each minute starts one pass of the
 * scheduled work in the background (SchedulerTick). Once the hPanel cron entry exists the proof-of-life file is
 * never a minute old and this does nothing; PLATFORM_SELF_TICK=false turns it off explicitly.
 *
 * The pass runs as a detached `php artisan platform:tick`, so the visitor waits for nothing. Where no command-line
 * PHP can be found it falls back to a short-lived HTTPS call to the token-protected scheduler endpoint of this site.
 */
class SchedulerSelfTick
{
    public const LOCK = 'scheduler.self_tick';
    public const INTERVAL = 60;

    public function __construct(
        private readonly ?Closure $spawn = null,
        private readonly ?Closure $loopback = null,
        private readonly ?bool $force = null,
    ) {
    }

    public function enabled(): bool
    {
        if ($this->force !== null) { return $this->force; }
        return (bool) config('platform.self_tick', true) && ! app()->runningUnitTests();
    }

    /** True when the last pass is at least `$interval` seconds old (or never ran). */
    public function due(int $interval = self::INTERVAL): bool
    {
        $file = storage_path('app/scheduler-last-run.txt');
        $last = is_file($file) ? (int) @filemtime($file) : 0;
        return (time() - $last) >= $interval;
    }

    /** @return 'disabled'|'fresh'|'busy'|'spawned'|'loopback'|'unavailable' */
    public function fireIfDue(): string
    {
        if (! $this->enabled()) { return 'disabled'; }
        if (! $this->due()) { return 'fresh'; }
        try {
            if (! Cache::add(self::LOCK, 1, self::INTERVAL - 5)) { return 'busy'; }
        } catch (\Throwable) { /* a cache that cannot answer must not stop the scheduler */ }
        $status = $this->dispatch();
        if ($status === 'unavailable') {
            // Nothing was started: let the next request try again instead of waiting out the minute.
            try { Cache::forget(self::LOCK); } catch (\Throwable) {}
        }
        return $status;
    }

    /** @return 'spawned'|'loopback'|'unavailable' */
    public function dispatch(): string
    {
        if (($this->spawn ?? fn (): bool => $this->spawnProcess())()) { return 'spawned'; }
        if (($this->loopback ?? fn (): bool => $this->callEndpoint())()) { return 'loopback'; }
        return 'unavailable';
    }

    /** Start `php artisan platform:tick` in the background; the request that triggered it returns at once. */
    private function spawnProcess(): bool
    {
        if (! function_exists('proc_open')) { return false; }
        $php = $this->phpBinary();
        if ($php === null) { return false; }
        $log = storage_path('logs/scheduler-tick.log');
        if (is_file($log) && (int) @filesize($log) > 1048576) { @file_put_contents($log, ''); }
        $nohup = is_executable('/usr/bin/nohup') ? '/usr/bin/nohup ' : (is_executable('/bin/nohup') ? '/bin/nohup ' : '');
        $command = $nohup.escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' platform:tick >> '.escapeshellarg($log).' 2>&1 &';
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r']], $pipes, base_path());
        if (! is_resource($process)) { return false; }
        proc_close($process);
        return true;
    }

    /** A command-line PHP of at least the version the application needs, remembered for a week once found. */
    private function phpBinary(): ?string
    {
        $remembered = storage_path('app/scheduler-php-binary.txt');
        if (is_file($remembered) && (time() - (int) @filemtime($remembered)) < 604800) {
            $binary = trim((string) @file_get_contents($remembered));
            if ($binary !== '' && @is_executable($binary)) { return $binary; }
        }
        $binary = $this->probePhpBinary();
        if ($binary !== null) { @file_put_contents($remembered, $binary); }
        return $binary;
    }

    private function probePhpBinary(): ?string
    {
        if (! function_exists('proc_open')) { return null; }
        $candidates = [];
        if (defined('PHP_BINARY')) { $candidates[] = PHP_BINARY; }
        if (defined('PHP_BINDIR')) { $candidates[] = PHP_BINDIR.'/php'; }
        // CloudLinux (Hostinger) keeps the CLI beside the web binary; the last candidate is resolved through PATH.
        $candidates = array_merge($candidates, ['/usr/bin/php', '/usr/local/bin/php', '/opt/alt/php83/usr/bin/php', '/opt/alt/php83/usr/bin/php-cli', '/opt/cpanel/ea-php83/root/usr/bin/php', 'php']);
        foreach (array_unique($candidates) as $candidate) {
            if ($candidate === '') { continue; }
            $name = strtolower(basename($candidate));
            // The web SAPI binaries cannot run artisan.
            if (str_contains($name, 'fpm') || str_contains($name, 'cgi') || str_contains($name, 'lsphp')) { continue; }
            if (str_contains($candidate, '/') && ! @is_executable($candidate)) { continue; }
            if ($this->phpVersionId($candidate) >= 80300) { return $candidate; }
        }
        return null;
    }

    private function phpVersionId(string $binary): int
    {
        $process = @proc_open(escapeshellarg($binary).' -r '.escapeshellarg('echo PHP_VERSION_ID;'), [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (! is_resource($process)) { return 0; }
        $output = '';
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            stream_set_blocking($pipes[1], false);
            $deadline = microtime(true) + 3.0;
            while (microtime(true) < $deadline && ! feof($pipes[1])) {
                $read = [$pipes[1]]; $write = null; $except = null;
                if (@stream_select($read, $write, $except, 0, 200000) === false) { break; }
                $output .= (string) fread($pipes[1], 64);
                if (preg_match('/^\d+$/', $output)) { break; }
            }
            fclose($pipes[1]);
        }
        if (! preg_match('/^\d+$/', $output)) { proc_terminate($process); }
        proc_close($process);
        return preg_match('/^\d+$/', $output) ? (int) $output : 0;
    }

    /** Ask this site's own scheduler endpoint to run a pass; the caller does not wait for the work to finish. */
    private function callEndpoint(): bool
    {
        $token = (string) config('platform.cron_token', '');
        if (strlen($token) < 32 || ! function_exists('curl_init')) { return false; }
        $origin = rtrim(FeatureService::siteUrl(), '/');
        if (! preg_match('~^https?://[^/\s]+$~', $origin)) { return false; }
        $handle = curl_init($origin.'/api/system/scheduler');
        if ($handle === false) { return false; }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_TIMEOUT_MS => 2000,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$token, 'Accept: application/json'],
        ]);
        curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        return $status === 200;
    }
}
