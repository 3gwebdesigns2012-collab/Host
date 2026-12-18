<?php

declare(strict_types=1);

namespace App\Services\Orders;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Digital product entitlements: granted on payment, consumed by download/license,
 * revocable on refund (doc Part 11).
 */
final class EntitlementService
{
    /** Grant an entitlement (idempotent per order+type+name when order-scoped). */
    public static function grant(int $userId, string $type, string $name, array $options = []): object
    {
        $orderId = $options['order_id'] ?? null;
        if ($orderId) {
            $existing = DB::table('remitova_entitlements')
                ->where('order_id', $orderId)->where('type', $type)->where('name', $name)
                ->whereNull('revoked_at')->first();
            if ($existing) {
                return $existing;
            }
        }

        $licenseKey = $options['license_key'] ?? (str_starts_with($type, 'license') ? strtoupper(Str::random(24)) : null);

        $id = DB::table('remitova_entitlements')->insertGetId([
            'user_id' => $userId,
            'tenant_id' => $options['tenant_id'] ?? null,
            'order_id' => $orderId,
            'invoice_id' => $options['invoice_id'] ?? null,
            'service_instance_id' => $options['service_instance_id'] ?? null,
            'type' => mb_substr($type, 0, 64),
            'name' => mb_substr($name, 0, 191),
            'license_key' => $licenseKey,
            'file_path' => $options['file_path'] ?? null,
            'unlimited' => (bool) ($options['unlimited'] ?? false),
            'quantity' => (float) ($options['quantity'] ?? 0),
            'used_quantity' => 0,
            'expires_at' => $options['expires_at'] ?? null,
            'granted_at' => now(),
            'metadata' => isset($options['metadata']) && $options['metadata'] !== []
                ? json_encode($options['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('remitova_entitlements')->where('id', $id)->first();
    }

    /** Remaining balance: unlimited flag wins; otherwise quantity - used. */
    public static function balance(object $entitlement): float
    {
        if ((bool) $entitlement->unlimited) {
            return INF;
        }

        return max(0, (float) $entitlement->quantity - (float) $entitlement->used_quantity);
    }

    public static function isActive(object $entitlement): bool
    {
        if ($entitlement->revoked_at !== null) {
            return false;
        }
        if ($entitlement->expires_at !== null && \Illuminate\Support\Carbon::parse($entitlement->expires_at)->isPast()) {
            return false;
        }

        return self::balance($entitlement) > 0 || (bool) $entitlement->unlimited;
    }

    /** Atomically consume one unit of balance. Returns false when exhausted/inactive. */
    public static function consume(int $entitlementId, float $quantity = 1): bool
    {
        return (bool) DB::transaction(function () use ($entitlementId, $quantity): bool {
            $row = DB::table('remitova_entitlements')->where('id', $entitlementId)->lockForUpdate()->first();
            if (! $row || ! self::isActive($row)) {
                return false;
            }
            if (! (bool) $row->unlimited) {
                if ((float) $row->quantity - (float) $row->used_quantity < $quantity - 0.000001) {
                    return false;
                }
                DB::table('remitova_entitlements')->where('id', $row->id)->update([
                    'used_quantity' => (float) $row->used_quantity + $quantity,
                    'updated_at' => now(),
                ]);
            }

            return true;
        });
    }

    /** Revoke (refund path): sets revoked_at and clears the license key. */
    public static function revoke(int $entitlementId, string $reason = 'Refunded'): void
    {
        DB::table('remitova_entitlements')->where('id', $entitlementId)->whereNull('revoked_at')->update([
            'revoked_at' => now(),
            'license_key' => null,
            'updated_at' => now(),
        ]);
        if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
            DB::table('remitova_audit_logs')->insert([
                'user_id' => null, 'tenant_id' => null, 'action' => 'entitlement.revoked',
                'subject_type' => 'entitlement', 'subject_id' => $entitlementId,
                'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                'metadata' => json_encode(['reason' => mb_substr($reason, 0, 200)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Short-lived signed download URL (HMAC over entitlement + user + day). */
    public static function downloadUrl(object $entitlement): ?string
    {
        if (! $entitlement->file_path || $entitlement->revoked_at !== null) {
            return null;
        }

        return '/portal/downloads/'.$entitlement->id.'/file/'.self::downloadToken($entitlement);
    }

    public static function downloadToken(object $entitlement): string
    {
        return hash_hmac('sha256',
            $entitlement->id.'|'.$entitlement->user_id.'|'.now()->toDateString(),
            (string) config('app.key'));
    }

    public static function verifyDownloadToken(object $entitlement, string $token): bool
    {
        return hash_equals(self::downloadToken($entitlement), $token);
    }

    /**
     * Issue entitlements for a paid order: any digital-product line carrying a
     * download path in package limits or order details gets a download entitlement.
     */
    public static function issueForPaidOrder(int $orderId): array
    {
        $order = DB::table('remitova_orders')->where('id', $orderId)->first();
        if (! $order) {
            return [];
        }
        $issued = [];

        $items = DB::table('remitova_order_items')->where('order_id', $orderId)->get();
        foreach ($items as $item) {
            $meta = json_decode((string) $item->metadata, true) ?: [];
            $filePath = $meta['download_path'] ?? null;
            if (! $filePath && ($item->product_type ?? '') === 'digital_product') {
                $details = json_decode((string) $order->details, true) ?: [];
                $filePath = $details['download_path'] ?? null;
            }
            if (! $filePath) {
                continue;
            }
            $issued[] = self::grant((int) $order->user_id, 'download', (string) $item->description, [
                'order_id' => $orderId,
                'tenant_id' => $order->tenant_id,
                'file_path' => (string) $filePath,
                'quantity' => (float) ($meta['download_quantity'] ?? 1),
                'expires_at' => ($meta['download_expires_days'] ?? null) !== null
                    ? now()->addDays((int) $meta['download_expires_days'])->toDateTimeString() : null,
                'metadata' => ['source' => 'paid_order', 'item_id' => $item->id],
            ]);
        }

        return $issued;
    }
}
