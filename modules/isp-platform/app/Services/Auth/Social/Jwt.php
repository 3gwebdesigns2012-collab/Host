<?php
namespace App\Services\Auth\Social;

/**
 * The two JOSE operations social sign-in needs, with nothing but ext-openssl (no JWT package):
 *
 *   signEs256()    the "Sign in with Apple" client secret: a JWT signed with the team's .p8 key (ES256 = ECDSA P-256 + SHA-256).
 *   verifyRs256()  an Apple id_token against Apple's public keys (JWKS): RS256 = RSA PKCS#1 v1.5 + SHA-256.
 *
 * Both are pure functions of their arguments, so they are unit-testable without a framework.
 */
final class Jwt
{
    /** DER tag bytes. */
    private const TAG_INTEGER = 0x02;
    private const TAG_BIT_STRING = 0x03;
    private const TAG_OCTET_STRING = 0x04;
    private const TAG_SEQUENCE = 0x30;
    private const TAG_OID = 0x06;

    /** rsaEncryption (1.2.840.113549.1.1.1), the algorithm identifier of an RSA SubjectPublicKeyInfo. */
    private const OID_RSA_ENCRYPTION = "\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01";

    public static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @throws SocialAuthException when the text is not valid base64url. */
    public static function base64UrlDecode(string $text): string
    {
        $padded = strtr($text, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $bytes = base64_decode($padded, true);
        if ($bytes === false) { throw new SocialAuthException('A provider token is not valid base64url.'); }
        return $bytes;
    }

    /**
     * ES256-sign the claims with a PEM private key (PKCS#8 "BEGIN PRIVATE KEY" as Apple issues it, or SEC1).
     *
     * @param array<string,mixed> $claims
     * @throws SocialAuthException when the key cannot sign.
     */
    public static function signEs256(array $claims, string $privateKeyPem, string $keyId): string
    {
        $header = ['alg' => 'ES256', 'kid' => $keyId, 'typ' => 'JWT'];
        $input = self::base64UrlEncode(self::json($header)).'.'.self::base64UrlEncode(self::json($claims));
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) { throw new SocialAuthException('The private key is not a valid PEM key.'); }
        $der = '';
        if (! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) { throw new SocialAuthException('The private key could not sign the client secret.'); }
        return $input.'.'.self::base64UrlEncode(self::derToJose($der));
    }

