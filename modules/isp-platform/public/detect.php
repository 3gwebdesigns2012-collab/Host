<?php
/** Minimal, framework-free shared-host entrypoint. Never executes arbitrary shell commands. */
declare(strict_types=1);
$base = is_file(__DIR__.'/vendor/autoload.php') ? __DIR__ : dirname(__DIR__);
$log = $base.'/storage/logs/detect.log';
if (!is_dir(dirname($log))) @mkdir(dirname($log), 0750, true);
$write = static function (string $event, array $context = []) use ($log): void {
    @file_put_contents($log, json_encode(['at'=>gmdate(DATE_ATOM),'event'=>$event,'ip'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>$context], JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND | LOCK_EX);
};
$write('request', ['query'=>array_intersect_key($_GET, array_flip(['health','provider','scope','cron','scan','install']))]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
if (isset($_GET['health'])) {
    $db = 'not_configured';
    if (is_file($base.'/.env')) {
        $env = parse_ini_file($base.'/.env', false, INI_SCANNER_RAW) ?: [];
        try { $pdo = new PDO('mysql:host='.($env['DB_HOST'] ?? '127.0.0.1').';dbname='.($env['DB_DATABASE'] ?? '').';charset=utf8mb4', $env['DB_USERNAME'] ?? '', $env['DB_PASSWORD'] ?? '', [PDO::ATTR_TIMEOUT=>2]); $db = 'ok'; } catch (Throwable) { $db = 'error'; }
    }
    header('Content-Type: application/json');
    $scheduler = $base.'/storage/app/scheduler-last-run.txt';
    // Written only by `php artisan platform:cron`, i.e. by the control-panel cron entry itself (never by the request-driven fallback).
    $cron = $base.'/storage/app/scheduler-cron-last-run.txt';
    echo json_encode(['status'=>$db === 'ok' ? 'ok' : 'degraded','environment'=>getenv('APP_ENV') ?: 'production','database'=>$db,'php'=>PHP_VERSION,'queue'=>'unknown','routers'=>'unknown','scheduler_last_run'=>is_file($scheduler) ? trim((string) @file_get_contents($scheduler)) : null,'cron_last_run'=>is_file($cron) ? trim((string) @file_get_contents($cron)) : null,'proc_open'=>function_exists('proc_open'),'time'=>gmdate(DATE_ATOM)]);
    exit;
}
if (isset($_GET['cron'])) {
    $env = is_file($base.'/.env') ? (parse_ini_file($base.'/.env', false, INI_SCANNER_RAW) ?: []) : [];
    $expected=(string)($env['CRON_TOKEN'] ?? '');
    $auth=(string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $provided=preg_match('/^Bearer\\s+(.+)$/i',$auth,$m) ? trim($m[1]) : (string)($_GET['token'] ?? '');
    if(strlen($expected)<32 || $provided==='' || !hash_equals($expected,$provided)) { http_response_code(403); header('Content-Type: application/json'); echo json_encode(['error'=>'forbidden']); exit; }
    try {
        $pdo=new PDO('mysql:host='.($env['DB_HOST'] ?? '127.0.0.1').';dbname='.($env['DB_DATABASE'] ?? '').';charset=utf8mb4', $env['DB_USERNAME'] ?? '', $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->beginTransaction();
        $expiredPayments=$pdo->exec("UPDATE billing_payments SET status='expired',updated_at=UTC_TIMESTAMP() WHERE status IN ('pending','processing') AND created_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 5 MINUTE) AND (provider<>'mpesa_paybill' OR created_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY))");
        $expiredSubs=$pdo->exec("UPDATE resellers SET status='suspended',updated_at=UTC_TIMESTAMP() WHERE status IN ('trial','active') AND subscription_ends_at IS NOT NULL AND subscription_ends_at<=UTC_TIMESTAMP()");
        $pdo->exec("UPDATE platform_subscriptions SET status='expired',updated_at=UTC_TIMESTAMP() WHERE status IN ('trial','active') AND ends_at IS NOT NULL AND ends_at<=UTC_TIMESTAMP()");
        $revokedSessions=$pdo->exec("UPDATE client_sessions s JOIN billing_payments p ON p.id=s.billing_payment_id JOIN isp_clients c ON c.id=s.isp_client_id JOIN resellers r ON r.id=s.reseller_id SET s.status='revoked',s.paid_until=UTC_TIMESTAMP(),s.updated_at=UTC_TIMESTAMP() WHERE s.status IN ('active','pending') AND ((s.paid_until IS NOT NULL AND s.paid_until<=UTC_TIMESTAMP()) OR (p.status<>'succeeded' AND NOT (p.provider='mpesa_paybill' AND p.status IN ('pending','processing') AND p.created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY))) OR c.status<>'active' OR r.status NOT IN ('active','trial') OR (r.subscription_ends_at IS NOT NULL AND r.subscription_ends_at<=UTC_TIMESTAMP()))");
        $offlineRouters=$pdo->exec("UPDATE isp_routers SET health='offline',updated_at=UTC_TIMESTAMP() WHERE enabled=1 AND (heartbeat_at IS NULL OR heartbeat_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 MINUTE)) AND health<>'offline'");
        $pdo->commit();
        $result=['status'=>'ok','expired_payments'=>$expiredPayments,'suspended_resellers'=>$expiredSubs,'revoked_sessions'=>$revokedSessions,'offline_routers'=>$offlineRouters,'at'=>gmdate(DATE_ATOM)];
        $write('cron_reconcile',$result); header('Content-Type: application/json'); echo json_encode($result); exit;
    } catch(Throwable $e) { if(isset($pdo) && $pdo->inTransaction()) $pdo->rollBack(); $write('cron_failed',['error'=>get_class($e)]); http_response_code(503); header('Content-Type: application/json'); echo json_encode(['status'=>'error','message'=>'Reconciliation unavailable']); exit; }
}
if (isset($_GET['provider'])) {
    // Provider webhooks must be dispatched through Laravel's signature-verifying handler.
    $provider = strtolower((string)$_GET['provider']);
    if (!preg_match('/^[a-z0-9_-]{1,40}$/', $provider) || !is_file($base.'/vendor/autoload.php')) { http_response_code(503); exit('Webhook handler unavailable'); }
    $_SERVER['REQUEST_URI'] = '/api/webhooks/'.rawurlencode($provider).'?'.http_build_query($_GET);
    // Prefer the canonical Laravel web root, then the legacy flattened FTP payload.
    $frontController = is_file($base.'/public/index.php')
        ? $base.'/public/index.php'
        : (is_file($base.'/public_html/index.php') ? $base.'/public_html/index.php' : __DIR__.'/index.php');
    require $frontController;
    exit;
}
foreach (['cron','scan','install'] as $dangerous) {
    if (isset($_GET[$dangerous])) { http_response_code(501); header('Content-Type: application/json'); echo json_encode(['error'=>'Not configured. Configure a token-protected Laravel handler before enabling this action.']); exit; }
}
http_response_code(400); header('Content-Type: application/json'); echo json_encode(['error'=>'Unsupported request']);
