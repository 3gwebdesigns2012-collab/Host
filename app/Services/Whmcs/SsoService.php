<?php

namespace App\Services\Whmcs;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Stateless SSO tokens: Laravel proves identity to WHMCS (and back) without
 * ever exposing credentials or a /whmcs path to the browser.
 *
 * Token = base64url(json payload) + "." + base64url(hmac_sha256(payload, secret))
 * payload: { "uid": <users.id>, "cid": <tblclients.ID|null>, "email": "...",
 *           "role": "user|admin", "exp": <unix>, "nonce": "..." }
 *
 * The WHMCS side of the handshake (session bootstrap from a validated token)
 * is wired once the imported source confirms the session internals
 * (tblsessions row format + cookie name) — see WHMCS-INTEGRATION.md Phase 3.
 */
class SsoService
{
    public function issue(User $user, string $role = 'user', int $ttlSeconds = 120): string
    {
        $secret = (string) config('whmcs.sso_secret');
        if ($secret === '') {
            throw new RuntimeException('WHMCS_SSO_SECRET is not configured.');
        }

        $payload = json_encode([
            'uid' => (int) $user->id,
            'cid' => $user->whmcs_client_id !== null ? (int) $user->whmcs_client_id : null,
            'email' => $user->email,
            'role' => $role,
            'exp' => CarbonImmutable::now()->addSeconds($ttlSeconds)->getTimestamp(),
            'nonce' => bin2hex(random_bytes(16)),
        ], JSON_UNESCAPED_SLASHES);

        $hmac = hash_hmac('sha256', $payload, $secret);

        return $this->b64($payload).'.'.$this->b64($hmac);
    }

    /**
     * @return array<string, mixed>|null null when invalid/expired/tampered
     */
    public function validate(string $token): ?array
    {
        $secret = (string) config('whmcs.sso_secret');
        if ($secret === '' || ! str_contains($token, '.')) {
            return null;
        }

        [$p, $s] = explode('.', $token, 2);
        $payload = @base64_decode(strtr($p, '-_', '+/'), true);
        $hmac = @base64_decode(strtr($s, '-_', '+/'), true);

        if ($payload === false || $hmac === false || ! hash_equals(hash_hmac('sha256', $payload, $secret), $hmac)) {
            return null;
        }

        $data = json_decode($payload, true);
        if (! is_array($data) || ! isset($data['exp']) || (int) $data['exp'] < time()) {
            return null;
        }

        return $data;
    }

    private function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
