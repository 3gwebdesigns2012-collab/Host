<?php
/**
 * One-time clean Laravel reinstall that preserves production state.
 *
 * This installer is uploaded to the project root, public/, and public_html/ so it works with either
 * supported hPanel document root while installing the complete Laravel release. It requires the existing
 * .env, stages and verifies the complete release before removing old application files, preserves
 * storage/, upload directories, .well-known/, and SQLite database files, then runs pending migrations only. It never
 * runs migrate:fresh or seeders.
 */
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

const TOKEN_HASH = '__TOKEN_HASH__';
const ARCHIVE_NAME = '__ZIP_NAME__';
const CHUNK_COUNT = __CHUNK_COUNT__;
const ARCHIVE_SIZE = __ARCHIVE_SIZE__;
const ARCHIVE_SHA256 = '__ARCHIVE_SHA256__';
const RELEASE = '__RELEASE__';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ignore_user_abort(true);
@set_time_limit(900);
ini_set('memory_limit', '512M');

function removeTree(string $path): int
{
    if (is_link($path) || is_file($path)) {
        if (!@unlink($path)) {
            throw new RuntimeException('cannot remove '.basename($path));
        }
        return 1;
    }
    if (!is_dir($path)) {
        return 0;
    }
    $removed = 0;
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
        $removed += removeTree($item->getPathname());
    }
    if (!@rmdir($path)) {
        throw new RuntimeException('cannot remove directory '.basename($path));
    }
    return $removed;
}

function isDatabaseFile(string $relative): bool
{
    return preg_match('~^database/[^/]+[.](?:sqlite3?|db)(?:-(?:wal|shm))?$~i', $relative) === 1;
}

function isPersistentPath(string $relative): bool
{
    return $relative === '.env'
        || $relative === 'storage'
        || str_starts_with($relative, 'storage/')
        || $relative === 'uploads'
        || str_starts_with($relative, 'uploads/')
        || $relative === 'public/uploads'
        || str_starts_with($relative, 'public/uploads/')
        || $relative === 'public_html/uploads'
        || str_starts_with($relative, 'public_html/uploads/')
        || $relative === 'public_html/.well-known'
        || str_starts_with($relative, 'public_html/.well-known/')
        || $relative === '.well-known'
        || str_starts_with($relative, '.well-known/')
        || $relative === 'public/.well-known'
        || str_starts_with($relative, 'public/.well-known/')
        || isDatabaseFile($relative);
}

function copyReleaseTree(string $source, string $target, string $relative = ''): int
{
    if ($relative !== '' && isPersistentPath($relative)) {
        return 0;
    }
    if (is_dir($source) && !is_link($source)) {
        if (!is_dir($target) && !@mkdir($target, 0755, true) && !is_dir($target)) {
            throw new RuntimeException('cannot create release directory '.($relative ?: '.'));
        }
        $copied = 0;
        foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $item) {
            $child = $relative === '' ? $item->getFilename() : $relative.'/'.$item->getFilename();
            $copied += copyReleaseTree($item->getPathname(), $target.'/'.$item->getFilename(), $child);
        }
        @chmod($target, 0755);
        return $copied;
    }
    if (is_link($source)) {
        throw new RuntimeException('release contains an unexpected symbolic link at '.$relative);
    }
    if (!is_file($source) || !@copy($source, $target)) {
        throw new RuntimeException('cannot install release file '.$relative);
    }
    @chmod($target, 0644);
    return 1;
}

/** Create the two supported public-storage links without replacing existing user paths. */
function ensurePublicStorageLinks(string $root): void
{
    $target = $root.'/storage/app/public';
    foreach (['public/storage', 'public_html/storage'] as $relative) {
        $link = $root.'/'.$relative;
        if (is_link($link)) {
            if (realpath($link) !== realpath($target)) {
                error_log('RemitOva storage-link warning: '.$relative.' is an existing symlink to an unexpected target; it was left unchanged.');
            }
            continue;
        }
        if (file_exists($link)) {
            error_log('RemitOva storage-link warning: '.$relative.' already exists and is not a symlink; it was left unchanged.');
            continue;
        }
        if (!@symlink($target, $link)) {
            error_log('RemitOva storage-link warning: could not create '.$relative.'; run php artisan storage:link after deployment if public uploads are needed.');
        }
    }
}

