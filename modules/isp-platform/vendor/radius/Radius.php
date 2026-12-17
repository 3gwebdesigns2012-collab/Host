<?php
/**
 * NetFlow ISP - Pure PHP RADIUS Helper (CoovaChilli & FreeRADIUS)
 * Zero dependencies. Supports RADIUS Disconnect-Request (RFC 3576 / RFC 5176 CoA)
 */

namespace NetFlow\Radius;

class RadiusClient {
    public static function disconnect(string $nasIp, int $port, string $secret, string $username): bool {
        // Build Disconnect-Request packet (Code 40)
        $identifier = random_int(1, 255);
        $authenticator = random_bytes(16);

        // Attribute 1: User-Name
        $attrUserName = chr(1) . chr(2 + strlen($username)) . $username;

        $length = 20 + strlen($attrUserName);
        $packetHeader = chr(40) . chr($identifier) . pack('n', $length) . $authenticator;

        // Calculate Request Authenticator: MD5(Code + ID + Length + 16 zero bytes + Attributes + Secret)
        $calcAuth = md5(chr(40) . chr($identifier) . pack('n', $length) . str_repeat("\0", 16) . $attrUserName . $secret, true);
        $packet = chr(40) . chr($identifier) . pack('n', $length) . $calcAuth . $attrUserName;

        $sock = @fsockopen("udp://{$nasIp}", $port, $errno, $errstr, 3);
        if (!$sock) {
            return false;
        }

        fwrite($sock, $packet);
        stream_set_timeout($sock, 3);
        $resp = fread($sock, 1024);
        fclose($sock);

        if ($resp && strlen($resp) >= 20) {
            $code = ord($resp[0]);
            return ($code === 41); // Disconnect-ACK
        }

        return false;
    }
}
