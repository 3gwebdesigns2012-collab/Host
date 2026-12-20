<?php
// rv-hop v6 — follow redirect chains for the domain-search flow (max 6 hops).
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
echo "HOP6-ALIVE\n";
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) { echo "bad token\n"; exit; }

function hop_get($url, $timeout = 15) {
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/6\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
        'timeout' => $timeout,
        'follow_location' => 0,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $t0 = microtime(true);
    $res = @file_get_contents($url, false, $ctx);
    $ms = (int) round((microtime(true) - $t0) * 1000);
    $status = 0; $loc = '';
    foreach (($http_response_header ?? []) as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $status = (int) $m[1]; }
        if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); }
    }
    if ($res === false && $status === 0) {
        $e = error_get_last();
        return ['err' => ($e['message'] ?? 'unknown'), 'ms' => $ms];
    }
    return ['status' => $status, 'loc' => $loc, 'body' => (string) $res, 'ms' => $ms];
}

function chain($start, $maxHops = 6) {
    $url = $start;
    for ($i = 0; $i < $maxHops; $i++) {
        $r = hop_get($url);
        if (isset($r['err'])) { echo "  hop{$i} {$url} FAILED {$r['err']} ({$r['ms']}ms)\n"; return; }
        echo "  hop{$i} {$url} -> {$r['status']} ({$r['ms']}ms)" . ($r['loc'] !== '' ? " loc={$r['loc']}" : '') . "\n";
        if ($r['status'] >= 300 && $r['status'] < 400 && $r['loc'] !== '') {
            $loc = $r['loc'];
            if (strpos($loc, 'http') === 0) { $url = $loc; }
            elseif (strpos($loc, '/') === 0) { $url = 'https://remitova.co.ke' . $loc; }
            else { $url = preg_replace('#/[^/]*$#', '/' . $loc, $url); }
            continue;
        }
        // terminal
        $title = '';
        if (preg_match('/<title>([^<]*)<\/title>/i', $r['body'], $m)) $title = trim($m[1]);
        echo "  FINAL len=" . strlen($r['body']) . " title={$title}\n";
        foreach (['exampletest123', 'Could not load', 'domainchecker', 'name="query"', 'name="sld"', 'Check Availability', 'Search Domains', 'Register Domain', 'domain search'] as $mk) {
            if (stripos($r['body'], $mk) !== false) echo "  HAS: {$mk}\n";
        }
        if (preg_match_all('/<form[^>]*>/i', $r['body'], $m)) echo '  forms: ' . implode(' | ', array_slice($m[0], 0, 5)) . "\n";
        return;
    }
    echo "  (max hops)\n";
}

$targets = [
    'https://remitova.co.ke/cart.php?a=add&domain=register&query=exampletest123',
    'https://remitova.co.ke/whmcs/index.php?rp=/store&query=exampletest123&a=add&domain=register',
];
foreach ($targets as $t) {
    echo "== CHAIN {$t} ==\n";
    chain($t);
}
echo "OK\n";
@unlink(__FILE__);
exit;