/** Delete old application files but retain environment, user data and any local SQLite store. */
function cleanApplicationRoot(string $root, string $stageName, string $archiveName, int &$removed): void
{
    foreach (new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS) as $item) {
        $name = $item->getFilename();
        $path = $item->getPathname();
        if ($name === '.env' || $name === 'storage' || $name === 'uploads' || $name === '.well-known'
            || $name === $stageName || $name === $archiveName
            || str_starts_with($name, $archiveName.'.')
            || $name === 'deploy-once.php' || $name === 'deploy-update.php') {
            continue;
        }
        if ($name === 'database' && is_dir($path) && !is_link($path)) {
            foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $databaseItem) {
                $relative = 'database/'.$databaseItem->getFilename();
                if (!isPersistentPath($relative)) {
                    $removed += removeTree($databaseItem->getPathname());
                }
            }
            continue;
        }
        if ($name === 'public' && is_dir($path) && !is_link($path)) {
            foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $publicItem) {
                $publicName = $publicItem->getFilename();
                if ($publicName === '.well-known' || $publicName === 'uploads' || $publicName === 'deploy-once.php'
                    || ($publicName === 'storage' && !is_link($publicItem->getPathname()))) {
                    continue;
                }
                $removed += removeTree($publicItem->getPathname());
            }
            continue;
        }
        if ($name === 'public_html' && is_dir($path) && !is_link($path)) {
            foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $compatItem) {
                $compatName = $compatItem->getFilename();
                if ($compatName === '.well-known' || $compatName === 'uploads' || $compatName === 'deploy-once.php'
                    || ($compatName === 'storage' && !is_link($compatItem->getPathname()))) {
                    continue;
                }
                $removed += removeTree($compatItem->getPathname());
            }
            continue;
        }
        // These temporary files are intentionally removed in the final cleanup, after extraction.
        if ($name === 'public' && is_link($path)) {
            throw new RuntimeException('public/ is a symbolic link; refusing to replace an ambiguous document root');
        }
        $removed += removeTree($path);
    }
}

/**
 * The installer and chunks are written beside the Laravel application. The public copy executes
 * with __DIR__ ending in /public, while the root copy executes directly from the app root.
 */
$hasRootApplication = is_file(__DIR__.'/artisan') || is_file(__DIR__.'/bootstrap/app.php') || is_file(__DIR__.'/vendor/autoload.php');
$root = $hasRootApplication ? __DIR__ : (is_file(dirname(__DIR__).'/.env') ? dirname(__DIR__) : __DIR__);
$archivePath = $root.'/'.ARCHIVE_NAME;
$chunkPattern = ARCHIVE_NAME.'.*.part';
$stagePath = null;
$ok = false;
$detail = null;
$installed = 0;
$removed = 0;
$migrations = null;

$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals(TOKEN_HASH, hash('sha256', trim($matches[1])))) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

