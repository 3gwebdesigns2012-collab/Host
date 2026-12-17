<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$basePath = dirname(__DIR__);

// 1. Ensure essential writable Laravel directories exist after ZIP/FTP uploads to Hostinger
foreach ([
    $basePath.'/bootstrap/cache',
    $basePath.'/storage/app/public',
    $basePath.'/storage/app/private/imports',
    $basePath.'/storage/framework/cache/data',
    $basePath.'/storage/framework/sessions',
    $basePath.'/storage/framework/views',
    $basePath.'/storage/logs',
    $basePath.'/public/uploads/avatars',
    $basePath.'/public/uploads/listings',
    $basePath.'/public/uploads/professionals',
    $basePath.'/public/uploads/branding',
] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// 2. Friendly setup screen instead of blank HTTP 500 when vendor/ is not installed yet
$autoloadPath = $basePath.'/vendor/autoload.php';
if (! file_exists($autoloadPath)) {
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    $setupHost = htmlspecialchars((string) ($_SERVER['HTTP_HOST'] ?? 'Marketplace'), ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>Setup Required — '.$setupHost.'</title>'
        .'<style>body{font-family:system-ui,-apple-system,sans-serif;background:#0b1325;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}'
        .'.card{max-width:580px;background:#111c36;border:1px solid #334155;border-radius:16px;padding:32px;line-height:1.6}'
        .'h1{margin:0 0 10px;color:#fff;font-size:22px}code{background:#020617;padding:3px 8px;border-radius:6px;color:#34d399;font-size:13px}'
        .'pre{background:#020617;padding:14px;border-radius:10px;overflow:auto;color:#34d399;font-size:13px}'
        .'a{display:inline-block;margin-top:12px;background:#dc2626;color:#fff;text-decoration:none;padding:10px 18px;border-radius:10px;font-weight:700}</style></head><body>'
        .'<div class="card"><h1>Composer Dependencies Not Installed Yet</h1>'
        .'<p><code>vendor/autoload.php</code> was not found. On Hostinger SSH, run:</p>'
        .'<pre>composer install --no-dev --prefer-dist --optimize-autoloader</pre>'
        .'<p>Then open <code>/install</code> to finish configuring MySQL, SMTP, SMS, and your Super Admin login.</p>'
        .'<a href="/detect.php">Open Server Environment Check (/detect.php) →</a></div></body></html>';
    exit;
}

// 3. Before installation completes, prevent MissingAppKeyException HTTP 500 on fresh Hostinger upload
$lockFile = $basePath.'/storage/installed.lock';
$envFile = $basePath.'/.env';
$envExample = $basePath.'/.env.example';
if (! file_exists($lockFile)) {
    if (! file_exists($envFile) && file_exists($envExample) && is_writable($basePath)) {
        @copy($envExample, $envFile);
    }
    if (file_exists($envFile) && is_writable($envFile)) {
        $envRaw = (string) @file_get_contents($envFile);
        if (preg_match('/^APP_KEY=\s*$/m', $envRaw)) {
            $generatedKey = 'base64:'.base64_encode(random_bytes(32));
            $envRaw = (string) preg_replace('/^APP_KEY=\s*$/m', 'APP_KEY='.$generatedKey, $envRaw, 1);
            @file_put_contents($envFile, $envRaw, LOCK_EX);
        } elseif (! preg_match('/^APP_KEY=/m', $envRaw)) {
            $generatedKey = 'base64:'.base64_encode(random_bytes(32));
            @file_put_contents($envFile, $envRaw."\nAPP_KEY=".$generatedKey."\n", LOCK_EX);
        }
    }
}

// 4. Maintenance mode check
if (file_exists($maintenance = $basePath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// 5. Register Composer autoloader & handle request through Laravel 12
require $autoloadPath;

(require_once $basePath.'/bootstrap/app.php')
    ->handleRequest(Request::capture());
