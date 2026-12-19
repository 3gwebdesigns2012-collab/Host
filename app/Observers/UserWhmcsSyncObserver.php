<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Whmcs\WhmcsClientSync;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mirrors every Laravel user into WHMCS tblclients (identity only) so the
 * shared-database integration keeps ONE user record per email — the rule
 * from WHMCS-INTEGRATION.md §3: Laravel is the only place users are
 * created; tblclients is a mirror, never a second registration surface.
 *
 * Fails soft everywhere: pre-install (no WHMCS tables) or on any DB error
 * the user flow must continue untouched.
 */
class UserWhmcsSyncObserver
{
    public function __construct(private WhmcsClientSync $sync) {}

    public function created(User $user): void
    {
        $this->mirror($user);
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged(['name', 'email'])) {
            $this->mirror($user);
        }
        // Password pushes are intentionally absent: WHMCS access for mirrored
        // users happens exclusively via SSO (§4) — tblclients.password stays
        // the random value written at creation and is never a login path.
    }

    private function mirror(User $user): void
    {
        if (! config('whmcs.enabled', false)) {
            return;
        }

        try {
            $clientId = $this->sync->sync($user);
            if ($clientId !== null && (int) $user->whmcs_client_id !== $clientId) {
                // saveQuietly: no observer recursion, no extra model events.
                $user->forceFill(['whmcs_client_id' => $clientId])->saveQuietly();
            }
        } catch (Throwable $e) {
            Log::warning('WHMCS client mirror failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
