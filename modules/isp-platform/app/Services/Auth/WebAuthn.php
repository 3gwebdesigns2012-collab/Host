<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * WebAuthn / FIDO2 (AM.157): hardware keys as an opt-in second factor for administrators.
 *
 * Implements the parts of the W3C WebAuthn Level 2 specification this console needs with OpenSSL only:
 * registration (attestation "none" and "packed" self/certificate attestations, ES256 and RS256 keys) and
 * assertion (signature over authenticatorData || SHA-256(clientDataJSON) with the stored public key).
 * RP ID is the request host; origin must be https (or localhost for development). Credentials live in
 * webauthn_credentials with the public key PEM and the stored signature counter.
 */
final class WebAuthn
{
    public const ES256 = -7;
    public const RS256 = -257;

    public static function b64url(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
    public static function unb64url(string $s): string { $s = strtr($s, '-_', '+/'); return (string) base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

    public static function rpId(string $host): string
    {
        $host = strtolower(preg_replace('/:\d+$/', '', $host) ?? $host);
        return $host === 'localhost' || $host === '127.0.0.1' ? 'localhost' : $host;
    }

    /** @return array{challenge:string, rp:array, user:array, pubKeyCredParams:array, timeout:int, authenticatorSelection:array, attestation:string} */
    public static function registrationOptions(int $userId, string $email, string $name, string $host): array
    {
        $challenge = self::b64url(random_bytes(32));
        Cache::put('webauthn:reg:'.$userId, $challenge, now()->addMinutes(5));
        return [
            'challenge' => $challenge,
            'rp' => ['id' => self::rpId($host), 'name' => (string) config('app.name')],
            'user' => ['id' => self::b64url((string) $userId), 'name' => $email, 'displayName' => $name],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => self::ES256], ['type' => 'public-key', 'alg' => self::RS256]],
            'timeout' => 60000,
            'authenticatorSelection' => ['userVerification' => 'preferred', 'residentKey' => 'preferred'],
            'attestation' => 'none',
        ];
    }

    /**
     * @param array{id?:string, rawId?:string, response?:array{clientDataJSON?:string, attestationObject?:string}} $response
     * @return array{credential_id:string, public_key:string, sign_count:int, transports:string, aaguid:string, attestation:string}
     */
    public static function verifyRegistration(int $userId, array $response, string $host): array
    {
        $expected = (string) Cache::pull('webauthn:reg:'.$userId, '');
        if ($expected === '') { throw new RuntimeException('The registration challenge expired. Start again.'); }
        $credentialId = self::unb64url((string) ($response['id'] ?? $response['rawId'] ?? ''));
        if ($credentialId === '') { throw new RuntimeException('The browser did not return a credential id.'); }
        $clientData = (string) ($response['response']['clientDataJSON'] ?? '');
        $attestation = (string) ($response['response']['attestationObject'] ?? '');
        if ($clientData === '' || $attestation === '') { throw new RuntimeException('The browser did not return an attestation object.'); }
        $client = json_decode(self::unb64url($clientData), true) ?: [];
        if (($client['type'] ?? '') !== 'webauthn.create') { throw new RuntimeException('Unexpected client data type.'); }
        if (! hash_equals($expected, (string) ($client['challenge'] ?? ''))) { throw new RuntimeException('Challenge mismatch.'); }
        self::assertOrigin((string) ($client['origin'] ?? ''), $host);
        $att = self::cbor(self::unb64url($attestation));
        if (! is_array($att) || ! isset($att['authData']) || ! is_string($att['authData'])) { throw new RuntimeException('Malformed attestation object.'); }
        $authData = $att['authData']; $rpId = self::rpId($host);
        if (! hash_equals(hash('sha256', $rpId, true), substr($authData, 0, 32))) { throw new RuntimeException('The key was created for a different site.'); }
        $flags = ord($authData[32]);
        if (! ($flags & 0x01) || ! ($flags & 0x40)) { throw new RuntimeException('User presence or attested credential data missing.'); }
        $signCount = unpack('N', substr($authData, 33, 4))[1];
        $offset = 37; $aaguid = bin2hex(substr($authData, $offset, 16)); $offset += 16;
        $len = unpack('n', substr($authData, $offset, 2))[1]; $offset += 2;
        $storedId = substr($authData, $offset, $len); $offset += $len;
        if (! hash_equals($storedId, $credentialId)) { throw new RuntimeException('Credential id mismatch.'); }
        $cose = self::cbor(substr($authData, $offset));
        if (! is_array($cose)) { throw new RuntimeException('Malformed COSE key.'); }
        $alg = (int) ($cose[3] ?? 0); $pem = self::coseToPem($cose, $alg);
        $signed = $authData.hash('sha256', self::unb64url($clientData), true);
        $fmt = (string) ($att['fmt'] ?? 'none'); $stmt = (array) ($att['attStmt'] ?? []);
        if ($fmt === 'packed') {
            $sig = (string) ($stmt['sig'] ?? ''); $sigAlg = (int) ($stmt['alg'] ?? $alg);
            $keyPem = $pem;
            if (! empty($stmt['x5c'][0]) && is_string($stmt['x5c'][0])) {
                $cert = openssl_x509_read(self::pem('CERTIFICATE', $stmt['x5c'][0]));
                $pub = $cert ? openssl_pkey_get_public($cert) : false;
                if (! $pub) { throw new RuntimeException('Attestation certificate unreadable.'); }
                $keyPem = (string) $pub['key'];
            }
            if ($sig === '' || ! self::verifySignature($sigAlg, $keyPem, $signed, $sig)) { throw new RuntimeException('Attestation signature did not verify.'); }
        } elseif ($fmt !== 'none') { throw new RuntimeException('Attestation format "'.$fmt.'" is not supported; use a key that produces "none" or "packed".'); }
        return ['credential_id' => self::b64url($credentialId), 'public_key' => $pem, 'sign_count' => (int) $signCount, 'transports' => implode(',', array_map('strval', (array) ($response['response']['transports'] ?? []))), 'aaguid' => $aaguid, 'attestation' => $fmt, 'alg' => $alg];
    }

