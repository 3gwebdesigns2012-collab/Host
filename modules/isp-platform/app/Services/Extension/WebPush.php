<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Minimal Web Push sender (RFC 8291 aes128gcm payload, RFC 8292 VAPID) for the customer portal push (AO.211) and
 * the reseller push action (AO.210). No third-party package: P-256 ECDH and AES-128-GCM come from OpenSSL. Keys are
 * read from the environment only (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY, base64url of the raw points); without them
 * every send answers honestly with "vapid_not_configured" so the UI can say why nothing arrived.
 */
final class WebPush
{
    private static function b64d(string $s): string
    {
        $s = strtr(trim($s), '-_', '+/');
        return (string) base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    public static function b64url(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }

    public static function configured(): bool { return self::keys() !== null; }

    /** @return array{public:string, private:string, subject:string}|null */
    private static function keys(): ?array
    {
        $pub = (string) (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['VAPID_PUBLIC_KEY'] ?? ''));
        $priv = (string) (getenv('VAPID_PRIVATE_KEY') ?: ($_ENV['VAPID_PRIVATE_KEY'] ?? ''));
        if ($pub === '' || $priv === '') { return null; }
        return ['public' => self::b64d($pub), 'private' => self::b64d($priv), 'subject' => (string) (getenv('VAPID_SUBJECT') ?: ($_ENV['VAPID_SUBJECT'] ?? 'mailto:hello@netbill.co.ke'))];
    }

    /** Generate a fresh P-256 pair for the admin "Push keys" field (returns base64url strings). */
    public static function generateKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1']) ?: openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $d = openssl_pkey_get_details($key);
        return ['public_key' => self::b64url("\x04".$d['ec']['x'].$d['ec']['y']), 'private_key' => self::b64url($d['ec']['d'])];
    }

    /** RFC 5869 HKDF-SHA256 (extract with $salt, expand with $info). */
    private static function hkdf(string $salt, string $ikm, string $info, int $length): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $out = ''; $t = ''; $i = 1;
        while (strlen($out) < $length) { $t = hash_hmac('sha256', $t.$info.chr($i), $prk, true); $out .= $t; $i++; }
        return substr($out, 0, $length);
    }

    /** Uncompressed P-256 point (65 bytes) -> PEM SubjectPublicKeyInfo so OpenSSL can run ECDH against it. */
    private static function pointToPem(string $point): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$point;
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** Raw 32-byte P-256 private scalar -> PEM EC private key (RFC 5915 without the optional public point). */
    private static function scalarToPem(string $d): string
    {
        if (strlen($d) !== 32) { throw new \RuntimeException('Invalid VAPID private key (expected the base64url raw P-256 scalar).'); }
        $key = openssl_pkey_new(['private_key' => hex2bin('30310201010420').$d.hex2bin('a00a06082a8648ce3d030107'), 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (! $key) { throw new \RuntimeException('Invalid VAPID private key.'); }
        return (string) openssl_pkey_get_details($key)['key'];
    }

    /** DER ECDSA-Sig-Value -> 64-byte r||s. */
    private static function derToRaw(string $der): string
    {
        $i = 0;
        if (ord($der[$i]) !== 0x30) { throw new \RuntimeException('Bad signature.'); } $i++;
        $i++; $i++; // total length, sequence tag of r
        $rl = ord($der[$i]); $i++; $r = substr($der, $i, $rl); $i += $rl; $r = ltrim($r, "\x00");
        $i++; $sl = ord($der[$i]); $i++; $s = substr($der, $i, $sl); $s = ltrim($s, "\x00");
        return str_pad($r, 32, "\x00", STR_PAD_LEFT).str_pad($s, 32, "\x00", STR_PAD_LEFT);
    }

    /**
     * @param array{title:string, body:string, url?:string, tag?:string} $payload
     * @return array{ok:bool, status?:int, reason?:string}
     */
    public static function send(string $endpoint, string $p256dh, string $auth, array $payload, int $ttl = 3600): array
    {
        $keys = self::keys();
        if (! $keys) { return ['ok' => false, 'reason' => 'vapid_not_configured']; }
        $u = parse_url($endpoint);
        if (! $u || ($u['scheme'] ?? '') !== 'https' || empty($u['host'])) { return ['ok' => false, 'reason' => 'bad_endpoint']; }
        $origin = 'https://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : '');
        try {
            $uaPoint = self::b64d($p256dh); $uaPoint = strlen($uaPoint) === 65 ? $uaPoint : (strlen($uaPoint) === 64 ? "\x04".$uaPoint : throw new \RuntimeException('Bad p256dh key.'));
            $authSecret = self::b64d($auth); if ($authSecret === '') { throw new \RuntimeException('Bad auth key.'); }
            $local = openssl_pkey_new(['curve_name' => 'prime256v1']); $ld = openssl_pkey_get_details($local);
            $localPoint = "\x04".$ld['ec']['x'].$ld['ec']['y'];
            $shared = openssl_pkey_derive(self::pointToPem($uaPoint), $local);
            if ($shared === false) { throw new \RuntimeException('ECDH failed.'); }
            $ikm = self::hkdf($authSecret, $shared, 'WebPush: info'."\x00".$uaPoint.$localPoint, 32);
            $salt = random_bytes(16);
            $cek = self::hkdf($salt, $ikm, 'Content-Encoding: aes128gcm'."\x00", 16);
            $nonce = self::hkdf($salt, $ikm, 'Content-Encoding: nonce'."\x00", 12);
            $plain = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\x02";
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
            if ($cipher === false) { throw new \RuntimeException('Encryption failed.'); }
            $body = $salt.pack('N', 4096)."\x00".$cipher.$tag;
            $header = self::b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_UNESCAPED_SLASHES));
            $claims = self::b64url(json_encode(['aud' => $origin, 'exp' => time() + 43200, 'sub' => $keys['subject']], JSON_UNESCAPED_SLASHES));
            $vapidKey = openssl_pkey_get_private(self::scalarToPem($keys['private']));
            $sig = ''; openssl_sign($header.'.'.$claims, $sig, $vapidKey, OPENSSL_ALGO_SHA256);
            $jwt = $header.'.'.$claims.'.'.self::b64url(self::derToRaw($sig));
            $headers = ['Authorization' => 'vapid t='.$jwt.', k='.self::b64url($keys['public']), 'TTL' => (string) $ttl, 'Urgency' => 'normal', 'Content-Encoding' => 'aes128gcm'];
            if (! empty($payload['tag'])) { $headers['Topic'] = substr(self::b64url((string) $payload['tag']), 0, 32); }
            $res = Http::withBody($body, 'application/octet-stream')->withHeaders($headers)->timeout(8)->post($endpoint);
            $status = $res->status();
            if ($status >= 200 && $status < 300) { return ['ok' => true, 'status' => $status]; }
            if ($status === 404 || $status === 410) { return ['ok' => false, 'status' => $status, 'reason' => 'gone']; }
            if ($status === 429) { return ['ok' => false, 'status' => $status, 'reason' => 'rate_limited']; }
            return ['ok' => false, 'status' => $status, 'reason' => $status === 403 ? 'vapid_rejected' : 'push_failed'];
        } catch (Throwable $e) {
            Log::info('webpush: '.$e->getMessage());
            return ['ok' => false, 'reason' => 'error:'.class_basename($e)];
        }
    }
}
