<?php
/**
 * ============================================================================
 * Remitova — Standalone Server & Environment Diagnostic (detect.php)
 * ============================================================================
 * - 100% Pure PHP (zero Node.js, zero npm, zero external dependencies)
 * - Enforces MySQL / MariaDB ONLY (flags non-MySQL drivers)
 * - Tests PHP version, extensions, OPcache/JIT, Apache mod_rewrite, disk space,
 *   Composer vendor/, directory permissions, .env configuration, and live
 *   MySQL / MariaDB PDO connectivity.
 * - Supports JSON output via ?format=json for automated readiness checks.
 * - Security: Once installed (storage/installed.lock exists), write/test
 *   details are locked unless DETECT_TOKEN matches ?token=... or you remove
 *   this file after successful deployment.
 * ============================================================================
 */

declare(strict_types=1);

session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$basePath = realpath(__DIR__.'/..') ?: dirname(__DIR__);
$publicPath = __DIR__;
$envPath = $basePath.'/.env';
$lockFile = $basePath.'/storage/installed.lock';
$isInstalled = is_file($lockFile);
$isJson = isset($_GET['format']) && strtolower((string) $_GET['format']) === 'json';

// Parse lightweight .env values without relying on Composer autoload
$envValues = [];
if (is_file($envPath) && is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $trimmed, 2);
        $envValues[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
}

$expectedToken = (string) ($envValues['DETECT_TOKEN'] ?? getenv('DETECT_TOKEN') ?: '');
$providedToken = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$authorizedWhenLocked = ! $isInstalled || ($expectedToken !== '' && hash_equals($expectedToken, $providedToken));

// Security hardening: once installed, deny public HTML/JSON server fingerprinting unless valid DETECT_TOKEN is provided
if (! $authorizedWhenLocked) {
    http_response_code(403);
    if ($isJson) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['status' => 'locked', 'message' => 'Diagnostic locked after installation. Provide ?token=DETECT_TOKEN.']);
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo '403 Forbidden — Server diagnostic is locked after installation.';
    }
    exit;
}

if (empty($_SESSION['detect_csrf'])) {
    $_SESSION['detect_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = $_SESSION['detect_csrf'];

// Helper: parse ini byte values
$toBytes = static function (string $val): int {
    $val = trim($val);
    if ($val === '-1') {
        return PHP_INT_MAX;
    }
    $unit = strtolower(substr($val, -1));
    $num = (int) $val;

    return match ($unit) {
        'g' => $num * 1073741824,
        'm' => $num * 1048576,
        'k' => $num * 1024,
        default => $num,
    };
};

// 1. PHP Runtime Checks
$phpVersion = PHP_VERSION;
$phpOk = version_compare($phpVersion, '8.2.0', '>=');
$phpRecommended = version_compare($phpVersion, '8.3.0', '>=');
$memoryLimit = (string) ini_get('memory_limit');
$memoryOk = $toBytes($memoryLimit) >= 268435456; // >= 256M
$uploadMax = (string) ini_get('upload_max_filesize');
$postMax = (string) ini_get('post_max_size');
$maxExec = (int) ini_get('max_execution_time');
$opcacheEnabled = function_exists('opcache_get_status') && (@ini_get('opcache.enable') === '1');

// 2. Required & Recommended PHP Extensions (MySQL/MariaDB ONLY — no sqlite/pgsql required)
$requiredExtensions = [
    'pdo' => 'Core PHP Data Objects',
    'pdo_mysql' => 'MySQL / MariaDB PDO Driver (Required)',
    'mysqli' => 'MySQLi Improved Extension (MySQL / MariaDB)',
    'mbstring' => 'Multibyte UTF-8 String Handling',
    'openssl' => 'TLS / Encryption & Laravel APP_KEY',
    'tokenizer' => 'Blade & PHP Compilation',
    'curl' => 'M-Pesa Daraja, Vertext SMS & External APIs',
    'json' => 'JSON API Encoding/Decoding',
    'fileinfo' => 'MIME Type Verification for Customer Uploads',
    'xml' => 'Sitemaps, RSS, Google Shopping Feeds & PDF',
    'dom' => 'PDF Document Engine & HTML Sanitizer',
    'bcmath' => 'High-Precision Billing & Tax Calculations',
    'ctype' => 'Character Validation',
    'zip' => 'Project Document Bundle ZIP Export',
];

$extensionResults = [];
$allRequiredExtOk = true;
foreach ($requiredExtensions as $ext => $desc) {
    $loaded = extension_loaded($ext);
    if (! $loaded && in_array($ext, ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'curl', 'json', 'fileinfo', 'xml', 'dom', 'ctype'], true)) {
        $allRequiredExtOk = false;
    }
    $extensionResults[$ext] = [
        'loaded' => $loaded,
        'description' => $desc,
        'critical' => in_array($ext, ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'curl', 'json', 'fileinfo', 'xml', 'dom', 'ctype'], true),
    ];
}

