<?php

declare(strict_types=1);

namespace App\Services\Orders;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Validated order state machine (doc Part 7):
 * every transition atomically updates remitova_orders, appends to
 * remitova_order_status_history AND remitova_audit_logs with actor/reason/metadata.
 *
 * Statuses: draft, pending, awaiting_payment, paid, processing (provisioning alias),
 * active, suspended, past_due, overdue, cancelled, refunded, terminated.
 * cancelled / refunded / terminated are terminal.
 */
final class OrderLifecycle
{
    public const STATUSES = [
        'draft', 'pending', 'awaiting_payment', 'paid', 'processing', 'provisioning',
        'active', 'suspended', 'past_due', 'overdue', 'cancelled', 'refunded', 'terminated',
    ];

    public const TERMINAL = ['cancelled', 'refunded', 'terminated'];

    /** Allowed outgoing transitions per status ('processing' == doc's 'provisioning'). */
    private const ALLOWED = [
        'draft' => ['pending', 'awaiting_payment', 'cancelled'],
        'pending' => ['awaiting_payment', 'paid', 'cancelled', 'refunded'],
        'awaiting_payment' => ['paid', 'cancelled', 'overdue', 'refunded'],
        'paid' => ['processing', 'provisioning', 'active', 'suspended', 'cancelled', 'refunded'],
        'processing' => ['active', 'suspended', 'past_due', 'cancelled', 'refunded', 'terminated'],
        'provisioning' => ['active', 'suspended', 'past_due', 'cancelled', 'refunded', 'terminated'],
        'active' => ['suspended', 'past_due', 'overdue', 'cancelled', 'refunded', 'terminated'],
        'suspended' => ['active', 'processing', 'past_due', 'overdue', 'terminated', 'cancelled'],
        'past_due' => ['active', 'processing', 'overdue', 'suspended', 'terminated'],
        'overdue' => ['active', 'processing', 'suspended', 'terminated', 'cancelled'],
        'cancelled' => [],
        'refunded' => [],
        'terminated' => [],
    ];

    public static function isTerminal(string $status): bool
    {
        return in_array($status, self::TERMINAL, true);
    }

    /** @return list<string> */
    public static function allowedFrom(string $from): array
    {
        return self::ALLOWED[$from] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return false;
        }

        return in_array($to, self::allowedFrom($from), true);
    }

    /**
     * Record the initial history row for a freshly created order (status already set by the insert).
     */
    public static function recordCreated(int $orderId, string $status, string $actorType = 'system', ?int $actorId = null, ?string $actorLabel = null, array $metadata = []): void
    {
        self::appendHistory($orderId, null, $status, $actorType, $actorId, $actorLabel, 'Order created', $metadata + ['event' => 'order.created']);
    }

    /**
     * Validated transition. Throws RuntimeException when the transition is not allowed.
     * Returns false when the order is already in the target status (no-op, still audited? no — no-op).
     */
    public static function transition(int $orderId, string $to, string $actorType = 'system', ?int $actorId = null, ?string $reason = null, array $metadata = [], ?string $actorLabel = null): bool
    {
        if (! in_array($to, self::STATUSES, true)) {
            throw new RuntimeException('Unknown order status: '.$to);
        }

        return DB::transaction(function () use ($orderId, $to, $actorType, $actorId, $reason, $metadata, $actorLabel): bool {
            $order = DB::table('remitova_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                throw new RuntimeException('Order '.$orderId.' does not exist.');
            }
            $from = (string) $order->status;
            if ($from === $to) {
                return false;
            }
            if (! self::canTransition($from, $to)) {
                throw new RuntimeException('Order transition '.$from.' → '.$to.' is not allowed.');
            }

            $update = ['status' => $to, 'updated_at' => now()];
            if ($to === 'paid' && empty($order->paid_at)) {
                $update['paid_at'] = now();
            }
            if ($to === 'active' && empty($order->activated_at)) {
                $update['activated_at'] = now();
            }
            if (in_array($to, self::TERMINAL, true) && empty($order->cancelled_at)) {
                $update['cancelled_at'] = now();
            }
            DB::table('remitova_orders')->where('id', $orderId)->update($update);

            self::appendHistory($orderId, $from, $to, $actorType, $actorId, $actorLabel, $reason, $metadata + ['event' => 'order.status_changed']);

            return true;
        });
    }

    /** Best-effort variant: never throws; returns false for no-op/invalid transitions. */
    public static function tryTransition(int $orderId, string $to, string $actorType = 'system', ?int $actorId = null, ?string $reason = null, array $metadata = [], ?string $actorLabel = null): bool
    {
        try {
            return self::transition($orderId, $to, $actorType, $actorId, $reason, $metadata, $actorLabel);
        } catch (RuntimeException) {
            return false;
        }
    }

    private static function appendHistory(int $orderId, ?string $from, string $to, string $actorType, ?int $actorId, ?string $actorLabel, ?string $reason, array $metadata): void
    {
        DB::table('remitova_order_status_history')->insert([
            'order_id' => $orderId,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_label' => $actorLabel,
            'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);

        if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
            DB::table('remitova_audit_logs')->insert([
                'user_id' => $actorType === 'admin' || $actorType === 'customer' ? $actorId : null,
                'tenant_id' => null,
                'action' => $from === null ? 'order.created' : 'order.status_changed',
                'subject_type' => 'order',
                'subject_id' => $orderId,
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'metadata' => json_encode([
                    'from' => $from,
                    'to' => $to,
                    'actor_type' => $actorType,
                    'actor_id' => $actorId,
                    'actor_label' => $actorLabel,
                    'reason' => $reason,
                ] + $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