    /**
     * Verify an RS256 JWT against a JWKS and return its claims. The algorithm is taken from the header and must be
     * RS256: "alg": "none" and algorithm confusion are refused.
     *
     * @param array<string,mixed> $jwks  {"keys": [ {"kty":"RSA","kid":"…","n":"…","e":"…"}, … ]}
     * @return array<string,mixed>
     * @throws SocialAuthException when the token is malformed, signed with another algorithm or key, or the signature does not verify.
     */
    public static function verifyRs256(string $jwt, array $jwks): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) { throw new SocialAuthException('A provider token is malformed.'); }
        $header = json_decode(self::base64UrlDecode($parts[0]), true);
        $claims = json_decode(self::base64UrlDecode($parts[1]), true);
        if (! is_array($header) || ! is_array($claims)) { throw new SocialAuthException('A provider token is malformed.'); }
        if (($header['alg'] ?? '') !== 'RS256') { throw new SocialAuthException('A provider token uses an unexpected signing algorithm.'); }
        $key = null;
        foreach (($jwks['keys'] ?? []) as $candidate) {
            if (is_array($candidate) && ($candidate['kty'] ?? '') === 'RSA' && (string)($candidate['kid'] ?? '') === (string)($header['kid'] ?? '')) { $key = $candidate; break; }
        }
        if ($key === null) { throw new SocialAuthException('No public key matches the provider token.'); }
        $publicKey = openssl_pkey_get_public(self::rsaJwkToPem($key));
        if ($publicKey === false) { throw new SocialAuthException('A public key could not be read.'); }
        $signature = self::base64UrlDecode($parts[2]);
        $verified = openssl_verify($parts[0].'.'.$parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) { throw new SocialAuthException('The provider token signature does not verify.'); }
        return $claims;
    }

    /**
     * Turn an RSA public JWK (n, e) into a PEM SubjectPublicKeyInfo openssl can verify with.
     *
     * @param array<string,mixed> $jwk
     * @throws SocialAuthException when the key material is missing.
     */
    public static function rsaJwkToPem(array $jwk): string
    {
        if (! isset($jwk['n'], $jwk['e'])) { throw new SocialAuthException('A public key is incomplete.'); }
        $modulus = self::derInteger(self::base64UrlDecode((string)$jwk['n']));
        $exponent = self::derInteger(self::base64UrlDecode((string)$jwk['e']));
        $rsaPublicKey = self::der(self::TAG_SEQUENCE, $modulus.$exponent);
        $algorithm = self::der(self::TAG_SEQUENCE, self::der(self::TAG_OID, self::OID_RSA_ENCRYPTION)."\x05\x00");
        $spki = self::der(self::TAG_SEQUENCE, $algorithm.self::der(self::TAG_BIT_STRING, "\x00".$rsaPublicKey));
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /**
     * ECDSA signatures are DER (SEQUENCE { INTEGER r, INTEGER s }); a JWS carries the raw r || s instead (64 bytes
     * for P-256). This converts DER to the JOSE form.
     *
     * @throws SocialAuthException when the signature is not a DER ECDSA pair of at most 32-byte integers.
     */
    public static function derToJose(string $der): string
    {
        $offset = 0;
        [$tag, $sequence] = self::readDer($der, $offset);
        if ($tag !== self::TAG_SEQUENCE) { throw new SocialAuthException('The signature is not a DER sequence.'); }
        $offset = 0;
        [$rTag, $r] = self::readDer($sequence, $offset);
        [$sTag, $s] = self::readDer($sequence, $offset);
        if ($rTag !== self::TAG_INTEGER || $sTag !== self::TAG_INTEGER) { throw new SocialAuthException('The signature is not a DER ECDSA pair.'); }
        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");
        if (strlen($r) > 32 || strlen($s) > 32) { throw new SocialAuthException('The signature is not a P-256 ECDSA pair.'); }
        return str_pad($r, 32, "\x00", STR_PAD_LEFT).str_pad($s, 32, "\x00", STR_PAD_LEFT);
    }

    /**
     * The inverse of derToJose(): the raw r || s of a JWS as DER, so openssl_verify() can check an ES256 signature.
     *
     * @throws SocialAuthException when the signature is not 64 bytes.
     */
    public static function joseToDer(string $signature): string
    {
        if (strlen($signature) !== 64) { throw new SocialAuthException('The signature is not a P-256 ECDSA pair.'); }
        return self::der(self::TAG_SEQUENCE, self::derInteger(substr($signature, 0, 32)).self::derInteger(substr($signature, 32)));
    }

    /** @param array<string,mixed> $value */
    private static function json(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) { throw new SocialAuthException('The token payload could not be encoded.'); }
        return $json;
    }

    /** One DER element: [tag, value]. */
    private static function readDer(string $der, int &$offset): array
    {
        if (strlen($der) < $offset + 2) { throw new SocialAuthException('A DER element is truncated.'); }
        $tag = ord($der[$offset++]);
        $length = ord($der[$offset++]);
        if ($length & 0x80) {
            $count = $length & 0x7F;
            if ($count === 0 || $count > 4 || strlen($der) < $offset + $count) { throw new SocialAuthException('A DER length is invalid.'); }
            $length = 0;
            while ($count-- > 0) { $length = ($length << 8) | ord($der[$offset++]); }
        }
        if (strlen($der) < $offset + $length) { throw new SocialAuthException('A DER element is truncated.'); }
        $value = substr($der, $offset, $length);
        $offset += $length;
        return [$tag, $value];
    }

    private static function der(int $tag, string $body): string
    {
        $length = strlen($body);
        if ($length < 0x80) { return chr($tag).chr($length).$body; }
        $bytes = '';
        while ($length > 0) { $bytes = chr($length & 0xFF).$bytes; $length >>= 8; }
        return chr($tag).chr(0x80 | strlen($bytes)).$bytes.$body;
    }

    /** A DER INTEGER is signed and minimal: no leading zero bytes unless one is needed to keep it positive. */
    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') { $bytes = "\x00"; }
        if (ord($bytes[0]) & 0x80) { $bytes = "\x00".$bytes; }
        return self::der(self::TAG_INTEGER, $bytes);
    }
}
