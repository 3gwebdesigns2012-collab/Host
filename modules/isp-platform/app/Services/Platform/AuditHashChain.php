<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hash-chained activity log (feature 13 / payment security 196–219).
 *
 * Every row written through record() stores the SHA-256 of the previous row plus its own fields
 * (prev_hash → entry_hash). Deleting or editing a row in the middle of the chain therefore breaks
 * verification. Chaining is switched on with the platform setting `security.audit_hash_chain`
 * (off by default so the live log keeps working exactly as before); verify() and rebuild() work
 * on the whole table either way.
 */
final class AuditHashChain
{
    /** Write one audit row (and link it into the chain when chaining is on). @param array<string,mixed> $row */
    public static function record(array $row, ?bool $forceChain = null): int
    {
        $chain = $forceChain ?? (bool)PlatformSettings::value('security', 'audit_hash_chain', false);
        $row['created_at'] = $row['created_at'] ?? now();
        $row['ip_address'] = $row['ip_address'] ?? request()->ip();
        $prev = $chain ? (string)(DB::table('audit_events')->orderByDesc('id')->value('entry_hash') ?? '') : null;
        $row['prev_hash'] = $prev;
        $row['entry_hash'] = self::hash($prev, $row);
        try {
            return (int)DB::table('audit_events')->insertGetId($row);
        } catch (Throwable) {
            // Column missing (migration not yet applied): write without chain columns.
            unset($row['prev_hash'], $row['entry_hash']);
            return (int)DB::table('audit_events')->insertGetId($row);
        }
    }

    /** Deterministic row hash: previous hash + the row's identifying content. */
    public static function hash(?string $prev, array|object $row): string
    {
        $r = (array)$row;
        $payload = implode('|', [
            (string)($prev ?? ''), (string)($r['reseller_id'] ?? ''), (string)($r['actor_id'] ?? ''), (string)($r['event'] ?? ''),
            (string)($r['subject_type'] ?? ''), (string)($r['subject_id'] ?? ''), (string)($r['metadata'] ?? ''), (string)($r['ip_address'] ?? ''),
            (string)($r['created_at'] ?? ''),
        ]);
        return hash('sha256', $payload);
    }

    /**
     * Verify the chain over all rows (optionally only rows that carry a hash).
     * @return array{checked:int, chained:int, broken:int, first_break:?int, ok:bool}
     */
    public static function verify(): array
    {
        $checked = 0; $chained = 0; $broken = 0; $firstBreak = null; $prev = '';
        foreach (DB::table('audit_events')->orderBy('id')->get() as $row) {
            $checked++;
            if ($row->entry_hash === null) { $prev = ''; continue; }
            $chained++;
            $expectedPrev = $prev; // the previous chained row's hash ('' for the first chained row)
            $hashOk = hash_equals((string)$row->entry_hash, self::hash((string)($row->prev_hash ?? ''), $row));
            $linkOk = (string)($row->prev_hash ?? '') === $expectedPrev;
            if (! $hashOk || ! $linkOk) { $broken++; $firstBreak ??= (int)$row->id; }
            $prev = (string)$row->entry_hash;
        }
        return ['checked' => $checked, 'chained' => $chained, 'broken' => $broken, 'first_break' => (int)($firstBreak ?? 0), 'ok' => $broken === 0];
    }

    /** Re-link every row (oldest first). Use after importing legacy rows or after a verified repair. */
    public static function rebuild(): int
    {
        $prev = ''; $n = 0;
        foreach (DB::table('audit_events')->orderBy('id')->get() as $row) {
            $hash = self::hash($prev, $row);
            DB::table('audit_events')->where('id', $row->id)->update(['prev_hash' => $prev, 'entry_hash' => $hash]);
            $prev = $hash; $n++;
        }
        return $n;
    }

    /** Verify the stored hash of one row (used by the activity-log page for a selected row). */
    public static function verifyRow(object $row): bool
    {
        if (empty($row->entry_hash)) { return false; }
        return hash_equals((string)$row->entry_hash, self::hash((string)($row->prev_hash ?? ''), $row));
    }
}
