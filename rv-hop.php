<?php
// rv-hop v2 — loopback tracer.
// Any hit -> 200 "HOP2-ALIVE" marker (deploy liveness check).
// ?k=<token> -> server-side HTTP trace of the domains chain, then self-delete.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');

if (!function_exists('getallheaders')) {
    function getallheaders() {
        $h = [];
        foreach ($_SERVER as $k => $v) {
            if (strpos($k, 'HTTP_') === 0) {
                $h[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))))] = $v;
            }
        }
        return $h;
    }
}

$env = $_SERVER;
$hdrs = getallheaders();
echo "HOP2-ALIVE\n";
echo 'REQ ' . ($env['REQUEST_METHOD'] ?? '-') . ' ' . ($env['REQUEST_URI'] ?? '-') . ' host=' . ($env['HTTP_HOST'] ?? '-') . "\n";
foreach ($hdrs as $n => $v) {
    if (in_array(strtolower($n), ['host', 'user-agent', 'referer', 'x-forwarded-proto', 'x-forwarded-for'], true)) {
        echo "  H $n: $v\n";
    }
}

$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (isset($q['k']) && $q['k'] === $tok) {
    $host = $env['HTTP_HOST'] ?? 'remitova.co.ke';
    $https = (isset($env['HTTPS']) && filter_var($env['HTTPS'], FILTER_VALIDATE_BOOLEAN))
        || (($env['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $base = $https ? 'https' : 'http';
    $ip = $env['REMOTE_ADDR'] ?? '';
    if (strpos($ip, '::ffff:') === 0) {
        $ip = substr($ip, 7);
    }

    $targets = [
        '/domains?sld=hopv2test&tld=com',
        '/domains?sld=hopv2test&tld=com.ke',
        '/whmcs/domainchecker.php',
    ];
    foreach ($targets as $t) {
        $out = '';
        $how = '';
        // Primary: HTTP wrapper (survives disabled sockets; no fatal if wrapper off -> false).
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => "Host: {$host}\r\nUser-Agent: rv-hop/2\r\nX-Forwarded-Proto: {$base}\r\nX-Forwarded-For: {$ip}\r\nConnection: close\r\n",
            'timeout' => 8,
            'follow_location' => 0,
            'ignore_errors' => true,
        ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $res = @file_get_contents('https://remitova.co.ke' . $t, false, $ctx);
        if ($res !== false && $res !== '') {
            $out = $res;
            $how = 'http-wrapper';
        } elseif (function_exists('fsockopen')) {
            $hop = @fsockopen($ip, 80, $e, $m, 6);
            if ($hop) {
                $req = "GET {$t} HTTP/1.1\r\nHost: {$host}\r\nUser-Agent: rv-hop/2\r\nX-Forwarded-Proto: {$base}\r\nConnection: close\r\n\r\n";
                @fwrite($hop, $req);
                stream_set_timeout($hop, 6);
                $raw = '';
                $hdrDone = false;
                while (($l = fgets($hop)) !== false) {
                    $raw .= $l;
                    if (!$hdrDone && ($l === "\r\n" || $l === "\n")) {
                        $hdrDone = true;
                    }
                    if (strlen($raw) > 12000) {
                        break;
                    }
                }
                @fclose($hop);
                $out = $raw;
                $how = 'fsockopen';
            } else {
                $how = 'fsockopen-failed:' . ($m ?? '');
            }
        } else {
            $how = 'no-transport';
        }
        echo "== HOP {$t} via {$how} ==\n";
        echo str_replace("\0", '', substr($out, 0, 3500)) . "\n";
        if ($out === '' || $out === null) {
            echo "(empty response)\n";
        }
    }
    echo "OK\n";
    @unlink(__FILE__);
    exit;
}
http_response_code(200);
echo "bad token - pass k={$tok} to trace\n";
exit;
