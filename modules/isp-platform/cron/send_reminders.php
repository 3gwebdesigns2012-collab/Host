<?php
/**
 * NetFlow ISP - Cron: Send Expiry Reminders
 * Dispatches SESSION_EXPIRING SMS notifications 5 minutes before session ends.
 */

$isCli = (php_sapi_name() === 'cli');
$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';
require_once $rootDir . '/app/helpers/sms.php';

$pdo = db();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

$sql = ($driver === 'sqlite')
    ? "SELECT s.*, p.name as pkg_name FROM hotspot_sessions s JOIN packages p ON s.package_id = p.id WHERE s.status = 'active' AND s.expires_at BETWEEN datetime('now') AND datetime('now', '+5 minute')"
    : "SELECT s.*, p.name as pkg_name FROM hotspot_sessions s JOIN packages p ON s.package_id = p.id WHERE s.status = 'active' AND s.expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 5 MINUTE)";

$stmt = $pdo->query($sql);
$reminding = $stmt->fetchAll();
$count = 0;

$tplStmt = $pdo->prepare("SELECT body FROM sms_templates WHERE `key` = 'SESSION_EXPIRING' LIMIT 1");
$tplStmt->execute();
$template = $tplStmt->fetch()['body'] ?? 'Your {{package}} expires in {{mins}} min. Renew now: {{portal_url}}';

foreach ($reminding as $s) {
    $portalUrl = BASE_URL . "/portal/status/{$s['session_token']}";
    $body = str_replace(['{{package}}', '{{mins}}', '{{portal_url}}'], [$s['pkg_name'], '5', $portalUrl], $template);
    SMSGateway::send($s['phone'], $body, 'send', 'Session Expiry Reminder', $s['reseller_id']);
    $count++;
}

$msg = "[" . date('Y-m-d H:i:s') . "] Sent {$count} expiry reminder SMS alerts.\n";
if ($isCli) {
    echo $msg;
} else {
    header('Content-Type: text/plain');
    echo $msg;
}
