<?php
/**
 * NetFlow ISP - Cron: Disconnect Unpaid Sessions
 * Cleans up abandoned or expired pending payments.
 */

$isCli = (php_sapi_name() === 'cli');
$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';

$pdo = db();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

$sql = ($driver === 'sqlite')
    ? "UPDATE payments SET status = 'cancelled' WHERE status = 'pending' AND created_at < datetime('now', '-30 minute')"
    : "UPDATE payments SET status = 'cancelled' WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)";

$stmt = $pdo->exec($sql);

$msg = "[" . date('Y-m-d H:i:s') . "] Cancelled {$stmt} stale pending payments.\n";
if ($isCli) {
    echo $msg;
} else {
    header('Content-Type: text/plain');
    echo $msg;
}
