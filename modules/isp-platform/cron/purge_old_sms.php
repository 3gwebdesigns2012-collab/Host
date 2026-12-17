<?php
/**
 * NetFlow ISP - Cron: Purge Old Temporary Logs
 * Maintains database health while preserving statutory legal SMS records and payment audit history.
 */

$isCli = (php_sapi_name() === 'cli');
$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';

$pdo = db();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

// Purge expired rate limits
$now = time();
$purgedLimits = $pdo->exec("DELETE FROM rate_limits WHERE reset_at < {$now}");

// Purge stale sessions_user older than 14 days
$sessSql = ($driver === 'sqlite')
    ? "DELETE FROM sessions_user WHERE expires_at < datetime('now', '-14 day')"
    : "DELETE FROM sessions_user WHERE expires_at < DATE_SUB(NOW(), INTERVAL 14 DAY)";
$purgedSessions = $pdo->exec($sessSql);

$msg = "[" . date('Y-m-d H:i:s') . "] Log maintenance complete. Purged {$purgedLimits} rate limit keys and {$purgedSessions} expired user sessions.\n";
if ($isCli) {
    echo $msg;
} else {
    header('Content-Type: text/plain');
    echo $msg;
}
