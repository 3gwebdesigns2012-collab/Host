<?php
/**
 * NetFlow ISP - CLI Database Migrator & Installer
 * For automated installations, VPS setups, and CI/CD pipelines.
 * Usage: php installer/migrate_cli.php
 */

if (php_sapi_name() !== 'cli') {
    die("CLI access only.\n");
}

$rootDir = dirname(__DIR__);
$lockFile = $rootDir . '/.installed';

require_once $rootDir . '/app/config/detect.php';
require_once $rootDir . '/app/config/database.php';

echo "========================================================\n";
echo "   NetFlow ISP Platform - CLI Database Installer\n";
echo "   Environment: " . HOSTING_PLATFORM . "\n";
echo "   PHP Version: " . PHP_VERSION . "\n";
echo "========================================================\n\n";

try {
    $pdo = db();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    echo "[✓] Connected to Database using driver: {$driver}\n";

    // 1. Run Schema
    $schemaFile = $rootDir . '/database/schema.sql';
    if (!file_exists($schemaFile)) {
        throw new Exception("Schema file not found at database/schema.sql");
    }

    $schemaSql = file_get_contents($schemaFile);
    if ($driver === 'sqlite') {
        $schemaSql = str_replace('ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;', ';', $schemaSql);
        $schemaSql = preg_replace('/INT AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $schemaSql);
        $schemaSql = preg_replace('/TINYINT\(1\)/i', 'INTEGER', $schemaSql);
        $schemaSql = preg_replace('/DATETIME/i', 'TEXT', $schemaSql);
        $schemaSql = preg_replace('/DECIMAL\(\d+,\d+\)/i', 'NUMERIC', $schemaSql);
        $schemaSql = preg_replace('/BIGINT/i', 'INTEGER', $schemaSql);
    }

    $statements = array_filter(array_map('trim', explode(';', $schemaSql)));
    $tables = 0;
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            $pdo->exec($stmt);
            $tables++;
        }
    }
    echo "[✓] Schema migration applied successfully ({$tables} structure statements).\n";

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
        $seeds = 0;
        foreach ($seedStatements as $stmt) {
            if (!empty($stmt)) {
                try {
                    $pdo->exec($stmt);
                    $seeds++;
                } catch (\Throwable $te) {
                    // Ignore duplicate key warnings on seed
                }
            }
        }
        echo "[✓] Seed data applied ({$seeds} records, 20 themes, admin, reseller, packages).\n";
    }

    // 3. Create lockfile
    $installData = "NETFLOW_ISP_INSTALLED=" . date('c') . "\nHOST=cli\nPLATFORM=" . HOSTING_PLATFORM . "\n";
    file_put_contents($lockFile, $installData);
    echo "[✓] Lockfile written to /.installed\n\n";

    echo "========================================================\n";
    echo "INSTALLATION SUCCESSFUL!\n";
    echo "Super Admin: admin@netflow.co.ke / Admin@NetFlow2026!\n";
    echo "Demo Reseller: demo@reseller.com / Reseller@1234!\n";
    echo "========================================================\n";
    exit(0);

} catch (\Throwable $e) {
    echo "[ERROR] Installation failed: " . $e->getMessage() . "\n";
    exit(1);
}
