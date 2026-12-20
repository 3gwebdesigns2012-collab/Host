<?php
// rv-hop v7 — inventory every /whmcs/... reference WHMCS emits in its HTML
// (form actions + links) across key pages, to size the deny-exemption need.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
echo "HOP7-ALIVE\n";
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) { echo "bad token\n"; exit; }

function fetchu($path) {
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/7\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
        'timeout' => 15, 'follow_location' => 0, 'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $res = @file_get_contents('https://remitova.co.ke' . $path, false, $ctx);
    $status = 0;
    foreach (($http_response_header ?? []) as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $status = (int) $m[1];
    }
    return [$status, (string) $res];
}

$pages = [
    '/login.php',
    '/cart.php?a=add&domain=register&query=probex',
    '/submitticket.php',
    '/clientarea.php',
    '/knowledgebase.php',
];
$seen = [];
foreach ($pages as $p) {
    [$st, $body] = fetchu($p);
    echo "== {$p} -> {$st} len=" . strlen($body) . " ==\n";
    if (preg_match_all('#(/whmcs/[A-Za-z0-9._-]+)#', $body, $m)) {
        foreach ($m[1] as $ref) {
            if (!isset($seen[$ref])) $seen[$ref] = ['count' => 0, 'pages' => [], 'ctx' => ''];
            $seen[$ref]['count']++;
            $seen[$ref]['pages'][] = $p;
            if ($seen[$ref]['ctx'] === '') {
                $i = strpos($body, $ref);
                $seen[$ref]['ctx'] = trim(preg_replace('/\s+/', ' ', substr($body, max(0, $i - 60), 140)));
            }
        }
    }
    // form actions
    if (preg_match_all('/<form[^>]*action=["\']([^"\']+)["\']/i', $body, $m)) {
        echo '  form-actions: ' . implode(' | ', array_unique($m[1])) . "\n";
    }
}
echo "== DISTINCT /whmcs/ refs ==\n";
ksort($seen);
foreach ($seen as $ref => $info) {
    echo "  {$ref} x{$info['count']} (" . implode(',', array_unique($info['pages'])) . ")\n";
    echo "      ctx: {$info['ctx']}\n";
}
echo "OK\n";
@unlink(__FILE__);
exit;
