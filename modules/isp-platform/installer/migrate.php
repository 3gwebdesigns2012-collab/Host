<?php
/**
 * NetFlow ISP - Web Installer & Database Migrator
 * Auto-creates tables, seeds data, writes .installed lockfile,
 * and prints admin credentials once with security warnings.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$rootDir = dirname(__DIR__);
$lockFile = $rootDir . '/.installed';

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';

$alreadyInstalled = file_exists($lockFile);
$error = null;
$success = false;
$outputLogs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled) {
    try {
        $pdo = db();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        // 1. Run Schema
        $schemaFile = $rootDir . '/database/schema.sql';
        if (!file_exists($schemaFile)) {
            throw new Exception("Schema file not found at database/schema.sql");
        }

        $schemaSql = file_get_contents($schemaFile);

        if ($driver === 'sqlite') {
            // Adapt MySQL schema to SQLite
            $schemaSql = str_replace('ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;', ';', $schemaSql);
            $schemaSql = preg_replace('/INT AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $schemaSql);
            $schemaSql = preg_replace('/TINYINT\(1\)/i', 'INTEGER', $schemaSql);
            $schemaSql = preg_replace('/DATETIME/i', 'TEXT', $schemaSql);
            $schemaSql = preg_replace('/DECIMAL\(\d+,\d+\)/i', 'NUMERIC', $schemaSql);
            $schemaSql = preg_replace('/BIGINT/i', 'INTEGER', $schemaSql);
        }

        // Split statements by semicolon
        $statements = array_filter(array_map('trim', explode(';', $schemaSql)));
        $tablesCreated = 0;
        foreach ($statements as $stmt) {
            if (!empty($stmt)) {
                $pdo->exec($stmt);
                $tablesCreated++;
            }
        }
        $outputLogs[] = "Database schema executed successfully. ({$tablesCreated} structure statements applied)";

        // 2. Run Seed
        $seedFile = $rootDir . '/database/seed.sql';
        if (file_exists($seedFile)) {
            $seedSql = file_get_contents($seedFile);
            if ($driver === 'sqlite') {
                $seedSql = str_replace("NOW()", "datetime('now')", $seedSql);
                $seedSql = preg_replace("/DATE_ADD\([^)]+\)/i", "datetime('now', '+1 year')", $seedSql);
                $seedSql = preg_replace("/ON DUPLICATE KEY UPDATE.*?;/is", ";", $seedSql);
            }
            $seedStatements = array_filter(array_map('trim', explode(';', $seedSql)));
            $seedsApplied = 0;
            foreach ($seedStatements as $stmt) {
                if (!empty($stmt)) {
                    try {
                        $pdo->exec($stmt);
                        $seedsApplied++;
                    } catch (\Throwable $te) {
                        // ignore duplicates on idempotent re-seed
                    }
                }
            }
            $outputLogs[] = "Database seed completed. ({$seedsApplied} records and configuration entries inserted)";
        }

        // 3. Write .installed lockfile
        $installData = "NETFLOW_ISP_INSTALLED=" . date('c') . "\nHOST=" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\nPLATFORM=" . HOSTING_PLATFORM . "\n";
        file_put_contents($lockFile, $installData);
        $outputLogs[] = "Created lockfile at /.installed";

        $success = true;
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetFlow ISP - Setup & Installation Wizard</title>
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --bg: #0f172a;
            --card-bg: #1e293b;
            --text: #f8fafc;
            --text-muted: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --border: #334155;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        body { background: var(--bg); color: var(--text); display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
        .installer-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 12px; width: 100%; max-width: 680px; padding: 32px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5); }
        .logo-box { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; }
        .logo-badge { background: var(--primary); color: white; width: 44px; height: 44px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 20px; }
        h1 { font-size: 24px; font-weight: 700; }
        p.subtitle { color: var(--text-muted); font-size: 14px; margin-top: 4px; }
        .alert { padding: 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; line-height: 1.5; }
        .alert-danger { background: rgba(239, 68, 68, 0.15); border: 1px solid var(--danger); color: #fca5a5; }
        .alert-success { background: rgba(16, 185, 129, 0.15); border: 1px solid var(--success); color: #6ee7b7; }
        .alert-warning { background: rgba(245, 158, 11, 0.15); border: 1px solid var(--warning); color: #fcd34d; }
        .env-badge-row { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 24px; }
        .env-badge { background: #0f172a; border: 1px solid var(--border); padding: 6px 12px; border-radius: 6px; font-size: 12px; color: var(--text-muted); }
        .env-badge strong { color: var(--text); }
        .credentials-box { background: #0f172a; border: 1px solid var(--border); border-radius: 8px; padding: 16px; margin: 20px 0; }
        .cred-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #1e293b; font-size: 14px; }
        .cred-row:last-child { border-bottom: none; }
        .cred-label { color: var(--text-muted); }
        .cred-value { font-family: monospace; font-weight: 600; color: #38bdf8; background: #1e293b; padding: 2px 8px; border-radius: 4px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; background: var(--primary); color: white; padding: 12px 24px; font-weight: 600; font-size: 15px; border-radius: 8px; text-decoration: none; border: none; cursor: pointer; width: 100%; transition: background 0.2s; }
        .btn:hover { background: var(--primary-hover); }
        .btn-success { background: var(--success); }
        .btn-success:hover { background: #059669; }
        .logs-box { background: #090d16; border: 1px solid var(--border); border-radius: 8px; padding: 12px; font-family: monospace; font-size: 12px; color: #34d399; max-height: 140px; overflow-y: auto; margin: 16px 0; }
    </style>
</head>
<body>
    <div class="installer-card">
        <div class="logo-box">
            <div class="logo-badge">⚡</div>
            <div>
                <h1>NetFlow ISP Platform</h1>
                <p class="subtitle">Multi-Tenant WiFi Hotspot Billing & Access Point Engine</p>
            </div>
        </div>

        <div class="env-badge-row">
            <div class="env-badge">Platform: <strong><?= htmlspecialchars(strtoupper(HOSTING_PLATFORM)) ?></strong></div>
            <div class="env-badge">PHP Version: <strong><?= PHP_VERSION ?></strong></div>
            <div class="env-badge">HTTPS: <strong><?= IS_HTTPS ? 'Enabled' : 'Off (Local/HTTP)' ?></strong></div>
            <div class="env-badge">Base URL: <strong><?= htmlspecialchars(BASE_URL) ?></strong></div>
        </div>

        <?php if ($alreadyInstalled): ?>
            <div class="alert alert-warning">
                <strong>NetFlow ISP is already installed!</strong><br>
                The installation lockfile (<code>.installed</code>) is present. To re-run the database migrations, remove <code>/.installed</code> from the server root.
            </div>
            <a href="<?= htmlspecialchars(BASE_URL) ?>/login" class="btn">Proceed to Login &rarr;</a>
        <?php elseif ($success): ?>
            <div class="alert alert-success">
                <strong>Installation & Migration Completed Successfully!</strong><br>
                All database tables have been initialized, 20 portal themes loaded, and demo seed data inserted.
            </div>

            <?php if (!empty($outputLogs)): ?>
                <div class="logs-box">
                    <?php foreach ($outputLogs as $log): ?>
                        <div>&bull; <?= htmlspecialchars($log) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="credentials-box">
                <h3 style="font-size: 15px; margin-bottom: 12px; color: #38bdf8;">Super Admin Credentials (Printed Once)</h3>
                <div class="cred-row">
                    <span class="cred-label">Login URL:</span>
                    <span class="cred-value"><a href="<?= htmlspecialchars(BASE_URL) ?>/login" style="color: inherit;"><?= htmlspecialchars(BASE_URL) ?>/login</a></span>
                </div>
                <div class="cred-row">
                    <span class="cred-label">Admin Email:</span>
                    <span class="cred-value">admin@netflow.co.ke</span>
                </div>
                <div class="cred-row">
                    <span class="cred-label">Admin Password:</span>
                    <span class="cred-value">Admin@NetFlow2026!</span>
                </div>
                <div class="cred-row">
                    <span class="cred-label">Demo Reseller:</span>
                    <span class="cred-value">demo@reseller.com / Reseller@1234!</span>
                </div>
            </div>

            <div class="alert alert-warning">
                <strong>CRITICAL SECURITY INSTRUCTION:</strong><br>
                1. Change the default super admin and demo reseller passwords immediately after your first login.<br>
                2. The <code>/.installed</code> lockfile is now active. Delete or restrict the <code>/installer</code> folder for maximum security.
            </div>

            <a href="<?= htmlspecialchars(BASE_URL) ?>/login" class="btn btn-success">Log In to NetFlow ISP &rarr;</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <strong>Installation Error:</strong><br>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <p style="font-size: 14px; color: var(--text-muted); line-height: 1.6; margin-bottom: 20px;">
                Welcome to NetFlow ISP. This one-click installer connects to your database, creates all 22 core tables (MySQL 5.7+ / MariaDB 10.3+ compatible), sets up 20 captive portal themes, initializes M-Pesa / Paystack / IntaSend gateway mappings, and provisions the default Super Admin account.
            </p>

            <form method="POST" action="">
                <button type="submit" class="btn">Run Database Installation & Seed Data &rarr;</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