try {
    // Refuse an FTP account home, an absent environment, or a target that does not resemble an
    // existing Laravel deployment. These guards run before the first application file is removed.
    foreach (['domains', '.bashrc', '.cagefs', '.trash', '.ftpquota'] as $marker) {
        if (file_exists($root.'/'.$marker)) {
            throw new RuntimeException('refusing to clean a directory that looks like an account home ('.$marker.' present); HOSTINGER_FTP_DIR points at the wrong place');
        }
    }
    if (!is_file($root.'/.env') || is_link($root.'/.env')) {
        throw new RuntimeException('existing regular .env is required; nothing was removed');
    }
    $appMarkers = ['artisan', 'bootstrap/app.php', 'vendor/autoload.php', 'public'];
    $hasApplication = false;
    foreach ($appMarkers as $marker) {
        if (is_file($root.'/'.$marker)) {
            $hasApplication = true;
            break;
        }
    }
    if (!$hasApplication) {
        throw new RuntimeException('the selected directory does not contain an existing application; nothing was removed');
    }
    if (is_link($root.'/public') || is_link($root.'/public_html') || is_link($root.'/database')) {
        throw new RuntimeException('public/, public_html/ or database/ is a symbolic link; refusing to clean an ambiguous layout');
    }

    $chunks = glob($root.'/'.$chunkPattern) ?: [];
    sort($chunks);
    if (count($chunks) !== CHUNK_COUNT) {
        throw new RuntimeException(sprintf('expected %d archive chunks, found %d', CHUNK_COUNT, count($chunks)));
    }
    $handle = @fopen($archivePath, 'wb');
    if ($handle === false) {
        throw new RuntimeException('cannot create the deployment archive');
    }
    foreach ($chunks as $chunk) {
        $input = @fopen($chunk, 'rb');
        if ($input === false) {
            fclose($handle);
            throw new RuntimeException('cannot read archive chunk '.basename($chunk));
        }
        stream_copy_to_stream($input, $handle);
        fclose($input);
    }
    fclose($handle);
    clearstatcache(true, $archivePath);
    if (!is_file($archivePath) || filesize($archivePath) !== ARCHIVE_SIZE) {
        throw new RuntimeException('archive size mismatch after assembling chunks');
    }
    if (!hash_equals(ARCHIVE_SHA256, (string) hash_file('sha256', $archivePath))) {
        throw new RuntimeException('archive checksum mismatch after assembling chunks');
    }
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive is not available on this host');
    }
    $zip = new ZipArchive();
    $code = $zip->open($archivePath);
    if ($code !== true) {
        throw new RuntimeException('cannot open deployment archive (code '.$code.')');
    }

    $entries = [];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $name = (string) $zip->getNameIndex($index);
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\')
            || preg_match('~(^|/)\.\.?($|/)~', $name) === 1) {
            $zip->close();
            throw new RuntimeException('archive contains an unsafe path');
        }
        if (str_ends_with($name, '/')) {
            continue;
        }
        if ($name === '.env') {
            $zip->close();
            throw new RuntimeException('preserve-mode archive unexpectedly contains .env');
        }
        if ($zip->getExternalAttributesIndex($index, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
            $type = (($attributes >> 16) & 0170000);
            if ($type !== 0 && $type !== 0100000 && $type !== 0040000) {
                $zip->close();
                throw new RuntimeException('archive contains a non-regular file at '.$name);
            }
        }
        $entries[] = $name;
    }
    $required = ['.htaccess', 'artisan', 'vendor/autoload.php', 'bootstrap/app.php',
        'public/index.php', 'public/.htaccess', 'public/detect.php',
        'public_html/index.php', 'public_html/.htaccess', 'public_html/detect.php',
        'bootstrap/cache/packages.php'];
    foreach ($required as $path) {
        if (!in_array($path, $entries, true)) {
            $zip->close();
            throw new RuntimeException('archive is missing canonical Laravel file '.$path);
        }
    }

    // Fully extract and validate into a hidden staging directory before cleaning the live code.
    $stageName = '.netbill-stage-'.bin2hex(random_bytes(8));
    $stagePath = $root.'/'.$stageName;
    if (!@mkdir($stagePath, 0700)) {
        $zip->close();
        throw new RuntimeException('cannot create a private staging directory');
    }
    if (!$zip->extractTo($stagePath)) {
        $zip->close();
        throw new RuntimeException('extracting the verified archive into staging failed');
    }
    $zip->close();
    foreach ($required as $path) {
        if (!is_file($stagePath.'/'.$path)) {
            throw new RuntimeException('staged archive is incomplete at '.$path);
        }
    }

    // The existing .env is retained exactly; only the surrounding Laravel release files are replaced.
    cleanApplicationRoot($root, $stageName, ARCHIVE_NAME, $removed);
    $installed = copyReleaseTree($stagePath, $root);
    removeTree($stagePath);
    $stagePath = null;
    @chmod($root.'/.env', 0600);

    foreach (['storage/app/public', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        if (!is_dir($root.'/'.$dir) && !@mkdir($root.'/'.$dir, 0755, true) && !is_dir($root.'/'.$dir)) {
            throw new RuntimeException('cannot create writable Laravel directory '.$dir);
        }
    }
    ensurePublicStorageLinks($root);

    $manifestFiles = array_values(array_filter($entries, static fn(string $path): bool => !isPersistentPath($path)));
    $manifest = json_encode(['release' => RELEASE, 'installed_at' => gmdate('c'), 'files' => $manifestFiles], JSON_UNESCAPED_SLASHES);
    if ($manifest === false || @file_put_contents($root.'/.netbill-manifest.json', $manifest."\n") === false) {
        throw new RuntimeException('cannot write the release manifest');
    }

    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $exit = Artisan::call('migrate', ['--force' => true]);
    $migrations = trim((string) Artisan::output());
    if ($exit !== 0) {
        throw new RuntimeException('pending migrations failed: '.mb_substr($migrations, -400));
    }
    Artisan::call('config:clear');
    Artisan::call('view:clear');
    Artisan::call('event:clear');
    $ok = true;
} catch (Throwable $e) {
    $detail = get_class($e).': '.$e->getMessage();
    error_log('RemitOva clean-preserve deployment failed: '.$detail);
} finally {
    if (is_string($stagePath) && is_dir($stagePath)) {
        try {
            removeTree($stagePath);
        } catch (Throwable $cleanupError) {
            error_log('RemitOva deployment staging cleanup failed: '.$cleanupError->getMessage());
        }
    }
    foreach (glob($root.'/'.$chunkPattern) ?: [] as $chunk) {
        @unlink($chunk);
    }
    @unlink($archivePath);
    foreach ([$root.'/deploy-once.php', $root.'/deploy-update.php', $root.'/public/deploy-once.php', $root.'/public_html/deploy-once.php', __FILE__] as $installer) {
        @unlink($installer);
    }
}

http_response_code($ok ? 200 : 500);
echo json_encode($ok
    ? ['status' => 'reinstalled', 'release' => RELEASE, 'files_installed' => $installed, 'old_files_removed' => $removed, 'migrations' => $migrations, 'preserved' => ['.env', 'storage/', 'uploads/', '.well-known/', 'public/uploads/', 'public_html/uploads/', 'database/*.sqlite|*.sqlite3|*.db']]
    : ['status' => 'failed', 'detail' => $detail]);