$imageDriverOk = extension_loaded('gd') || extension_loaded('imagick');
$gdInfo = extension_loaded('gd') && function_exists('gd_info') ? gd_info() : [];
$webpSupport = ! empty($gdInfo['WebP Support']) || (extension_loaded('imagick') && class_exists('Imagick'));
$avifSupport = ! empty($gdInfo['AVIF Support']);

// 3. Writable Paths & Filesystem Checks
$directories = [
    'storage' => $basePath.'/storage',
    'storage/app' => $basePath.'/storage/app',
    'storage/app/public' => $basePath.'/storage/app/public',
    'storage/framework' => $basePath.'/storage/framework',
    'storage/framework/cache' => $basePath.'/storage/framework/cache',
    'storage/framework/sessions' => $basePath.'/storage/framework/sessions',
    'storage/framework/views' => $basePath.'/storage/framework/views',
    'storage/logs' => $basePath.'/storage/logs',
    'bootstrap/cache' => $basePath.'/bootstrap/cache',
];

$dirResults = [];
$allDirsOk = true;
foreach ($directories as $label => $path) {
    $exists = is_dir($path);
    $writable = $exists && is_writable($path);
    if (! $writable) {
        $allDirsOk = false;
    }
    $dirResults[$label] = [
        'exists' => $exists,
        'writable' => $writable,
        'perms' => $exists ? substr(sprintf('%o', (int) @fileperms($path)), -4) : '----',
    ];
}

// 4. Architecture & Policy Checks (MySQL/MariaDB Only, Zero Node.js, Zero Netlify)
$configuredDriver = strtolower((string) ($envValues['DB_CONNECTION'] ?? 'mysql'));
$driverAllowed = in_array($configuredDriver, ['mysql', 'mariadb'], true);
$vendorReady = is_file($basePath.'/vendor/autoload.php');
$dompdfReady = is_dir($basePath.'/vendor/barryvdh/laravel-dompdf');
$envExists = is_file($envPath);
$envWritable = $envExists ? is_writable($envPath) : is_writable($basePath);
$htaccessRoot = is_file($basePath.'/.htaccess');
$htaccessPublic = is_file($publicPath.'/.htaccess');
$storageLink = is_link($publicPath.'/storage') || is_dir($publicPath.'/storage');
$noNetlify = ! is_file($basePath.'/netlify.toml');
$noNodeReq = ! is_file($basePath.'/package.json');
$modRewrite = function_exists('apache_get_modules')
    ? in_array('mod_rewrite', apache_get_modules(), true)
    : (isset($_SERVER['HTTP_MOD_REWRITE']) ? $_SERVER['HTTP_MOD_REWRITE'] === 'On' : null);

$isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

$diskFreeBytes = @disk_free_space($basePath);
$diskFreeMb = $diskFreeBytes !== false ? round($diskFreeBytes / 1048576, 1) : null;

