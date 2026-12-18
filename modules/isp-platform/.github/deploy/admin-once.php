<?php
/**
 * One-shot platform-administrator bootstrap for hosts without a terminal.
 *
 * Uploaded by the deploy workflow as deploy-once.php (the only one-shot script name the web
 * root's .htaccess serves directly). Protected by POST + Bearer token. The workflow substitutes
 * the token hash, the administrator e-mail and a bcrypt hash computed on the runner, so the
 * plaintext password never reaches the server. Creates the main_admin user, or resets the password
 * of an existing main_admin; refuses to escalate a non-admin account; removes itself afterwards.
 */
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

const TOKEN_HASH = '__TOKEN_HASH__';
const ADMIN_EMAIL = '__ADMIN_EMAIL__';
const PASSWORD_HASH = '__PASSWORD_HASH__';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ignore_user_abort(true);
@set_time_limit(120);

$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals(TOKEN_HASH, hash('sha256', trim($matches[1])))) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

$ok = false;
$detail = null;
$action = null;

try {
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $now = now();
    $existing = DB::table('users')->where('email', ADMIN_EMAIL)->first();
    if ($existing !== null && $existing->role !== 'main_admin') {
        throw new RuntimeException('the e-mail already belongs to a non-admin account; refusing role escalation');
    }
    if ($existing === null) {
        DB::table('users')->insert([
            'name' => 'Platform Administrator',
            'email' => ADMIN_EMAIL,
            'role' => 'main_admin',
            'password' => PASSWORD_HASH,
            'verified_at' => $now,
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $action = 'created';
    } else {
        DB::table('users')->where('id', $existing->id)->update([
            'password' => PASSWORD_HASH,
            'role' => 'main_admin',
            'verified_at' => $existing->verified_at ?? $now,
            'email_verified_at' => $existing->email_verified_at ?? $now,
            'updated_at' => $now,
        ]);
        $action = 'password_reset';
    }
    $ok = true;
} catch (Throwable $e) {
    $detail = get_class($e).': '.$e->getMessage();
    error_log('RemitOva administrator bootstrap failed: '.$detail);
} finally {
    @unlink(__FILE__);
}

http_response_code($ok ? 200 : 500);
echo json_encode($ok
    ? ['status' => 'initialized', 'administrator' => $action, 'email' => ADMIN_EMAIL]
    : ['status' => 'failed', 'detail' => $detail]);
