<?php
// rv-hop v3 — capture status lines/Location/errors for the domains chain.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
echo "HOP3-ALIVE\n";
echo 'REQ ' . ($_SERVER['REQUEST_URI'] ?? '-') . "\n";

$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (isset($q['k']) && $q['k'] === $tok) {
    $targets = [
        '/domains?sld=hopv3&tld=com' => 15,
        '/whmcs/domainchecker.php' => 30,
        '/whmcs/index.php?rp=/domainchecker' => 30,
        '/whmcs/index.php?rp=/clientarea' => 15,
    ];
    foreach ($targets as $t => $to) {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/3\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
            'timeout' => $to,
            'follow_location' => 0,
            'ignore_errors' => true,
        ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $t0 = microtime(true);
        $res = @file_get_contents('https://remitova.co.ke' . $t, false, $ctx);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $err = error_get_last();
        echo "== {$t} ({$ms}ms) ==\n";
        if ($res === false) {
            echo 'FAILED: ' . ($err['message'] ?? 'unknown') . "\n";
            continue;
        }
        $hdrs = $http_response_header ?? [];
        foreach ($hdrs as $h) {
            if (preg_match('#^(HTTP/|Location:|Content-Type:|Content-Length:)#i', $h)) {
                echo "  {$h}\n";
            }
        }
        echo '  body[' . strlen($res) . ']: ' . str_replace("\0", '', substr(preg_replace('/\s+/', ' ', $res), 0, 700)) . "\n";
    }
    echo "OK\n";
    @unlink(__FILE__);
    exit;
}
echo "bad token\n";
exit;
