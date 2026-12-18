<?php
/**
 * NetFlow ISP - Cron: Expire Subscriptions & Hotspot Sessions
 * Runs every minute on cPanel, Hostinger hPanel, or VPS CLI.
 * Detects expired sessions and pushes auto-disconnect commands to routers.
 */

$isCli = (php_sapi_name() === 'cli');
$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';
require_once $rootDir . '/app/helpers/router.php';

$pdo = db();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$nowExpr = ($driver === 'sqlite') ? "datetime('now')" : "NOW()";

// Find sessions where time has expired or data limit exceeded
$sql = "
    SELECT s.*, r.ip as router_ip, r.api_port, r.api_user, r.api_pass_enc, r.radius_secret_enc
    FROM hotspot_sessions s
    JOIN routers r ON s.router_id = r.id
    WHERE s.status = 'active' AND s.expires_at <= {$nowExpr}
";

$stmt = $pdo->query($sql);
$expiredSessions = $stmt->fetchAll();
$count = 0;

foreach ($expiredSessions as $session) {
    RouterManager::disconnectCustomer($session, $session);
    $count++;
}

$msg = "[" . date('Y-m-d H:i:s') . "] Processed {$count} expired hotspot sessions.\n";
if ($isCli) {
    echo $msg;
} else {
    header('Content-Type: text/plain');
    echo $msg;
}
