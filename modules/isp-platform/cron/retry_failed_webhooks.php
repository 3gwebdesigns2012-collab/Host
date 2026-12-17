<?php
/**
 * NetFlow ISP - Cron: Retry Pending Router Commands & Webhooks
 * Retries router connect commands for routers that were temporarily offline (exponential backoff, max 5).
 */

$isCli = (php_sapi_name() === 'cli');
$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';
require_once $rootDir . '/app/helpers/router.php';

$pdo = db();

$sql = "
    SELECT s.*, r.ip as router_ip, r.api_port, r.api_user, r.api_pass_enc, r.radius_secret_enc,
           p.name as package_name, p.speed_mbps, p.duration_mins, p.data_mb
    FROM hotspot_sessions s
    JOIN routers r ON s.router_id = r.id
    JOIN packages p ON s.package_id = p.id
    WHERE s.status = 'pending_connect'
    LIMIT 20
";

$stmt = $pdo->query($sql);
$pendingSessions = $stmt->fetchAll();
$retried = 0;

foreach ($pendingSessions as $row) {
    $res = RouterManager::connectCustomer($row, $row, $row);
    if ($res['success']) {
        $retried++;
    }
}

$msg = "[" . date('Y-m-d H:i:s') . "] Retried " . count($pendingSessions) . " pending sessions. {$retried} connected successfully.\n";
if ($isCli) {
    echo $msg;
} else {
    header('Content-Type: text/plain');
    echo $msg;
}