    /** @param array<int, object> $credentials rows from webauthn_credentials */
    public static function assertionOptions(array $credentials, string $host): array
    {
        $challenge = self::b64url(random_bytes(32));
        Cache::put('webauthn:assert:'.hash('sha256', $challenge), $challenge, now()->addMinutes(5));
        return ['challenge' => $challenge, 'rpId' => self::rpId($host), 'allowCredentials' => array_values(array_map(static fn ($c) => ['type' => 'public-key', 'id' => (string) $c->credential_id], $credentials)), 'userVerification' => 'preferred', 'timeout' => 60000];
    }

    /**
     * @param array{id?:string, response?:array{clientDataJSON?:string, authenticatorData?:string, signature?:string}} $response
     * @return array{ok:bool, sign_count:int, user_verified:bool, error?:string}
     */
    public static function verifyAssertion(object $credential, array $response, string $host, string $expectedChallenge = ''): array
    {
        $credentialId = self::unb64url((string) ($response['id'] ?? ''));
        if (! hash_equals(self::unb64url((string) $credential->credential_id), $credentialId)) { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'credential_mismatch']; }
        $clientData = self::unb64url((string) ($response['response']['clientDataJSON'] ?? ''));
        $authData = self::unb64url((string) ($response['response']['authenticatorData'] ?? ''));
        $signature = self::unb64url((string) ($response['response']['signature'] ?? ''));
        if ($clientData === '' || strlen($authData) < 37 || $signature === '') { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'incomplete_response']; }
        $client = json_decode($clientData, true) ?: [];
        if (($client['type'] ?? '') !== 'webauthn.get') { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'unexpected_type']; }
        $challenge = (string) ($client['challenge'] ?? '');
        if ($expectedChallenge !== '' && ! hash_equals($expectedChallenge, $challenge)) { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'challenge_mismatch']; }
        if (Cache::pull('webauthn:assert:'.hash('sha256', $challenge)) === null) { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'challenge_expired']; }
        self::assertOrigin((string) ($client['origin'] ?? ''), $host);
        if (! hash_equals(hash('sha256', self::rpId($host), true), substr($authData, 0, 32))) { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'rp_mismatch']; }
        $flags = ord($authData[32]); $signCount = unpack('N', substr($authData, 33, 4))[1];
        $signed = $authData.hash('sha256', $clientData, true);
        $alg = (int) ($credential->alg ?? self::ES256);
        if (! self::verifySignature($alg, (string) $credential->public_key, $signed, $signature)) { return ['ok' => false, 'sign_count' => 0, 'user_verified' => false, 'error' => 'signature_invalid']; }
        if ($signCount > 0 && $signCount <= (int) $credential->sign_count) { return ['ok' => false, 'sign_count' => $signCount, 'user_verified' => false, 'error' => 'sign_count_regressed']; }
        return ['ok' => true, 'sign_count' => $signCount, 'user_verified' => (bool) ($flags & 0x04)];
    }

    public static function assertOrigin(string $origin, string $host): void
    {
        $expected = 'https://'.$host; $local = in_array(self::rpId($host), ['localhost', '127.0.0.1'], true) ? 'http://'.$host : null;
        if ($origin !== $expected && $origin !== $local && ! preg_match('#^https://[a-z0-9.-]+\.'.preg_quote($host, '#').'$#', $origin)) { throw new RuntimeException('Origin mismatch: '.$origin); }
    }

    public static function verifySignature(int $alg, string $pem, string $data, string $signature): bool
    {
        if (! in_array($alg, [self::ES256, self::RS256], true)) { return false; }
        $key = openssl_pkey_get_public($pem);
        if (! $key) { return false; }
        try { return openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1; } catch (Throwable) { return false; }
    }

    /** COSE key map -> SubjectPublicKeyInfo PEM (EC2 P-256 and RSA). */
    public static function coseToPem(array $cose, int $alg): string
    {
        $kty = (int) ($cose[1] ?? 0);
        if ($kty === 2) {
            $x = (string) ($cose[-2] ?? ''); $y = (string) ($cose[-3] ?? '');
            if (strlen($x) !== 32 || strlen($y) !== 32) { throw new RuntimeException('Only P-256 keys are supported.'); }
            $algId = self::der(0x30, self::der(0x06, hex2bin('2a8648ce3d0201')).self::der(0x06, hex2bin('2a8648ce3d030107')));
            $bit = self::der(0x03, "\x00\x04".$x.$y);
            return self::pem('PUBLIC KEY', self::der(0x30, $algId.$bit));
        }
        if ($kty === 3) {
            $n = (string) ($cose[-1] ?? ''); $e = (string) ($cose[-2] ?? '');
            $algId = self::der(0x30, self::der(0x06, hex2bin('2a864886f70d010101')).self::der(0x05, ''));
            $rsa = self::der(0x30, self::der(0x02, self::uint($n)).self::der(0x02, self::uint($e)));
            return self::pem('PUBLIC KEY', self::der(0x30, $algId.self::der(0x03, "\x00".$rsa)));
        }
        throw new RuntimeException('Unsupported COSE key type '.$kty.'.');
    }

    private static function uint(string $bytes): string { return (ord($bytes[0]) & 0x80) ? "\x00".$bytes : $bytes; }
    private static function der(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 128) { return chr($tag).chr($len).$content; }
        $l = ''; $n = $len; while ($n > 0) { $l = chr($n & 0xFF).$l; $n >>= 8; }
        return chr($tag).chr(0x80 | strlen($l)).$l.$content;
    }
    private static function pem(string $label, string $der): string { return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n"; }

    /** Minimal CBOR decoder (major types 0-7, definite lengths). @return mixed */
    public static function cbor(string $data, int &$offset = 0)
    {
        if ($offset >= strlen($data)) { throw new RuntimeException('CBOR truncated.'); }
        $b = ord($data[$offset++]); $major = $b >> 5; $info = $b & 0x1F;
        $uint = static function (int $info) use (&$offset, $data): int {
            if ($info < 24) { return $info; }
            $bytes = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new RuntimeException('CBOR: indefinite lengths are not supported.') };
            $v = 0; for ($i = 0; $i < $bytes; $i++) { $v = ($v << 8) | ord($data[$offset++]); }
            return $v;
        };
        switch ($major) {
            case 0: return $uint($info);
            case 1: return -1 - $uint($info);
            case 2: $len = $uint($info); $s = substr($data, $offset, $len); $offset += $len; return $s;
            case 3: $len = $uint($info); $s = substr($data, $offset, $len); $offset += $len; return $s;
            case 4: $len = $uint($info); $out = []; for ($i = 0; $i < $len; $i++) { $out[] = self::cbor($data, $offset); } return $out;
            case 5: $len = $uint($info); $out = []; for ($i = 0; $i < $len; $i++) { $k = self::cbor($data, $offset); $out[$k] = self::cbor($data, $offset); } return $out;
            case 6: self::cbor($data, $offset); return null;
            default:
                if ($info < 20) { return $info; }
                if ($info === 20) { return false; } if ($info === 21) { return true; } if ($info >= 22) { return null; }
                $bytes = match ($info) { 25 => 2, 26 => 4, 27 => 8, default => 0 };
                $offset += $bytes; return null;
        }
    }

    /** Credentials an administrator may use to sign in. @return array<int, object> */
    public static function credentialsFor(int $userId): array
    {
        try { return DB::table('webauthn_credentials')->whereNull('deleted_at')->where('admin_user_id', $userId)->orderBy('id')->get()->all(); } catch (Throwable) { return []; }
    }
}
