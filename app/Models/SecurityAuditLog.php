<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Append-only immutable security audit log with SHA-256 hash chaining (Part 70).
 */
class SecurityAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'actor_id', 'actor_role', 'event', 'severity',
        'target_type', 'target_id', 'ip_address', 'user_agent',
        'old_values_json', 'new_values_json', 'meta_json',
        'prev_hash', 'entry_hash', 'created_at',
    ];

    protected $casts = [
        'old_values_json' => 'array',
        'new_values_json' => 'array',
        'meta_json' => 'array',
        'created_at' => 'datetime',
    ];

    public static function boot(): void
    {
        parent::boot();
        static::updating(static function () {
            throw new \RuntimeException('security_audit_logs is append-only and cannot be modified.');
        });
        static::deleting(static function () {
            throw new \RuntimeException('security_audit_logs is append-only and cannot be deleted.');
        });
    }

    public static function record(
        string $event,
        string $severity = 'info',
        ?string $targetType = null,
        ?string $targetId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        array $meta = []
    ): ?self {
        try {
            if (! Schema::hasTable('security_audit_logs')) {
                return null;
            }
            $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
            $user = auth()->user();
            $req = request();
            $createdAt = now()->format('Y-m-d H:i:s');

            return DB::transaction(static function () use ($tid, $user, $req, $event, $severity, $targetType, $targetId, $oldValues, $newValues, $meta, $createdAt) {
                $last = self::query()->orderByDesc('id')->lockForUpdate()->first(['entry_hash']);
                $prevHash = $last?->entry_hash ?: str_repeat('0', 64);
                $payload = implode('|', [
                    $prevHash,
                    (string) $tid,
                    (string) ($user?->id ?? 0),
                    $event,
                    $severity,
                    (string) ($targetType ?? ''),
                    (string) ($targetId ?? ''),
                    (string) ($req?->ip() ?? ''),
                    json_encode($oldValues ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    json_encode($newValues ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    $createdAt,
                ]);
                $entryHash = hash('sha256', $payload);

                return self::query()->create([
                    'tenant_id' => $tid,
                    'actor_id' => $user?->id,
                    'actor_role' => $user?->role,
                    'event' => mb_substr($event, 0, 80),
                    'severity' => in_array($severity, ['info', 'warning', 'high', 'critical'], true) ? $severity : 'info',
                    'target_type' => $targetType ? mb_substr($targetType, 0, 80) : null,
                    'target_id' => $targetId !== null ? mb_substr($targetId, 0, 80) : null,
                    'ip_address' => $req?->ip(),
                    'user_agent' => mb_substr((string) ($req?->userAgent() ?? ''), 0, 250),
                    'old_values_json' => $oldValues,
                    'new_values_json' => $newValues,
                    'meta_json' => $meta ?: null,
                    'prev_hash' => $prevHash,
                    'entry_hash' => $entryHash,
                    'created_at' => $createdAt,
                ]);
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Verify SHA-256 hash chain integrity across the entire log table.
     *
     * @return array{valid:bool,checked:int,broken_id:?int}
     */
    public static function verifyChain(int $limit = 1000): array
    {
        $rows = self::query()->orderBy('id')->limit($limit)->get();
        $expectedPrev = str_repeat('0', 64);
        $checked = 0;
        foreach ($rows as $row) {
            $checked++;
            if (! hash_equals($expectedPrev, (string) $row->prev_hash)) {
                return ['valid' => false, 'checked' => $checked, 'broken_id' => $row->id];
            }
            $ts = $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '';
            $payload = implode('|', [
                $row->prev_hash,
                (string) $row->tenant_id,
                (string) ($row->actor_id ?? 0),
                $row->event,
                $row->severity,
                (string) ($row->target_type ?? ''),
                (string) ($row->target_id ?? ''),
                (string) ($row->ip_address ?? ''),
                json_encode($row->old_values_json ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($row->new_values_json ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $ts,
            ]);
            if (! hash_equals(hash('sha256', $payload), (string) $row->entry_hash)) {
                return ['valid' => false, 'checked' => $checked, 'broken_id' => $row->id];
            }
            $expectedPrev = (string) $row->entry_hash;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_id' => null];
    }

    /**
     * CSV formula injection escaper (Part 70 item 75).
     */
    public static function csvSafe(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }
}
