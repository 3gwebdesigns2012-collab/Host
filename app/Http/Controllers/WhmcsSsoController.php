<?php

namespace App\Http\Controllers;

use App\Services\Whmcs\SsoService;
use App\Services\Whmcs\WhmcsClientSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Laravel -> WHMCS SSO handoff (one login, no /whmcs navigation).
 *
 * The browser always stays on root-based URLs: we mint a short-lived HMAC
 * token for the already-authenticated Laravel user and redirect to the
 * configured ROOT entry point (WHMCS-side handler lands with the imported
 * source — see WHMCS-INTEGRATION.md §4). Until that handler exists the
 * endpoints soft-land back on Laravel with a notice instead of 404ing.
 */
class WhmcsSsoController extends Controller
{
    public function __construct(
        private SsoService $sso,
        private WhmcsClientSync $clientSync,
    ) {}

    /**
     * Client SSO: GET /account/whmcs (auth) -> WHMCS client area.
     *
     * Transparent form-POST auto-login: WHMCS's public login endpoint
     * (root-mounted /login.php) accepts username+password with no CSRF token
     * (verified against templates/remitova/login.tpl), so we mint a tiny
     * auto-submitting form carrying the mirrored credential — the user lands
     * in WHMCS with zero typing and no /whmcs URL ever shown.
     */
    public function client(Request $request)
    {
        $user = $request->user();

        if (! config('whmcs.enabled', false)) {
            return redirect()->route('account.profile')
                ->with('status', 'The billing panel is not available yet.');
        }

        try {
            // Ensure the mirrored tblclients row exists so WHMCS has an
            // identity to attach the session to (single users table rule).
            $clientId = $this->clientSync->sync($user);
            if ($clientId !== null && (int) $user->whmcs_client_id !== $clientId) {
                $user->forceFill(['whmcs_client_id' => $clientId])->saveQuietly();
            }
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('account.profile')
                ->with('status', 'Could not start a billing session — please retry shortly.');
        }

        $password = $user->whmcs_password;
        if ($clientId === null || $password === null || $password === '') {
            // WHMCS tables not installed yet (or mirror failed) — fail soft,
            // no /whmcs URL, no error page.
            return redirect()->route('account.profile')
                ->with('status', 'The billing panel is coming up — please retry shortly.');
        }

        return view('account.whmcs-sso', [
            'action' => '/login.php',
            'email' => (string) $user->email,
            'password' => (string) $password,
        ]);
    }

    /**
     * Admin straight-SSO: GET /admin/billing (role middleware) -> WHMCS admin.
     * Admins never navigate to a folder; this is the only entry.
     */
    public function admin(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! config('whmcs.enabled', false) || ! config('whmcs.admin_sso', true)) {
            return redirect()->route('admin.dashboard')
                ->with('status', 'The billing panel is not available yet.');
        }

        $entry = (string) config('whmcs.admin_sso_entry', '');
        if ($entry === '') {
            return redirect()->route('admin.dashboard')
                ->with('status', 'The billing panel is coming up — please retry shortly.');
        }

        try {
            $token = $this->sso->issue($user, 'admin');
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.dashboard')
                ->with('status', 'Could not start a billing session — please retry shortly.');
        }

        return redirect($this->appendQuery($entry, ['sso_token' => $token]));
    }

    private function appendQuery(string $entry, array $params): string
    {
        $separator = str_contains($entry, '?') ? '&' : '?';

        return $entry.$separator.http_build_query($params);
    }
}
