<?php

declare(strict_types=1);

namespace App\Services\Orders;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Persistent fulfillment queue ledger (doc Part 5):
 *  - idempotency keys make enqueue/claim exactly-once per order+type
 *  - failed attempts back off 1m / 5m / 30m / 2h / 12h
 *  - after 5 attempts the row dead-letters for admin inspection + manual retry
 */
final class FulfillmentService
{
    public const BACKOFF_SECONDS = [60, 300, 1800, 7200, 43200];

    public const MAX_ATTEMPTS = 5;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DEAD_LETTER = 'dead_letter';

    /**
     * Idempotent begin: creates the ledger row on first call, returns the existing row after.
     */
    public static function begin(int $orderId, string $type, string $module = '', ?int $itemId = null, ?string $idempotencyKey = null): object
    {
        $key = self::keyFor($type, $orderId);
        $existing = DB::table('remitova_order_fulfillments')->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $id = DB::table('remitova_order_fulfillments')->insertGetId([
            'order_id' => $orderId,
            'order_item_id' => $itemId,
            'type' => $type,
            'module' => mb_substr($module, 0, 191),
            'idempotency_key' => $key,
            'status' => self::STATUS_QUEUED,
            'attempts' => 0,
            'max_attempts' => self::MAX_ATTEMPTS,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('remitova_order_fulfillments')->where('id', $id)->first()
            ?? (object) ['id' => $id, 'idempotency_key' => $key, 'status' => self::STATUS_QUEUED, 'attempts' => 0];
    }

    public static function keyFor(string $type, int $orderId): string
    {
        return $type.':order:'.$orderId;
    }

    public static function markProcessing(string $idempotencyKey): void
    {
        DB::table('remitova_order_fulfillments')->where('idempotency_key', $idempotencyKey)->update([
            'status' => self::STATUS_PROCESSING,
            'started_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function markCompleted(string $idempotencyKey, array $result = []): void
    {
        DB::table('remitova_order_fulfillments')->where('idempotency_key', $idempotencyKey)->update([
            'status' => self::STATUS_COMPLETED,
            'last_error' => null,
            'result' => $result === [] ? null : json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'finished_at' => now(),
            'next_retry_at' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * Record a failed attempt. Returns the retry delay in seconds, or null when the
     * row has dead-lettered (attempts exhausted) or does not exist.
     */
    public static function markFailed(string $idempotencyKey, string $error): ?int
    {
        $row = DB::table('remitova_order_fulfillments')->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
        if (! $row) {
            return null;
        }
        if (in_array($row->status, [self::STATUS_COMPLETED, self::STATUS_DEAD_LETTER], true)) {
            return null;
        }

        $attempts = (int) $row->attempts + 1;
        $maxAttempts = max(1, (int) $row->max_attempts);
        $update = [
            'attempts' => $attempts,
            'last_error' => mb_substr($error, 0, 4000),
            'updated_at' => now(),
        ];

        if ($attempts >= $maxAttempts) {
            $update['status'] = self::STATUS_DEAD_LETTER;
            $update['next_retry_at'] = null;
            $update['finished_at'] = now();
            DB::table('remitova_order_fulfillments')->where('id', $row->id)->update($update);
            self::auditDeadLetter($row, $attempts, $error);

            return null;
        }

        $delay = self::BACKOFF_SECONDS[min($attempts - 1, count(self::BACKOFF_SECONDS) - 1)];
        $update['status'] = self::STATUS_RETRYING;
        $update['next_retry_at'] = now()->addSeconds($delay);
        DB::table('remitova_order_fulfillments')->where('id', $row->id)->update($update);

        return $delay;
    }

    /**
     * Rows due for automatic retry (picked up by the remitova:fulfillments-retry schedule).
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function dueForRetry(int $limit = 25): \Illuminate\Support\Collection
    {
        return DB::table('remitova_order_fulfillments')
            ->where('status', self::STATUS_RETRYING)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->where('attempts', '<', DB::raw('max_attempts'))
            ->orderBy('next_retry_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Admin manual retry of a dead-lettered (or failed) row. Resets to queued.
     */
    public static function retryManually(int $fulfillmentId, ?int $actorId = null): ?object
    {
        $row = DB::table('remitova_order_fulfillments')->where('id', $fulfillmentId)->first();
        if (! $row || $row->status === self::STATUS_COMPLETED) {
            return null;
        }
        DB::table('remitova_order_fulfillments')->where('id', $row->id)->update([
            'status' => self::STATUS_QUEUED,
            'attempts' => 0, // a manual retry earns a fresh backoff budget
            'next_retry_at' => now(),
            'last_error' => null,
            'updated_at' => now(),
        ]);
        if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
            DB::table('remitova_audit_logs')->insert([
                'user_id' => $actorId,
                'tenant_id' => null,
                'action' => 'order.fulfillment_manual_retry',
                'subject_type' => 'order_fulfillment',
                'subject_id' => (int) $row->id,
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'metadata' => json_encode(['order_id' => (int) $row->order_id, 'type' => (string) $row->type]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('remitova_order_fulfillments')->where('id', $row->id)->first();
    }

    /**
     * Convenience for job handlers: full failure pipeline — records the attempt,
     * re-dispatches via the callback with the backoff delay, or dead-letters.
     */
    public static function handleJobFailure(string $idempotencyKey, string $error, ?callable $redispatch = null): void
    {
        try {
            $delay = self::markFailed($idempotencyKey, $error);
            if ($delay !== null && $redispatch !== null) {
                $redispatch($delay);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function auditDeadLetter(object $row, int $attempts, string $error): void
    {
        try {
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => null,
                    'tenant_id' => null,
                    'action' => 'order.fulfillment_dead_letter',
                    'subject_type' => 'order_fulfillment',
                    'subject_id' => (int) $row->id,
                    'ip_address' => null,
                    'metadata' => json_encode([
                        'order_id' => (int) $row->order_id,
                        'type' => (string) $row->type,
                        'attempts' => $attempts,
                        'error' => mb_substr($error, 0, 500),
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
