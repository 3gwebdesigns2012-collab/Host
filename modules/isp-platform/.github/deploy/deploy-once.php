<?php
/**
 * One-shot deployment installer for hosts without a terminal.
 *
 * Uploaded (by the deploy workflow) next to the chunked, randomly named archive of the complete
 * Laravel application (large single FTPS data transfers are reset by the host, small ones are
 * not). Protected by POST + Bearer token; all placeholders are substituted by the workflow. It
 * reassembles and verifies the archive, replaces the web root with its contents, rebuilds the
 * database from migrations and seeders, then removes the archive and itself.
 */
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

const TOKEN_HASH = '__TOKEN_HASH__';
const ARCHIVE_NAME = '__ZIP_NAME__';
const CHUNK_COUNT = __CHUNK_COUNT__;
const ARCHIVE_SIZE = __ARCHIVE_SIZE__;
const ARCHIVE_SHA256 = '__ARCHIVE_SHA256__';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ignore_user_abort(true);
@set_time_limit(600);

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    $entries = iterator_to_array(new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS), false);
    foreach ($entries as $item) {
        removeTree($item->getPathname());
    }
    @rmdir($path);
}

$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals(TOKEN_HASH, hash('sha256', trim($matches[1])))) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

$root = __DIR__;
$archivePath = $root.'/'.ARCHIVE_NAME;
$chunkPattern = ARCHIVE_NAME.'.*.part';
$ok = false;
$detail = null;

try {
    $chunks = glob($root.'/'.$chunkPattern) ?: [];
    sort($chunks);
    if (count($chunks) !== CHUNK_COUNT) {
        throw new RuntimeException(sprintf('expected %d archive chunks, found %d', CHUNK_COUNT, count($chunks)));
    }
    $handle = fopen($archivePath, 'wb');
    if ($handle === false) {
        throw new RuntimeException('cannot create the archive file');
    }
    foreach ($chunks as $chunk) {
        $input = fopen($chunk, 'rb');
        if ($input === false) {
            fclose($handle);
            throw new RuntimeException('cannot read archive chunk '.basename($chunk));
        }
        stream_copy_to_stream($input, $handle);
        fclose($input);
    }
    fclose($handle);
    clearstatcache(true, $archivePath);
    if (filesize($archivePath) !== ARCHIVE_SIZE) {
        throw new RuntimeException('archive size mismatch after assembling chunks');
    }
    if (!hash_equals(ARCHIVE_SHA256, (string) hash_file('sha256', $archivePath))) {
        throw new RuntimeException('archive checksum mismatch after assembling chunks');
    }
    // Open the archive before touching the web root so a bad archive never takes the old site down.
    $zip = class_exists('ZipArchive') ? new ZipArchive() : null;
    if ($zip !== null) {
        $code = $zip->open($archivePath);
        if ($code !== true) {
            throw new RuntimeException('cannot open deployment archive (code '.$code.')');
        }
    } else {
        $probe = new PharData($archivePath);
        unset($probe);
    }
    // Refuse to wipe anything that looks like a hosting account home instead of a web root.
    foreach (['public_html', 'domains', '.bashrc', '.cagefs', '.trash', '.ftpquota'] as $marker) {
        if (file_exists($root.'/'.$marker)) {
            throw new RuntimeException('refusing to replace a directory that looks like an account home ('.$marker.' present); HOSTINGER_FTP_DIR points at the wrong place');
        }
    }
    // Replace the previous site: everything except this installer and the archive.
    $entries = iterator_to_array(new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS), false);
    foreach ($entries as $item) {
        if (in_array($item->getFilename(), [basename(__FILE__), ARCHIVE_NAME], true) || fnmatch($chunkPattern, $item->getFilename())) {
            continue;
        }
        removeTree($item->getPathname());
    }
    if ($zip !== null) {
        if (!$zip->extractTo($root)) {
            $zip->close();
            throw new RuntimeException('extracting the deployment archive failed');
        }
        $zip->close();
    } else {
        (new PharData($archivePath))->extractTo($root, null, true);
    }
    foreach (['storage/app/public', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        if (!is_dir($root.'/'.$dir)) {
            @mkdir($root.'/'.$dir, 0755, true);
        }
    }
    @chmod($root.'/.env', 0600);

    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
        throw new RuntimeException('migration failed');
    }
    if (Artisan::call('db:seed', ['--force' => true]) !== 0) {
        throw new RuntimeException('seeding failed');
    }
    $ok = true;
} catch (Throwable $e) {
    $detail = get_class($e).': '.$e->getMessage();
    error_log('RemitOva deployment initialization failed: '.$detail);
} finally {
    foreach (glob($root.'/'.$chunkPattern) ?: [] as $chunk) {
        @unlink($chunk);
    }
    @unlink($archivePath);
    @unlink(__FILE__);
}

http_response_code($ok ? 200 : 500);
echo json_encode($ok ? ['status' => 'initialized'] : ['status' => 'failed', 'detail' => $detail]);
