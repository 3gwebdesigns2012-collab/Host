<?php
// TEMPORARY one-shot: locate which remitova template file fatals on WHMCS 9.0
// by swapping candidates with templates/six equivalents server-side and re-testing.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(240);
if (!hash_equals('28428d58e938695b43234f52c216040c', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
$pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
$st->execute(['Template', 'remitova', 'remitova']);

$base = __DIR__ . '/whmcs/templates/';
$remDir = $base . 'remitova/';
$sixDir = $base . 'six/';

function login_status() {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 20, 'header' => "User-Agent: rv-tplbin\r\n")));
    $r = @file_get_contents('https://remitova.co.ke/whmcs/index.php?rp=/login', false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    return $code;
}
function swap_test($rel, $remDir, $sixDir) {
    $dst = $remDir . $rel;
    $src = $sixDir . $rel;
    if (!is_file($src) || !is_file($dst)) { return 'skip'; }
    $backup = file_get_contents($dst);
    copy($src, $dst);
    $code = login_status();
    file_put_contents($dst, $backup);
    return $code;
}
function list_tpls($dir, $prefix = '') {
    $out = array();
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'index.php') { continue; }
        $p = $dir . $f;
        $rel = $prefix . $f;
        if (is_dir($p)) {
            if (in_array($f, array('css', 'js', 'img', 'images', 'fonts', 'oauth', 'store', 'error'))) { continue; }
            $out = array_merge($out, list_tpls($p, $rel . '/'));
        } elseif (preg_match('/\.(tpl|yaml)$/', $f)) {
            $out[] = $rel;
        }
    }
    return $out;
}

echo 'baseline=' . login_status() . "\n";

// Stage 1: linear pass over the login render chain (fast, most likely files).
$chain = array(
    'theme.yaml',
    'header.tpl', 'footer.tpl', 'login.tpl',
    'includes/head.tpl', 'includes/navbar.tpl', 'includes/pageheader.tpl',
    'includes/flashmessage.tpl', 'includes/linkedaccounts.tpl', 'includes/breadcrumb.tpl',
    'includes/captcha.tpl', 'includes/generate-password.tpl', 'includes/sidebar.tpl',
    'includes/pwstrength.tpl', 'includes/alert.tpl', 'includes/panel.tpl',
    'includes/tablelist.tpl', 'includes/subheader.tpl', 'includes/validateuser.tpl',
    'includes/verifyemail.tpl', 'includes/confirmation.tpl', 'includes/modal.tpl',
    'includes/active-products-services-item.tpl',
);
$found = null;
foreach ($chain as $rel) {
    $c = swap_test($rel, $remDir, $sixDir);
    echo 'chain ' . $rel . ' => ' . $c . "\n";
    if ($c === '200') { $found = $rel; break; }
}
if ($found === null) {
    // Stage 2: full-dir swap to confirm the template set is the culprit at all.
    $bak = $remDir . '.bak/';
    if (is_dir($bak)) { echo "bak exists - abort\n"; }
    else {
        rename($remDir, $bak);
        mkdir($remDir);
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sixDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            $t = $remDir . substr($f->getPathname(), strlen($sixDir));
            if ($f->isDir()) { if (!is_dir($t)) { mkdir($t, 0755, true); } }
            else { @mkdir(dirname($t), 0755, true); copy($f->getPathname(), $t); }
        }
        $c = login_status();
        echo 'fullswap=' . $c . "\n";
        // restore
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($remDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($remDir);
        rename($bak, $remDir);
        if ($c === '200') {
            // Stage 3: binary search over every tpl/yaml in the set.
            $all = list_tpls($remDir);
            echo 'candidates=' . count($all) . "\n";
            $found = bin_search($all, $remDir, $sixDir);
            echo 'culprit=' . var_export($found, true) . "\n";
        }
    }
} else {
    echo 'culprit=' . $found . "\n";
}
function bin_search($list, $remDir, $sixDir) {
    if (count($list) === 0) { return null; }
    if (count($list) === 1) {
        $c = swap_test($list[0], $remDir, $sixDir);
        echo 'bin single ' . $list[0] . ' => ' . $c . "\n";
        return $c === '200' ? $list[0] : null;
    }
    $mid = (int) ceil(count($list) / 2);
    $a = array_slice($list, 0, $mid);
    $b = array_slice($list, $mid);
    $ca = swap_group($a, $remDir, $sixDir);
    echo 'bin A(' . count($a) . ') => ' . $ca . "\n";
    if ($ca === '200') { return bin_search($a, $remDir, $sixDir); }
    $cb = swap_group($b, $remDir, $sixDir);
    echo 'bin B(' . count($b) . ') => ' . $cb . "\n";
    if ($cb === '200') { return bin_search($b, $remDir, $sixDir); }
    return 'INTERACTION';
}
function swap_group($rels, $remDir, $sixDir) {
    $bk = array();
    foreach ($rels as $rel) {
        $dst = $remDir . $rel; $src = $sixDir . $rel;
        if (!is_file($src) || !is_file($dst)) { continue; }
        $bk[$rel] = file_get_contents($dst);
        copy($src, $dst);
    }
    $code = login_status();
    foreach ($bk as $rel => $data) { file_put_contents($remDir . $rel, $data); }
    return $code;
}

$st->execute(['Template', 'six', 'six']);
echo "Template=six restored\nOK";
@unlink(__FILE__);
