<?php
namespace Tests\Unit;

use App\Services\Platform\SchedulerSelfTick;
use Closure;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The request-driven fallback that keeps the scheduler alive until the host cron entry exists. */
final class SchedulerSelfTickTest extends TestCase
{
    private function tick(Closure $spawn, Closure $loopback, bool $force = true): SchedulerSelfTick
    {
        return new SchedulerSelfTick($spawn, $loopback, $force);
    }

    private function touchProofOfLife(int $ageSeconds): void
    {
        $file = storage_path('app/scheduler-last-run.txt');
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, 'tick');
        touch($file, time() - $ageSeconds);
        clearstatcache(true, $file);
    }

    public function test_it_starts_one_pass_when_the_last_run_is_a_minute_old(): void
    {
        $this->touchProofOfLife(75);
        Cache::flush();
        $spawned = 0;
        $status = $this->tick(function () use (&$spawned) { $spawned++; return true; }, fn () => false)->fireIfDue();
        self::assertSame('spawned', $status);
        self::assertSame(1, $spawned);
    }

    public function test_it_keeps_out_of_the_way_once_the_host_cron_is_running(): void
    {
        $this->touchProofOfLife(5);
        Cache::flush();
        $spawned = 0;
        $status = $this->tick(function () use (&$spawned) { $spawned++; return true; }, fn () => false)->fireIfDue();
        self::assertSame('fresh', $status);
        self::assertSame(0, $spawned);
    }

    public function test_concurrent_requests_start_only_one_pass_per_minute(): void
    {
        $this->touchProofOfLife(75);
        Cache::flush();
        $spawned = 0;
        $tick = $this->tick(function () use (&$spawned) { $spawned++; return true; }, fn () => false);
        self::assertSame('spawned', $tick->fireIfDue());
        self::assertSame('busy', $tick->fireIfDue());
        self::assertSame(1, $spawned);
    }

    public function test_it_falls_back_to_the_scheduler_endpoint_when_no_command_line_php_exists(): void
    {
        $this->touchProofOfLife(75);
        Cache::flush();
        $called = 0;
        $status = $this->tick(fn () => false, function () use (&$called) { $called++; return true; })->fireIfDue();
        self::assertSame('loopback', $status);
        self::assertSame(1, $called);
    }

    public function test_it_reports_unavailable_when_neither_route_works_and_lets_the_next_request_retry(): void
    {
        $this->touchProofOfLife(75);
        Cache::flush();
        $tick = $this->tick(fn () => false, fn () => false);
        self::assertSame('unavailable', $tick->fireIfDue());
        self::assertSame('unavailable', $tick->fireIfDue(), 'a failed attempt does not hold the minute');
    }

    public function test_the_fallback_can_be_switched_off(): void
    {
        $this->touchProofOfLife(75);
        Cache::flush();
        self::assertFalse($this->tick(fn () => true, fn () => true, false)->enabled());
        self::assertSame('disabled', $this->tick(fn () => true, fn () => true, false)->fireIfDue());
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/scheduler-last-run.txt'));
        parent::tearDown();
    }

    public function test_a_pass_that_never_ran_is_due(): void
    {
        @unlink(storage_path('app/scheduler-last-run.txt'));
        clearstatcache(true, storage_path('app/scheduler-last-run.txt'));
        self::assertTrue($this->tick(fn () => true, fn () => true)->due());
    }
}
