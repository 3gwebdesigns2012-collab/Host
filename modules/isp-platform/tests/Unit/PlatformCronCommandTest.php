<?php
namespace Tests\Unit;

use App\Console\Commands\PlatformCronCommand;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The hPanel cron entry: it runs the schedule and leaves a marker that proves the cron itself is alive. */
final class PlatformCronCommandTest extends TestCase
{
    private function marker(): string
    {
        return storage_path('app/scheduler-cron-last-run.txt');
    }

    protected function tearDown(): void
    {
        @unlink($this->marker());
        parent::tearDown();
    }

    public function test_it_runs_the_schedule_and_records_that_the_host_cron_is_alive(): void
    {
        @unlink($this->marker());
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(0);

        self::assertSame(0, (new PlatformCronCommand())->handle());

        self::assertFileExists($this->marker());
        self::assertNotFalse(strtotime(trim((string) file_get_contents($this->marker()))), 'the marker holds a timestamp');
    }

    public function test_a_failing_schedule_keeps_its_exit_code(): void
    {
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(1);

        self::assertSame(1, (new PlatformCronCommand())->handle());
    }
}
