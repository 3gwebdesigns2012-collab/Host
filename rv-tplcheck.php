<?php
// TEMPORARY one-shot: set Template=remitova, capture rp=/login response, restore six.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
if (!hash_equals('1dd4f3082e6e2ee5bf40b3fbde660caf', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
$pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
$st->execute(['Template', 'remitova', 'remitova']);
echo "Template=remitova\n";
$ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 25, 'header' => "User-Agent: rv-tplcheck\r\n")));
$r = @file_get_contents('https://remitova.co.ke/whmcs/index.php?rp=/login', false, $ctx);
$code = '000';
if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
echo 'login=' . $code . "\n";
echo substr((string) $r, 0, 1200) . "\n";
$st->execute(['Template', 'six', 'six']);
echo "Template=six restored\nOK";
@unlink(__FILE__);
