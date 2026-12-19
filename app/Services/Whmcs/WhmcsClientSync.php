<?php

namespace App\Services\Whmcs;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the shared-database WHMCS client record in step with the Laravel
 * user (single users identity — see WHMCS-INTEGRATION.md ownership map).
 *
 * WHMCS core owns the row contents of tblclients beyond identity fields;
 * we only ever ensure a row exists and mirrors identity (name/email), so
 * SSO and orders have a client to attach to. Fails soft when WHMCS is not
 * installed yet (tables absent).
 */
class WhmcsClientSync
{
    /**
     * Return the tblclients.ID for this user, creating/refreshing the row.
     * Null when WHMCS tables are unavailable.
     */
    public function sync(User $user): ?int
    {
        if (! $this->available()) {
            return null;
        }

        try {
            $existing = DB::table('tblclients')
                ->where('email', $user->email)
                ->value('id');

            $name = trim((string) ($user->name ?? ''));
            $parts = array_values(array_filter(explode(' ', $name), static fn (string $p): bool => $p !== ''));
            $first = $parts[0] ?? null;
            $rest = array_slice($parts, 1);
            $firstname = $first !== null && $first !== '' ? $first : 'Customer';
            $lastname = $rest !== [] ? implode(' ', $rest) : '-';

            if ($existing !== null) {
                DB::table('tblclients')
                    ->where('id', $existing)
                    ->update([
                        'firstname' => $firstname,
                        'lastname' => $lastname,
                    ]);

                return (int) $existing;
            }

            return DB::table('tblclients')->insertGetId([
                'firstname' => $firstname,
                'lastname' => $lastname,
                'email' => $user->email,
                'password' => bin2hex(random_bytes(16)), // random; login happens via SSO only
                'currency' => $this->defaultCurrencyId(),
                'datecreated' => now()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Fail soft: WHMCS schema varies by version — never break Laravel
            // auth/portal flows because a client mirror row could not be written.
            report($e);

            return null;
        }
    }

    private function defaultCurrencyId(): int
    {
        try {
            $value = DB::table('tblconfigs')->where('setting', 'Currency')->value('value');
            if ($value !== null && is_numeric($value)) {
                return (int) $value;
            }
        } catch (\Throwable) {
            // table missing or unreadable — fall through
        }

        return 1;
    }

    private function available(): bool
    {
        if (! config('whmcs.enabled', false)) {
            return false;
        }

        try {
            return DB::getSchemaBuilder()->hasTable('tblclients');
        } catch (\Throwable) {
            return false;
        }
    }
}
