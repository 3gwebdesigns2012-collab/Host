<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CronJobLog extends Model
{
    protected $fillable = [
        'job_key',
        'command',
        'last_run_at',
        'last_status',
        'duration_ms',
        'output_excerpt',
        'runs_count',
    ];

    protected function casts(): array
    {
        return [
            'last_run_at' => 'datetime',
            'duration_ms' => 'integer',
            'runs_count' => 'integer',
        ];
    }

    public static function recordRun(string $jobKey, string $command, bool $ok, int $durationMs, string $output = ''): self
    {
        $existing = self::query()->where('job_key', $jobKey)->first();

        return self::query()->updateOrCreate(
            ['job_key' => $jobKey],
            [
                'command' => substr($command, 0, 191),
                'last_run_at' => now(),
                'last_status' => $ok ? 'success' : 'failed',
                'duration_ms' => max(0, $durationMs),
                'output_excerpt' => substr(trim($output), 0, 2000),
                'runs_count' => ((int) ($existing?->runs_count ?? 0)) + 1,
            ]
        );
    }
}
