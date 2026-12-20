<?php
// TEMPORARY one-shot: hop trace /domains post-fix.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(90);
if (!hash_equals('45d93604f3adb1b4ee3fad42781f31ec', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
function hop($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-hop\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '') . ' len=' . strlen((string) $r) . ' body=' . substr((string) $r, 0, 200);
}
echo 'A /domains: ' . hop('https://remitova.co.ke/domains') . "\n\n";
echo 'B /domains?sld=x&tld=com: ' . hop('https://remitova.co.ke/domains?sld=x&tld=com') . "\n\n";
echo 'C /whmcs/domainchecker.php: ' . hop('https://remitova.co.ke/whmcs/domainchecker.php') . "\n\n";
echo 'D /whmcs/domainchecker.php?sld=x&tld=com: ' . hop('https://remitova.co.ke/whmcs/domainchecker.php?sld=x&tld=com') . "\n";
echo 'OK';
@unlink(__FILE__);
