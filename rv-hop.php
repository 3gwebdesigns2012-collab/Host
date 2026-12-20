<?php
// rv-hop v11 — WHMCS config driver: bootstraps WHMCS directly (require init.php),
// runs a config stage with full DB access, and reads back results.
// Trigger stage: /rv-hop.php?k=<token>&rvstage=<diag|captcha|verify>
// Read results:  /rv-hop.php?k=<token>
// DELETE at cleanup.
ob_start();
header('Content-Type: text/plain');
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || !hash_equals($tok, (string) $q['k'])) {
    http_response_code(404);
    echo "not found\n";
    exit;
}

$resultFile = sys_get_temp_dir() . '/rv-setup.result';

if (isset($q['rvstage'])) {
    $stage = (string) $q['rvstage'];
    if ($stage === 'diag') {
        @unlink($resultFile);
    }
    $log = function ($msg) use ($resultFile) {
        file_put_contents($resultFile, $msg . "\n", FILE_APPEND);
    };
    $log('== STAGE ' . date('c') . ' ' . $stage . ' (init-bootstrap) ==');
    try {
        chdir(__DIR__ . '/whmcs');
        require __DIR__ . '/whmcs/init.php';
        if (!class_exists('WHMCS\\Database\\Capsule')) {
            throw new RuntimeException('Capsule not available after init');
        }
        $log('bootstrap OK');
        if ($stage === 'diag') {
            $log('-- captcha config --');
            foreach (WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', 'like', '%aptcha%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('-- currencies --');
            foreach (WHMCS\Database\Capsule::table('tblcurrencies')->get() as $c) {
                $log('  #' . $c->id . ' ' . $c->code . ' ' . $c->prefix . ' default=' . $c->default . ' rate=' . $c->rate);
            }
            $log('-- product groups --');
            foreach (WHMCS\Database\Capsule::table('tblproductgroups')->get() as $g) {
                $log('  #' . $g->id . ' ' . $g->groupname . ' hidden=' . $g->hidden);
            }
            $log('-- products --');
            foreach (WHMCS\Database\Capsule::table('tblproducts')->get(['id', 'gid', 'type', 'name', 'hidden']) as $p) {
                $log('  #' . $p->id . ' gid=' . $p->gid . ' ' . $p->type . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            $log('-- domain tables --');
            foreach (WHMCS\Database\Capsule::select("SHOW TABLES LIKE '%domain%'") as $row) {
                $log('  table: ' . reset($row));
            }
            $log('-- tbldomainpricing --');
            try {
                foreach (WHMCS\Database\Capsule::select('SHOW COLUMNS FROM tbldomainpricing') as $col) {
                    $log('  col: ' . $col->Field . ' ' . $col->Type);
                }
                foreach (WHMCS\Database\Capsule::table('tbldomainpricing')->limit(20)->get() as $d) {
                    $log('  row: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('-- domain/registrar config --');
            foreach (WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', 'like', '%omain%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            foreach (WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', 'like', '%egistrar%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('DIAG-DONE');
        } elseif ($stage === 'captcha') {
            $targets = ['CaptchaSettingFormDomainChecker', 'CaptchaSettingFormOrder', 'CaptchaSettingFormDomainLookup'];
            $found = 0;
            foreach ($targets as $key) {
                $row = WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', $key)->first();
                if ($row) {
                    WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', $key)->update(['value' => 'none']);
                    $log('  set ' . $key . ' = none (was ' . $row->value . ')');
                    $found++;
                }
            }
            foreach (WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', 'like', 'CaptchaSettingForm%')->get(['setting', 'value']) as $r) {
                $log('  present: ' . $r->setting . ' = ' . $r->value);
            }
            $log('CAPTCHA-DONE found=' . $found);
        } elseif ($stage === 'verify') {
            foreach (WHMCS\Database\Capsule::table('tblconfiguration')->where('setting', 'like', 'CaptchaSettingForm%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            foreach (WHMCS\Database\Capsule::table('tblproductgroups')->get() as $g) {
                $log('  group #' . $g->id . ' ' . $g->groupname);
            }
            foreach (WHMCS\Database\Capsule::table('tblproducts')->get(['id', 'gid', 'name', 'hidden']) as $p) {
                $log('  product #' . $p->id . ' gid=' . $p->gid . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            try {
                foreach (WHMCS\Database\Capsule::table('tbldomainpricing')->limit(30)->get() as $d) {
                    $log('  tld: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('VERIFY-DONE');
        } elseif ($stage === 'raw') {
            // Dump raw HTML of key pages for template/content diagnosis.
            $pages = ['/whmcs/index.php?rp=/login', '/whmcs/index.php?rp=/login&redirect=1'];
            foreach ($pages as $pg) {
                $ctx = stream_context_create(['http' => [
                    'method' => 'GET',
                    'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/raw\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
                    'timeout' => 15, 'follow_location' => 0, 'ignore_errors' => true,
                ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                $res = @file_get_contents('https://remitova.co.ke' . $pg, false, $ctx);
                $status = 0;
                foreach (($http_response_header ?? []) as $h) {
                    if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $status = (int) $m[1];
                }
                $log('== RAW ' . $pg . ' status=' . $status . ' len=' . strlen((string) $res) . ' ==');
                $body = (string) $res;
                if (preg_match('/<title>([^<]*)<\/title>/i', $body, $m)) $log('  title: ' . trim($m[1]));
                if (preg_match_all('/<form[^>]*>/i', $body, $m)) $log('  forms: ' . implode(' | ', array_slice($m[0], 0, 6)));
                if (preg_match_all('/<input[^>]*>/i', $body, $m)) $log('  inputs: ' . implode(' | ', array_slice($m[0], 0, 12)));
                $i = stripos($body, 'restricted');
                if ($i !== false) $log('  restricted-ctx: ' . trim(preg_replace('/\s+/', ' ', substr($body, max(0, $i - 250), 500))));
                $j = stripos($body, 'password');
                if ($j !== false) $log('  password-ctx: ' . trim(preg_replace('/\s+/', ' ', substr($body, max(0, $j - 150), 350))));
                $log('  head: ' . trim(preg_replace('/\s+/', ' ', substr($body, 0, 1200))));
            }
            $log('RAW-DONE');
        } else {
            $log('unknown stage: ' . $stage);
        }
    } catch (\Throwable $e) {
        $log('ERROR: ' . get_class($e) . ': ' . $e->getMessage());
    }
    ob_end_clean();
    echo "STAGE {$stage} EXECUTED — read via ?k= without rvstage\n";
    exit;
}

// Default: read back markers/results + recon.
echo '== recon: whmcs/hooks ==';
foreach (glob(__DIR__ . '/whmcs/hooks/*.php') ?: [] as $f) {
    echo "\n   " . basename($f) . ' (' . filesize($f) . 'b)';
}
echo "\n== /tmp/result ==\n";
echo is_file($resultFile) ? file_get_contents($resultFile) : "(absent)\n";