// 5. Optional Live MySQL / MariaDB Connection Test (POST form)
$dbTestResult = null;
if ($authorizedWhenLocked && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'test_db') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    if (! hash_equals($csrfToken, $postedCsrf)) {
        $dbTestResult = ['ok' => false, 'message' => 'Invalid CSRF token. Reload and try again.'];
    } else {
        $engine = strtolower(trim((string) ($_POST['db_connection'] ?? 'mysql')));
        if (! in_array($engine, ['mysql', 'mariadb'], true)) {
            $dbTestResult = ['ok' => false, 'message' => 'Only MySQL and MariaDB connections are supported by Remitova.'];
        } else {
            $host = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
            $port = max(1, min(65535, (int) ($_POST['db_port'] ?? 3306)));
            $database = trim((string) ($_POST['db_database'] ?? ''));
            $username = trim((string) ($_POST['db_username'] ?? ''));
            $password = (string) ($_POST['db_password'] ?? '');

            try {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
                $pdo = new PDO($dsn, $username, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                $isMaria = stripos($ver, 'mariadb') !== false;
                $innodb = (string) $pdo->query("SELECT SUPPORT FROM INFORMATION_SCHEMA.ENGINES WHERE ENGINE = 'InnoDB'")->fetchColumn();
                $tables = (int) $pdo->query('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn();
                $dbTestResult = [
                    'ok' => true,
                    'message' => sprintf(
                        'Connected to %s %s (InnoDB: %s, existing tables: %d, charset: utf8mb4).',
                        $isMaria ? 'MariaDB' : 'MySQL',
                        $ver,
                        $innodb ?: 'YES',
                        $tables
                    ),
                ];
            } catch (Throwable $e) {
                $dbTestResult = [
                    'ok' => false,
                    'message' => 'Connection failed: '.$e->getMessage(),
                ];
            }
        }
    }
}

$overallReady = $phpOk && $allRequiredExtOk && $imageDriverOk && $allDirsOk && $driverAllowed;

if ($isJson) {
    header('Content-Type: application/json; charset=UTF-8');
    if (! $authorizedWhenLocked) {
        http_response_code(423);
        echo json_encode([
            'status' => 'locked',
            'installed' => true,
            'message' => 'Application is already installed. Provide valid ?token= matching DETECT_TOKEN or delete detect.php.',
        ], JSON_PRETTY_PRINT);
        exit;
    }

    echo json_encode([
        'status' => $overallReady ? 'ready' : 'action_required',
        'app' => 'Remitova — Hostinger Edition',
        'architecture' => [
            'database_policy' => 'MySQL / MariaDB ONLY',
            'configured_driver' => $configuredDriver,
            'driver_allowed' => $driverAllowed,
            'nodejs_required' => false,
            'netlify_free' => $noNetlify,
            'no_package_json' => $noNodeReq,
        ],
        'installed' => $isInstalled,
        'php' => [
            'version' => $phpVersion,
            'supported' => $phpOk,
            'recommended_83_plus' => $phpRecommended,
            'sapi' => PHP_SAPI,
            'memory_limit' => $memoryLimit,
            'upload_max_filesize' => $uploadMax,
            'post_max_size' => $postMax,
            'max_execution_time' => $maxExec,
            'opcache_enabled' => $opcacheEnabled,
        ],
        'extensions' => $extensionResults,
        'imaging' => [
            'gd_or_imagick' => $imageDriverOk,
            'webp' => $webpSupport,
            'avif' => $avifSupport,
        ],
        'directories' => $dirResults,
        'files' => [
            'vendor_autoload' => $vendorReady,
            'dompdf_installed' => $dompdfReady,
            'env_exists' => $envExists,
            'env_writable' => $envWritable,
            'htaccess_root' => $htaccessRoot,
            'htaccess_public' => $htaccessPublic,
            'storage_symlink' => $storageLink,
        ],
        'server' => [
            'https' => $isHttps,
            'mod_rewrite' => $modRewrite,
            'disk_free_mb' => $diskFreeMb,
            'software' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'),
        ],
    ], JSON_PRETTY_PRINT);
    exit;
}

$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Server Detect &amp; Compatibility — Remitova</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            background: #0b1325;
            color: #e2e8f0;
            line-height: 1.5;
            padding: max(16px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right)) max(32px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
        }
        .wrap { width: 100%; max-width: 1440px; margin: 0 auto; }
        .top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; padding-bottom: 20px; border-bottom: 1px solid #1e293b; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .dot { width: 14px; height: 14px; border-radius: 50%; background: #dc2626; box-shadow: 0 0 0 4px rgba(220,38,38,.25); }
        h1 { margin: 0; font-size: clamp(1.25rem, 2.5vw, 1.9rem); font-weight: 800; color: #fff; }
        .sub { margin: 2px 0 0; font-size: .875rem; color: #94a3b8; }
        .pills { display: flex; flex-wrap: wrap; gap: 8px; }
        .pill { font-size: .75rem; font-weight: 700; padding: 6px 12px; border-radius: 999px; border: 1px solid #334155; background: #0f172a; color: #cbd5e1; }
        .pill.ok { background: rgba(22,163,74,.16); border-color: #16a34a; color: #86efac; }
        .pill.warn { background: rgba(245,158,11,.16); border-color: #d97706; color: #fde68a; }
        .pill.fail { background: rgba(220,38,38,.18); border-color: #dc2626; color: #fca5a5; }
        .kenya-bar { height: 4px; width: 100%; margin: 16px 0 24px; border-radius: 4px; background: linear-gradient(90deg, #000 0 24%, #fff 24% 27%, #bb0000 27% 52%, #fff 52% 55%, #006600 55% 80%, #000 80% 100%); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 18px; }
        .card { background: #111b33; border: 1px solid #1e293b; border-radius: 16px; padding: 20px; }
        .card h2 { margin: 0 0 12px; font-size: 1rem; font-weight: 800; color: #fff; display: flex; align-items: center; justify-content: space-between; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .84rem; }
        th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #1e293b; }
        th { color: #94a3b8; font-weight: 600; font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; }
        .badge { display: inline-block; font-size: .72rem; font-weight: 700; padding: 2px 8px; border-radius: 6px; }
        .b-ok { background: #14532d; color: #86efac; }
        .b-fail { background: #7f1d1d; color: #fecaca; }
        .b-warn { background: #78350f; color: #fde68a; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        label { display: block; font-size: .75rem; font-weight: 700; color: #94a3b8; margin-bottom: 4px; }
        input, select { width: 100%; min-height: 44px; padding: 10px 12px; border-radius: 10px; border: 1px solid #334155; background: #0b1325; color: #fff; font-size: 16px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 20px; border-radius: 10px; border: none; font-weight: 800; font-size: .9rem; cursor: pointer; text-decoration: none; }
        .btn-red { background: #dc2626; color: #fff; }
        .btn-red:hover { background: #b91c1c; }
        .btn-green { background: #16a34a; color: #fff; }
        .btn-green:hover { background: #15803d; }
        .alert { padding: 14px 16px; border-radius: 12px; margin-bottom: 18px; font-size: .88rem; font-weight: 600; border: 1px solid transparent; }
        .alert-ok { background: rgba(22,163,74,.14); border-color: #16a34a; color: #bbf7d0; }
        .alert-fail { background: rgba(220,38,38,.16); border-color: #dc2626; color: #fecaca; }
        .alert-warn { background: rgba(245,158,11,.14); border-color: #d97706; color: #fde68a; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
        footer { margin-top: 28px; font-size: .78rem; color: #64748b; text-align: center; }
        code { background: #0b1325; padding: 2px 6px; border-radius: 4px; font-size: .82em; color: #93c5fd; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div class="brand">
            <span class="dot"></span>
            <div>
                <h1>Remitova — <code>detect.php</code></h1>
                <p class="sub">Hostinger Pure-PHP Server Compatibility &amp; MySQL / MariaDB Readiness Check</p>
            </div>
        </div>
        <div class="pills">
            <span class="pill <?= $overallReady ? 'ok' : 'fail' ?>"><?= $overallReady ? '✓ Server Ready' : '✕ Action Required' ?></span>
            <span class="pill ok">MySQL / MariaDB Only</span>
            <span class="pill ok">Zero Node.js Required</span>
            <span class="pill <?= $noNetlify ? 'ok' : 'warn' ?>"><?= $noNetlify ? 'Independent Hosting' : 'Check Config' ?></span>
        </div>
    </div>
    <div class="kenya-bar"></div>

    <?php if (! $authorizedWhenLocked): ?>
        <div class="alert alert-warn">
            <strong>Diagnostic Locked:</strong> <code>storage/installed.lock</code> indicates Remitova is already installed.
            For security, delete <code>detect.php</code> and <code>public/detect.php</code> in production, or append <code>?token=YOUR_DETECT_TOKEN</code> (configured in <code>.env</code>).
        </div>
        <div class="actions">
            <a href="/" class="btn btn-green">Open Remitova →</a>
            <a href="/admin/system-health" class="btn btn-red">Admin System Health →</a>
        </div>
    <?php else: ?>
        <?php if ($isInstalled): ?>
            <div class="alert alert-warn">
                ⚠ Application is installed (<code>storage/installed.lock</code> exists). Remove <code>detect.php</code> and <code>public/detect.php</code> once you finish verifying your server.
            </div>
        <?php endif; ?>

        <?php if ($dbTestResult !== null): ?>
            <div class="alert <?= $dbTestResult['ok'] ? 'alert-ok' : 'alert-fail' ?>">
                <?= $dbTestResult['ok'] ? '✓ ' : '✕ ' ?><?= $e($dbTestResult['message']) ?>
            </div>
        <?php endif; ?>

        <div class="grid">
            <section class="card">
                <h2>PHP Runtime &amp; Limits <span class="badge <?= $phpOk ? 'b-ok' : 'b-fail' ?>">PHP <?= $e($phpVersion) ?></span></h2>
                <div class="table-scroll">
                    <table>
                        <tr><th>Check</th><th>Current</th><th>Status</th></tr>
                        <tr><td>PHP Version (&ge; 8.2, 8.3+ rec.)</td><td><?= $e($phpVersion) ?></td><td><span class="badge <?= $phpOk ? 'b-ok' : 'b-fail' ?>"><?= $phpRecommended ? 'Optimal' : ($phpOk ? 'Pass' : 'Upgrade') ?></span></td></tr>
                        <tr><td>SAPI / Server</td><td><?= $e(PHP_SAPI) ?></td><td><span class="badge b-ok">OK</span></td></tr>
                        <tr><td>Memory Limit (&ge; 256M)</td><td><?= $e($memoryLimit) ?></td><td><span class="badge <?= $memoryOk ? 'b-ok' : 'b-warn' ?>"><?= $memoryOk ? 'Pass' : 'Low' ?></span></td></tr>
                        <tr><td>Upload / Post Max</td><td><?= $e($uploadMax) ?> / <?= $e($postMax) ?></td><td><span class="badge b-ok">Info</span></td></tr>
                        <tr><td>Max Execution Time</td><td><?= $maxExec === 0 ? 'Unlimited' : $maxExec.'s' ?></td><td><span class="badge <?= ($maxExec === 0 || $maxExec >= 60) ? 'b-ok' : 'b-warn' ?>"><?= ($maxExec === 0 || $maxExec >= 60) ? 'Pass' : 'Raise' ?></span></td></tr>
                        <tr><td>OPcache Accelerator</td><td><?= $opcacheEnabled ? 'Enabled' : 'Disabled' ?></td><td><span class="badge <?= $opcacheEnabled ? 'b-ok' : 'b-warn' ?>"><?= $opcacheEnabled ? 'Fast' : 'Enable' ?></span></td></tr>
                        <tr><td>HTTPS / TLS</td><td><?= $isHttps ? 'Active' : 'HTTP' ?></td><td><span class="badge <?= $isHttps ? 'b-ok' : 'b-warn' ?>"><?= $isHttps ? 'Secure' : 'Use SSL' ?></span></td></tr>
                        <tr><td>Free Disk Space</td><td><?= $diskFreeMb !== null ? number_format($diskFreeMb, 1).' MB' : 'Unknown' ?></td><td><span class="badge <?= ($diskFreeMb === null || $diskFreeMb >= 500) ? 'b-ok' : 'b-warn' ?>">Check</span></td></tr>
                    </table>
                </div>
            </section>

            <section class="card">
                <h2>Architecture &amp; Files <span class="badge <?= ($driverAllowed && $noNetlify && $noNodeReq) ? 'b-ok' : 'b-warn' ?>">Pure PHP</span></h2>
                <div class="table-scroll">
                    <table>
                        <tr><th>Item</th><th>Value</th><th>Status</th></tr>
                        <tr><td>Database Driver Policy</td><td><code><?= $e($configuredDriver) ?></code></td><td><span class="badge <?= $driverAllowed ? 'b-ok' : 'b-fail' ?>"><?= $driverAllowed ? 'MySQL/MariaDB' : 'Invalid Driver' ?></span></td></tr>
                        <tr><td>Node.js / npm Required?</td><td>No (<?= $noNodeReq ? '0 package.json' : 'found' ?>)</td><td><span class="badge <?= $noNodeReq ? 'b-ok' : 'b-warn' ?>"><?= $noNodeReq ? 'Zero Node.js' : 'Review' ?></span></td></tr>
                        <tr><td>Netlify Config Removed?</td><td><?= $noNetlify ? 'Yes' : 'netlify.toml found' ?></td><td><span class="badge <?= $noNetlify ? 'b-ok' : 'b-fail' ?>"><?= $noNetlify ? 'Clean' : 'Remove' ?></span></td></tr>
                        <tr><td>Composer <code>vendor/</code></td><td><?= $vendorReady ? 'Installed' : 'Missing' ?></td><td><span class="badge <?= $vendorReady ? 'b-ok' : 'b-warn' ?>"><?= $vendorReady ? 'Ready' : 'Run Composer' ?></span></td></tr>
                        <tr><td>DomPDF (PDF Documents)</td><td><?= $dompdfReady ? 'Installed' : 'HTML fallback' ?></td><td><span class="badge <?= $dompdfReady ? 'b-ok' : 'b-warn' ?>"><?= $dompdfReady ? 'PDF Ready' : 'Run Composer' ?></span></td></tr>
                        <tr><td><code>.env</code> File</td><td><?= $envExists ? 'Present' : 'Created by /install' ?></td><td><span class="badge <?= $envWritable ? 'b-ok' : 'b-fail' ?>"><?= $envWritable ? 'Writable' : 'Fix Perms' ?></span></td></tr>
                        <tr><td>Apache <code>.htaccess</code></td><td>Root: <?= $htaccessRoot ? 'Yes' : 'No' ?> / Public: <?= $htaccessPublic ? 'Yes' : 'No' ?></td><td><span class="badge <?= ($htaccessRoot && $htaccessPublic) ? 'b-ok' : 'b-warn' ?>"><?= ($htaccessRoot && $htaccessPublic) ? 'OK' : 'Check' ?></span></td></tr>
                        <tr><td><code>mod_rewrite</code></td><td><?= $modRewrite === true ? 'Enabled' : ($modRewrite === false ? 'Disabled' : 'LiteSpeed/FPM') ?></td><td><span class="badge <?= $modRewrite === false ? 'b-fail' : 'b-ok' ?>"><?= $modRewrite === false ? 'Enable' : 'OK' ?></span></td></tr>
                        <tr><td><code>public/storage</code> Link</td><td><?= $storageLink ? 'Linked' : 'Not linked yet' ?></td><td><span class="badge <?= $storageLink ? 'b-ok' : 'b-warn' ?>"><?= $storageLink ? 'OK' : 'Auto on install' ?></span></td></tr>
                    </table>
                </div>
            </section>

            <section class="card">
                <h2>Writable Directories <span class="badge <?= $allDirsOk ? 'b-ok' : 'b-fail' ?>"><?= $allDirsOk ? 'All Writable' : 'Fix chmod' ?></span></h2>
                <div class="table-scroll">
                    <table>
                        <tr><th>Directory</th><th>Mode</th><th>Status</th></tr>
                        <?php foreach ($dirResults as $label => $info): ?>
                            <tr>
                                <td><code><?= $e($label) ?></code></td>
                                <td><?= $e($info['perms']) ?></td>
                                <td><span class="badge <?= $info['writable'] ? 'b-ok' : 'b-fail' ?>"><?= $info['writable'] ? 'Writable' : ($info['exists'] ? 'Read-only' : 'Missing') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td>Imaging (GD / Imagick)</td>
                            <td>WebP: <?= $webpSupport ? 'Yes' : 'No' ?> | AVIF: <?= $avifSupport ? 'Yes' : 'No' ?></td>
                            <td><span class="badge <?= $imageDriverOk ? 'b-ok' : 'b-fail' ?>"><?= $imageDriverOk ? 'OK' : 'Missing' ?></span></td>
                        </tr>
                    </table>
                </div>
            </section>

            <section class="card">
                <h2>PHP Extensions (MySQL / MariaDB) <span class="badge <?= $allRequiredExtOk ? 'b-ok' : 'b-fail' ?>"><?= $allRequiredExtOk ? 'All Met' : 'Missing' ?></span></h2>
                <div class="table-scroll">
                    <table>
                        <tr><th>Extension</th><th>Purpose</th><th>Status</th></tr>
                        <?php foreach ($extensionResults as $ext => $info): ?>
                            <tr>
                                <td><code><?= $e($ext) ?></code></td>
                                <td><?= $e($info['description']) ?></td>
                                <td><span class="badge <?= $info['loaded'] ? 'b-ok' : ($info['critical'] ? 'b-fail' : 'b-warn') ?>"><?= $info['loaded'] ? 'Loaded' : ($info['critical'] ? 'Missing' : 'Optional') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            </section>
        </div>

        <section class="card" style="margin-top: 18px;">
            <h2>Live MySQL / MariaDB Connection Tester <span class="badge b-ok">InnoDB &bull; utf8mb4</span></h2>
            <form method="POST" action="">
                <input type="hidden" name="action" value="test_db">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                <?php if ($providedToken !== ''): ?>
                    <input type="hidden" name="token" value="<?= $e($providedToken) ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div>
                        <label for="db_connection">Engine</label>
                        <select id="db_connection" name="db_connection">
                            <option value="mysql" <?= $configuredDriver === 'mysql' ? 'selected' : '' ?>>MySQL 8.0+</option>
                            <option value="mariadb" <?= $configuredDriver === 'mariadb' ? 'selected' : '' ?>>MariaDB 10.6+ / 11+</option>
                        </select>
                    </div>
                    <div>
                        <label for="db_host">Host</label>
                        <input id="db_host" name="db_host" type="text" required value="<?= $e((string) ($_POST['db_host'] ?? $envValues['DB_HOST'] ?? '127.0.0.1')) ?>">
                    </div>
                    <div>
                        <label for="db_port">Port</label>
                        <input id="db_port" name="db_port" type="number" required value="<?= $e((string) ($_POST['db_port'] ?? $envValues['DB_PORT'] ?? '3306')) ?>">
                    </div>
                    <div>
                        <label for="db_database">Database Name</label>
                        <input id="db_database" name="db_database" type="text" required value="<?= $e((string) ($_POST['db_database'] ?? $envValues['DB_DATABASE'] ?? '')) ?>" placeholder="u123456_kenyaauto">
                    </div>
                    <div>
                        <label for="db_username">Username</label>
                        <input id="db_username" name="db_username" type="text" required value="<?= $e((string) ($_POST['db_username'] ?? $envValues['DB_USERNAME'] ?? '')) ?>" placeholder="u123456_admin">
                    </div>
                    <div>
                        <label for="db_password">Password</label>
                        <input id="db_password" name="db_password" type="password" value="" placeholder="••••••••">
                    </div>
                </div>
                <div class="actions">
                    <button type="submit" class="btn btn-red">Test MySQL / MariaDB Connection</button>
                    <a href="/install" class="btn btn-green">Launch Web Installer (/install) →</a>
                    <a href="?format=json<?= $providedToken !== '' ? '&token='.urlencode($providedToken) : '' ?>" class="btn" style="background:#1e293b;color:#e2e8f0;">View JSON Report</a>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <footer>
        Remitova — Pure PHP / Laravel Edition &bull; MySQL &amp; MariaDB Only &bull; Zero Node.js Build Pipeline
    </footer>
</div>
</body>
</html>
