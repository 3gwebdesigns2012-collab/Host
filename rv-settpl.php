<?php
// TEMPORARY one-shot: set Template=remitova (head.tpl fixed) and verify login+store.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(120);
if (!hash_equals('e1fea0fa95b0780de1f5d9e3b6fc3027', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
$pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
$st->execute(['Template', 'remitova', 'remitova']);
echo "Template=remitova\n";
function chk($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 20, 'header' => "User-Agent: rv-settpl\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '');
}
echo 'login=' . chk('https://remitova.co.ke/whmcs/index.php?rp=/login') . "\n";
echo 'store=' . chk('https://remitova.co.ke/whmcs/index.php?rp=/store') . "\n";
echo 'home=' . chk('https://remitova.co.ke/') . "\n";
echo 'OK';
@unlink(__FILE__);
