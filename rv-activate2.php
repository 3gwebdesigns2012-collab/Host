<?php
// TEMPORARY one-shot: force WHMCS SystemURL/SiteURL to site root + Basic URLs.
// Token-guarded, self-deletes after first use. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
if (!hash_equals('1f177f736894c3a4cb3d2e5520cf1a74', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
try {
    $pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
    $vals = array(
        'SystemURL'        => 'https://remitova.co.ke/',
        'SiteURL'          => 'https://remitova.co.ke/',
        'RouteUriPathMode' => 'basic',
    );
    foreach ($vals as $k => $v) {
        $st->execute(array($k, $v, $v));
        echo $k . " ok\n";
    }
    echo 'OK';
} catch (Throwable $e) { echo 'ERR:' . $e->getMessage(); }
@unlink(__FILE__);
