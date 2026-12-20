<?php
// TEMPORARY one-shot: set Template=six (stock) to unblock login, then report the
// login route status + body head (captures the fatal if still broken).
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
if (!hash_equals('fce8a9d8d46a238b48d2708d0fce3e27', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
try {
    $pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
    $st->execute(['Template', 'six', 'six']);
    echo "Template=six ok\n";
} catch (Throwable $e) { echo 'DBERR:' . $e->getMessage() . "\n"; }
$ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 20, 'header' => "User-Agent: rv-loginfix\r\n")));
$r = @file_get_contents('https://remitova.co.ke/whmcs/index.php?rp=/login', false, $ctx);
$code = '000';
if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
echo 'login=' . $code . "\n";
echo substr((string) $r, 0, 700) . "\n";
echo 'OK';
@unlink(__FILE__);
