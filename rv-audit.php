<?php
// TEMPORARY one-shot: audit — hop-trace domains + status of remaining pages.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(120);
if (!hash_equals('378b991001f4a5145b3167d0bb85eb3b', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
function hop($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-audit\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '') . ' len=' . strlen((string) $r);
}
function trace($start) {
    $u = $start;
    echo "T $u\n";
    for ($i = 0; $i < 5; $i++) {
        $out = hop($u);
        echo "  $out\n";
        if (preg_match('/^30[12378] /', $out) && strpos($out, ' -> ') !== false) {
            $loc = substr($out, strpos($out, ' -> ') + 4);
            $loc = preg_replace('/ len=\d+$/', '', $loc);
            $u = (str_starts_with($loc, 'http') ? $loc : 'https://remitova.co.ke' . ($loc[0] === '/' ? $loc : '/' . $loc));
            continue;
        }
        break;
    }
}
trace('https://remitova.co.ke/domains');
trace('https://remitova.co.ke/domains?sld=example&tld=com');
echo 'direct domainchecker: ' . hop('https://remitova.co.ke/whmcs/domainchecker.php') . "\n";
echo 'how-it-works: ' . hop('https://remitova.co.ke/how-it-works') . "\n";
echo 'knowledgebase.php: ' . hop('https://remitova.co.ke/knowledgebase.php') . "\n";
echo 'submitticket.php: ' . hop('https://remitova.co.ke/submitticket.php') . "\n";
echo 'register.php: ' . hop('https://remitova.co.ke/register.php') . "\n";
echo 'OK';
@unlink(__FILE__);
