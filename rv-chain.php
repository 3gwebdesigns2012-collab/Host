<?php
// TEMPORARY one-shot: trace redirect chains without following.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(90);
if (!hash_equals('d2c849c45fc76ca39a428c517e8ba0d3', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
function hop($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-chain\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return array($code, $loc, strlen((string) $r));
}
function trace($start) {
    $u = $start;
    echo "start $u\n";
    for ($i = 0; $i < 6; $i++) {
        list($code, $loc, $len) = hop($u);
        echo "  hop$i $code len=$len" . ($loc ? " loc=$loc" : '') . "\n";
        if ($code === '301' || $code === '302' || $code === '303' || $code === '307' || $code === '308') {
            if ($loc === '') { break; }
            $u = (str_starts_with($loc, 'http') ? $loc : 'https://remitova.co.ke' . ($loc[0] === '/' ? $loc : '/' . $loc));
            continue;
        }
        break;
    }
}
trace('https://remitova.co.ke/admin-portal');
trace('https://remitova.co.ke/whmadmin/login.php');
echo 'OK';
@unlink(__FILE__);
