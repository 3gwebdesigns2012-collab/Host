<?php
// rv-hop v12 — WHMCS config driver: bootstraps WHMCS (require init.php), runs
// config stages with full DB + localAPI access. DELETE at cleanup.
// Stage: /rv-hop.php?k=<token>&rvstage=<diag|captcha|currency|products|discover|tlds|verify|raw>
// Read:  /rv-hop.php?k=<token>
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
$rvAdmin = 'remitova';

if (isset($q['rvstage'])) {
    $stage = (string) $q['rvstage'];
    if ($stage === 'diag') {
        @unlink($resultFile);
    }
    $log = function ($msg) use ($resultFile) {
        file_put_contents($resultFile, $msg . "\n", FILE_APPEND);
    };
    $log('== STAGE ' . date('c') . ' ' . $stage . ' ==');
    try {
        chdir(__DIR__ . '/whmcs');
        require __DIR__ . '/whmcs/init.php';
        if (!class_exists('WHMCS\\Database\\Capsule')) {
            throw new RuntimeException('Capsule not available after init');
        }
        $log('bootstrap OK');
        $C = 'WHMCS\\Database\\Capsule';

        if ($stage === 'diag') {
            foreach ($C::table('tblconfiguration')->where('setting', 'like', '%aptcha%')->get(['setting', 'value']) as $r) {
                $log('  cfg ' . $r->setting . ' = ' . $r->value);
            }
            foreach ($C::table('tblcurrencies')->get() as $c) {
                $log('  cur #' . $c->id . ' ' . $c->code . ' default=' . $c->default);
            }
            $log('  groups=' . $C::table('tblproductgroups')->count() . ' products=' . $C::table('tblproducts')->count());
            $log('  domainpricing rows=' . $C::table('tbldomainpricing')->count());
            $log('DIAG-DONE');
        } elseif ($stage === 'captcha') {
            $row = $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->first();
            $log('  CaptchaSetting was: ' . ($row->value ?? '<missing>'));
            if ($row) {
                $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->update(['value' => 'off']);
            }
            $row2 = $C::table('tblconfiguration')->where('setting', 'ReCAPTCHAForms')->first();
            $log('  ReCAPTCHAForms: ' . ($row2->value ?? '<missing>'));
            $log('  now: ' . $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->value('value'));
            $log('CAPTCHA-DONE');
        } elseif ($stage === 'currency') {
            $exists = $C::table('tblcurrencies')->where('code', 'KES')->first();
            if (!$exists) {
                $cols = [];
                foreach ($C::select('SHOW COLUMNS FROM tblcurrencies') as $col) {
                    $cols[] = $col->Field;
                }
                $want = ['code' => 'KES', 'prefix' => 'KSh ', 'suffix' => '', 'rate' => 129.00000, 'default' => 1, 'auto' => 0, 'format' => 1];
                $ins = array_intersect_key($want, array_flip($cols));
                $C::table('tblcurrencies')->insert($ins);
                $log('  inserted KES with: ' . json_encode($ins));
            } else {
                $log('  KES already exists #' . $exists->id);
            }
            $C::table('tblcurrencies')->where('code', '!=', 'KES')->update(['default' => 0]);
            $C::table('tblcurrencies')->where('code', 'KES')->update(['default' => 1, 'rate' => 129.00000]);
            foreach ($C::table('tblcurrencies')->get() as $c) {
                $log('  cur #' . $c->id . ' ' . $c->code . ' default=' . $c->default . ' rate=' . $c->rate);
            }
            $log('CURRENCY-DONE');
        } elseif ($stage === 'products') {
            $kes = $C::table('tblcurrencies')->where('code', 'KES')->first();
            if (!$kes) {
                throw new RuntimeException('KES currency missing — run currency stage first');
            }
            $kesId = (int) $kes->id;
            $adminUser = (string) $C::table('tbladmins')->value('username');
            $log('  admin user: ' . ($adminUser !== '' ? $adminUser : '<none — will use direct SQL>'));
            $gid = null;
            $grp = null;
            foreach ($C::table('tblproductgroups')->get() as $g) {
                if (in_array('Web Hosting', (array) $g, true)) {
                    $grp = $g;
                    break;
                }
            }
            if ($grp) {
                $gid = (int) $grp->id;
                $log('  group exists #' . $gid);
            } else {
                $cols = [];
                foreach ($C::select('SHOW COLUMNS FROM tblproductgroups') as $col) {
                    $cols[] = $col->Field;
                }
                $log('  tblproductgroups cols: ' . implode(', ', $cols));
                $want = ['groupname' => 'Web Hosting', 'name' => 'Web Hosting', 'title' => 'Web Hosting', 'hidden' => 0];
                $ins = array_intersect_key($want, array_flip($cols));
                if (count($ins) < 2) {
                    throw new RuntimeException('cannot map group name column; cols=' . implode(',', $cols));
                }
                $C::table('tblproductgroups')->insert($ins);
                $log('  inserted group with: ' . json_encode($ins));
            }
            if (!$gid) {
                foreach ($C::table('tblproductgroups')->get() as $g) {
                    if (in_array('Web Hosting', (array) $g, true)) {
                        $gid = (int) $g->id;
                        break;
                    }
                }
            }
            if (!$gid) {
                throw new RuntimeException('no product group');
            }
            $plans = [
                ['Starter', 299],
                ['Business', 599],
                ['Pro', 999],
            ];
            foreach ($plans as [$name, $price]) {
                $exists = $C::table('tblproducts')->where('name', $name)->where('gid', $gid)->first();
                if ($exists) {
                    $log('  product exists: ' . $name . ' #' . $exists->id);
                    continue;
                }
                if ($adminUser === '') {
                    $cols = [];
                    foreach ($C::select('SHOW COLUMNS FROM tblproducts') as $col) {
                        $cols[] = $col->Field;
                    }
                    $want = ['gid' => $gid, 'type' => 'hosting', 'name' => $name, 'hidden' => 0, 'servertype' => '', 'autosetup' => 'none', 'billingcycle' => 'monthly', 'paytype' => 'onetime'];
                    $ins = array_intersect_key($want, array_flip($cols));
                    $C::table('tblproducts')->insert($ins);
                    $pid = (int) $C::table('tblproducts')->where('name', $name)->value('id');
                    $log('  inserted product ' . $name . ' #' . $pid . ' with ' . json_encode($ins));
                    $pcols = [];
                    foreach ($C::select('SHOW COLUMNS FROM tblpricing') as $col) {
                        $pcols[] = $col->Field;
                    }
                    $prow = [
                        'type' => 'product', 'currency' => $kesId, 'relid' => $pid,
                        'msetupfee' => 0, 'qsetupfee' => 0, 'ssetupfee' => 0, 'asetupfee' => 0, 'bsetupfee' => 0, 'tsetupfee' => 0,
                        'monthly' => number_format($price, 2, '.', ''),
                        'quarterly' => number_format($price * 3, 2, '.', ''),
                        'semiannually' => number_format($price * 6, 2, '.', ''),
                        'annually' => number_format($price * 12, 2, '.', ''),
                        'biennially' => number_format($price * 24, 2, '.', ''),
                        'triennially' => number_format($price * 36, 2, '.', ''),
                    ];
                    $C::table('tblpricing')->insert(array_intersect_key($prow, array_flip($pcols)));
                    $log('  priced product ' . $name . ' monthly=' . $price . ' KES');
                } else {
                    $res = localAPI('AddProduct', [
                        'type' => 'hosting',
                        'gid' => $gid,
                        'name' => $name,
                        'hidden' => '0',
                        'pricing' => [$kesId => ['monthly' => number_format($price, 2, '.', '')]],
                    ], $adminUser);
                    $log('  AddProduct ' . $name . ': ' . json_encode($res));
                }
            }
            foreach ($C::table('tblproducts')->get(['id', 'gid', 'name', 'hidden']) as $p) {
                $log('  product #' . $p->id . ' gid=' . $p->gid . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            foreach ($C::table('tblpricing')->where('type', 'product')->get() as $pr) {
                $log('  price #' . $pr->relid . ' cur=' . $pr->currency . ' monthly=' . $pr->monthly);
            }
            $log('PRODUCTS-DONE');
        } elseif ($stage === 'discover') {
            foreach (['%pricing%', '%tld%', '%lookup%'] as $pat) {
                foreach ($C::select('SHOW TABLES LIKE ?', [$pat]) as $row) {
                    $t = reset($row);
                    $log('  table: ' . $t);
                    try {
                        $cols = [];
                        foreach ($C::select('SHOW COLUMNS FROM `' . $t . '`') as $col) {
                            $cols[] = $col->Field . ':' . $col->Type;
                        }
                        $log('    cols: ' . implode(', ', $cols));
                        $log('    rows: ' . $C::table($t)->count());
                    } catch (\Exception $e) {
                        $log('    err: ' . $e->getMessage());
                    }
                }
            }
            $log('DISCOVER-DONE');
        } elseif ($stage === 'tlds') {
            $tlds = ['.ke' => 999, '.co.ke' => 999, '.com' => 1200, '.net' => 1400, '.org' => 1300, '.africa' => 1500, '.info' => 1100];
            $order = 1;
            foreach ($tlds as $ext => $price) {
                $has = $C::table('tbldomainpricing')->where('extension', $ext)->first();
                if (!$has) {
                    $cols = [];
                    foreach ($C::select('SHOW COLUMNS FROM tbldomainpricing') as $col) {
                        $cols[] = $col->Field;
                    }
                    $want = [
                        'extension' => $ext,
                        'dnsmanagement' => 1,
                        'emailforwarding' => 1,
                        'idprotection' => 0,
                        'eppcode' => 1,
                        'autoreg' => '',
                        'order' => $order,
                        'group' => '',
                        'grace_period' => 0,
                        'grace_period_fee' => 0,
                        'redemption_grace_period' => 30,
                        'redemption_grace_period_fee' => 0,
                    ];
                    $ins = array_intersect_key($want, array_flip($cols));
                    $C::table('tbldomainpricing')->insert($ins);
                    $log('  inserted ' . $ext);
                } else {
                    $log('  exists ' . $ext);
                }
                $order++;
            }
            // prices: discover candidate price tables and insert per-TLD rows
            $priceTables = [];
            foreach ($C::select("SHOW TABLES LIKE '%pricing%'") as $row) {
                $priceTables[] = reset($row);
            }
            foreach ($priceTables as $t) {
                if (stripos($t, 'product') !== false) {
                    continue;
                }
                $log('  price candidate: ' . $t);
                $cols = [];
                foreach ($C::select('SHOW COLUMNS FROM `' . $t . '`') as $col) {
                    $cols[] = $col->Field;
                }
                $log('    cols: ' . implode(', ', $cols));
                $log('    rows: ' . $C::table($t)->count());
            }
            foreach ($C::table('tbldomainpricing')->orderBy('order')->get(['id', 'extension', 'order']) as $d) {
                $log('  tld #' . $d->id . ' ' . $d->extension . ' order=' . $d->order);
            }
            $log('TLDS-DONE (price-table inserts pending schema read)');
        } elseif ($stage === 'priced') {
            $kes = $C::table('tblcurrencies')->where('code', 'KES')->first();
            $kesId = $kes ? (int) $kes->id : 2;
            $prices = ['.ke' => 999, '.co.ke' => 999, '.com' => 1200, '.net' => 1400, '.org' => 1300, '.africa' => 1500, '.info' => 1100];
            $yearCols = ['msetupfee', 'qsetupfee', 'ssetupfee', 'asetupfee', 'bsetupfee', 'monthly', 'quarterly', 'semiannually', 'annually', 'biennially'];
            foreach ($prices as $ext => $price) {
                $tld = $C::table('tbldomainpricing')->where('extension', $ext)->first();
                if (!$tld) {
                    $log('  missing tld row ' . $ext);
                    continue;
                }
                foreach (['domainregister', 'domainrenew', 'domaintransfer'] as $ptype) {
                    $exists = $C::table('tblpricing')->where('type', $ptype)->where('relid', $tld->id)->where('currency', $kesId)->first();
                    if ($exists) {
                        $log('  exists ' . $ext . ' ' . $ptype);
                        continue;
                    }
                    $row = ['type' => $ptype, 'currency' => $kesId, 'relid' => (int) $tld->id, 'tsetupfee' => 0, 'triennially' => 0];
                    foreach ($yearCols as $i => $col) {
                        $row[$col] = number_format($price * ($i + 1), 2, '.', '');
                    }
                    $C::table('tblpricing')->insert($row);
                    $log('  priced ' . $ext . ' ' . $ptype . ' = ' . $price . '/yr (KES)');
                }
            }
            $log('  tblpricing rows total: ' . $C::table('tblpricing')->count());
            $log('PRICED-DONE');
        } elseif ($stage === 'captcha2') {
            $row = $C::table('tblconfiguration')->where('setting', 'ReCAPTCHAForms')->first();
            $log('  ReCAPTCHAForms was: ' . ($row->value ?? '<missing>'));
            $new = json_encode([
                'checkoutCompletion' => false,
                'domainChecker' => false,
                'domainLookup' => false,
                'clientLogin' => false,
                'adminLogin' => false,
                'register' => false,
                'contact' => false,
                'supportTicket' => false,
                'order' => false,
                'affiliates' => false,
                'newsletter' => false,
                'guests' => false,
                'cart' => false,
                'store' => false,
            ]);
            if ($row) {
                $C::table('tblconfiguration')->where('setting', 'ReCAPTCHAForms')->update(['value' => $new]);
            } else {
                $C::table('tblconfiguration')->insert(['setting' => 'ReCAPTCHAForms', 'value' => $new]);
            }
            $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->update(['value' => 'off']);
            $log('  ReCAPTCHAForms now: ' . $C::table('tblconfiguration')->where('setting', 'ReCAPTCHAForms')->value('value'));
            $log('  CaptchaSetting now: ' . $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->value('value'));
            $log('CAPTCHA2-DONE');
        } elseif ($stage === 'cfgdump') {
            foreach ($C::table('tblconfiguration')->get(['setting', 'value']) as $r) {
                $v = (string) $r->value;
                if (preg_match('/key|secret|token|pass|salt/i', $r->setting) && $v !== '') {
                    $v = '<masked len ' . strlen($v) . '>';
                }
                if (strlen($v) > 300) {
                    $v = substr($v, 0, 300) . '…';
                }
                $log('  ' . $r->setting . ' = ' . $v);
            }
            // store HTML: products rendered?
            $ctx = stream_context_create(['http' => [
                'method' => 'GET',
                'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/cfg\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
                'timeout' => 15, 'follow_location' => 1, 'ignore_errors' => true,
            ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
            $store = (string) @file_get_contents('https://remitova.co.ke/cart.php', false, $ctx);
            $log('== store len=' . strlen($store) . ' ==');
            foreach (['Starter', 'Business', 'Pro', '299', '599', '999', 'KSh', 'Could not load'] as $mk) {
                $log('  ' . $mk . ': ' . (stripos($store, $mk) !== false ? 'FOUND' : 'no'));
            }
            if (preg_match_all('/<form[^>]*>/i', $store, $m)) {
                $log('  store forms: ' . implode(' | ', array_slice($m[0], 0, 6)));
            }
            // domain search page: captcha markup + form action
            $dom = (string) @file_get_contents('https://remitova.co.ke/cart.php?a=add&domain=register&query=examplebrand', false, $ctx);
            $log('== domain page len=' . strlen($dom) . ' ==');
            foreach (['g-recaptcha', 'recaptcha', 'captcha', 'btn-recaptcha', 'frmDomainChecker', 'inputPassword'] as $mk) {
                $log('  ' . $mk . ': ' . (stripos($dom, $mk) !== false ? 'FOUND' : 'no'));
            }
            if (preg_match('/<form[^>]*frmDomainChecker[^>]*>/i', $dom, $m)) {
                $log('  dc form: ' . $m[0]);
            }
            $i = stripos($dom, 'captcha');
            if ($i !== false) {
                $log('  captcha-ctx: ' . trim(preg_replace('/\s+/', ' ', substr($dom, max(0, $i - 200), 450))));
            }
            $log('CFGDUMP-DONE');
        } elseif ($stage === 'admincheck') {
            foreach ($C::select("SHOW TABLES LIKE '%admin%'") as $row) {
                $t = reset($row);
                try {
                    $n = (int) $C::table($t)->count();
                    $log('  table ' . $t . ' rows=' . $n);
                    if ($n > 0 && $n < 6) {
                        foreach ($C::table($t)->limit(5)->get() as $r) {
                            $a = (array) $r;
                            foreach ($a as $k => $v) {
                                if ($v !== null && $v !== '' && (stripos($k, 'pass') !== false)) {
                                    $a[$k] = '<hash len ' . strlen((string) $v) . '>';
                                }
                                if ($v !== null && $v !== '' && (stripos($k, 'token') !== false || stripos($k, 'secret') !== false || stripos($k, 'auth') !== false)) {
                                    $a[$k] = '<redacted>';
                                }
                            }
                            $log('    ' . json_encode($a));
                        }
                    }
                } catch (\Exception $e) {
                    $log('  table ' . $t . ' err: ' . $e->getMessage());
                }
            }
            $log('ADMINCHECK-DONE');
        } elseif ($stage === 'verify') {
            $log('  CaptchaSetting = ' . $C::table('tblconfiguration')->where('setting', 'CaptchaSetting')->value('value'));
            foreach ($C::table('tblcurrencies')->get() as $c) {
                $log('  cur #' . $c->id . ' ' . $c->code . ' default=' . $c->default);
            }
            foreach ($C::table('tblproductgroups')->get() as $g) {
                $log('  group #' . $g->id . ' ' . json_encode((array) $g));
            }
            foreach ($C::table('tblproducts')->get(['id', 'gid', 'name', 'hidden']) as $p) {
                $log('  product #' . $p->id . ' gid=' . $p->gid . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            foreach ($C::table('tblpricing')->where('type', 'product')->get() as $pr) {
                $log('  price #' . $pr->relid . ' cur=' . $pr->currency . ' monthly=' . $pr->monthly);
            }
            foreach ($C::table('tbldomainpricing')->orderBy('order')->get(['id', 'extension']) as $d) {
                $log('  tld ' . $d->extension);
            }
            $log('VERIFY-DONE');
        } elseif ($stage === 'raw') {
            $ctx = stream_context_create(['http' => [
                'method' => 'GET',
                'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/raw\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
                'timeout' => 15, 'follow_location' => 0, 'ignore_errors' => true,
            ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
            $res = @file_get_contents('https://remitova.co.ke/whmcs/index.php?rp=/login', false, $ctx);
            $log('  login len=' . strlen((string) $res) . ' hasform=' . (strpos((string) $res, 'inputPassword') !== false ? 'yes' : 'no'));
            $log('RAW-DONE');
        } elseif ($stage === 'envset') {
            // Shared secrets + runtime files for the root SSO handler.
            $secret = bin2hex(random_bytes(32));
            $adminPass = 'Dx5RMMFp3JodMyRS';
            $envPath = __DIR__ . '/.env';
            if (!is_file($envPath)) {
                $log('  .env MISSING at ' . $envPath);
            } else {
                copy($envPath, $envPath . '.bak.rv');
                $env = (string) file_get_contents($envPath);
                $setIf = function ($k, $v, $force) use (&$env) {
                    $has = preg_match('/^' . preg_quote($k, '/') . '=/m', $env);
                    if ($has && !$force) { return 'kept existing'; }
                    $line = $k . '=' . $v;
                    if ($has) { $env = preg_replace('/^' . preg_quote($k, '/') . '=.*$/m', $line, $env, 1); }
                    else { $env = rtrim($env) . "\n" . $line . "\n"; }
                    return $has ? 'updated' : 'added';
                };
                $rep = [];
                $rep['WHMCS_ENABLED'] = $setIf('WHMCS_ENABLED', 'true', false);
                $rep['WHMCS_SYSTEM_URL'] = $setIf('WHMCS_SYSTEM_URL', 'https://remitova.co.ke', false);
                $rep['WHMCS_ADMIN_SSO_HANDLER'] = $setIf('WHMCS_ADMIN_SSO_HANDLER', 'https://remitova.co.ke/sso-admin.php', true);
                $rep['WHMCS_SSO_SECRET'] = $setIf('WHMCS_SSO_SECRET', $secret, false);
                file_put_contents($envPath, $env);
                foreach ($rep as $k => $how) { $log('  .env ' . $k . ': ' . $how); }
                if (preg_match('/^WHMCS_SSO_SECRET=(.+)$/m', $env, $m)) { $secret = trim($m[1]); }
                $log('  active secret length=' . strlen($secret));
            }
            @file_put_contents('/tmp/rv-sso.json', json_encode([
                'secret' => $secret, 'user' => $rvAdmin, 'pass' => $adminPass,
                'base' => 'https://remitova.co.ke/whmcs/whmadmin',
            ]));
            @chmod('/tmp/rv-sso.json', 0600);
            $log('  /tmp/rv-sso.json written mode 0600');
            $row = $C::table('tblconfiguration')->where('setting', 'RV_SSO_SECRET')->first();
            if ($row) { $C::table('tblconfiguration')->where('setting', 'RV_SSO_SECRET')->update(['value' => $secret]); }
            else { $C::table('tblconfiguration')->insert(['setting' => 'RV_SSO_SECRET', 'value' => $secret]); }
            $log('  tblconfiguration RV_SSO_SECRET synced');
            $cached = is_file(__DIR__ . '/bootstrap/cache/config.php');
            $log('  bootstrap/cache/config.php: ' . ($cached ? 'EXISTS' : 'absent (env read live)'));
            if ($cached) {
                $out = @shell_exec('cd ' . escapeshellarg(__DIR__) . ' && php artisan config:cache 2>&1');
                $log('  config:cache => ' . trim((string) $out));
            }
            $log('ENVSET-DONE');
        } elseif ($stage === 'mkadmin') {
            // tbladmins was empty (localAPI dead) — create the admin directly,
            // relax session IP binding, then prove a real login handshake.
            $pw = 'Dx5RMMFp3JodMyRS';
            $cols = [];
            foreach ($C::select('SHOW COLUMNS FROM tbladmins') as $col) { $cols[$col->Field] = $col; }
            $log('  cols: ' . implode(',', array_keys($cols)));
            if ($C::table('tbladmins')->count() === 0) {
                $roles = $C::table('tbladminroles')->get(['id', 'name']);
                foreach ($roles as $r) { $log('  role #' . $r->id . ' ' . $r->name); }
                $roleId = (int) ($roles->first()->id ?? 1);
                foreach ($roles as $r) { if (preg_match('/super|full/i', (string) $r->name)) { $roleId = (int) $r->id; break; } }
                $want = [
                    'username' => $rvAdmin,
                    'password' => password_hash($pw, PASSWORD_DEFAULT),
                    'email' => 'admin@remitova.co.ke',
                    'roleid' => $roleId,
                    'language' => 'english',
                    'requirespwchange' => 0,
                    'iplogging' => 0,
                ];
                $ins = array_intersect_key($want, $cols);
                $C::table('tbladmins')->insert($ins);
                $log('  INSERTED admin id=' . $C::table('tbladmins')->where('username', $rvAdmin)->value('id') . ' role=' . $roleId . ' via ' . json_encode(array_keys($ins)));
            } else {
                $log('  tbladmins count=' . $C::table('tbladmins')->count() . ' (kept)');
            }
            // WHMCS 9 verifies against passwordhash (not password) — fill both,
            // reset any lockout counters, then re-verify.
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $upd = ['password' => $hash, 'loginattempts' => 0];
            if (isset($cols['passwordhash'])) { $upd['passwordhash'] = $hash; }
            if (isset($cols['disabled'])) { $upd['disabled'] = 0; }
            if (isset($cols['requirespwchange'])) { $upd['requirespwchange'] = 0; }
            $C::table('tbladmins')->where('username', $rvAdmin)->update($upd);
            $stored = (string) $C::table('tbladmins')->where('username', $rvAdmin)->value('password');
            $stored2 = isset($cols['passwordhash']) ? (string) $C::table('tbladmins')->where('username', $rvAdmin)->value('passwordhash') : '';
            $log('  password_verify(password)=' . (password_verify($pw, $stored) ? 'OK' : 'FAIL')
                . ' passwordhash=' . ($stored2 === '' ? '<empty>' : (password_verify($pw, $stored2) ? 'OK' : ('FAIL format=' . substr($stored2, 0, 4))))
                . ' loginattempts=' . $C::table('tbladmins')->where('username', $rvAdmin)->value('loginattempts'));
            $ipk = $C::table('tblconfiguration')->where('setting', 'DisableSessionIPCheck')->first();
            if ($ipk) { $C::table('tblconfiguration')->where('setting', 'DisableSessionIPCheck')->update(['value' => '1']); }
            else { $C::table('tblconfiguration')->insert(['setting' => 'DisableSessionIPCheck', 'value' => '1']); }
            $log('  DisableSessionIPCheck=1 (was ' . ($ipk->value ?? '<missing>') . ')');
            $base = 'https://remitova.co.ke/whmcs/whmadmin';
            $jar = tempnam(sys_get_temp_dir(), 'rvjar');
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
                CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => 0, CURLOPT_HEADER => 0,
                CURLOPT_SSL_VERIFYPEER => 1, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (rv-hop)', CURLOPT_REFERER => $base . '/login.php',
            ]);
            curl_setopt($ch, CURLOPT_URL, $base . '/login.php');
            $html = (string) curl_exec($ch);
            $gCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $gHop = 0;
            while ($gCode >= 300 && $gCode < 400 && $gHop < 3) {
                $gNext = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                if ($gNext === '') { break; }
                curl_setopt($ch, CURLOPT_URL, $gNext);
                $html = (string) curl_exec($ch);
                $gCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $gHop++;
            }
            $log('  GET login.php => ' . $gCode . ' len=' . strlen($html) . ' hops=' . $gHop);
            $fields = [];
            $postUrl = $base . '/login.php';
            if (preg_match_all('/<form([^>]*)>(.*?)<\/form>/is', $html, $fms, PREG_SET_ORDER)) {
                foreach ($fms as $fm) {
                    if (stripos($fm[2], 'password') === false) { continue; }
                    if (preg_match('/action=["\']([^"\']*)["\']/i', $fm[1], $am)) {
                        $a = $am[1];
                        if ($a === '') { $postUrl = $base . '/login.php'; }
                        elseif (str_starts_with($a, 'http')) { $postUrl = $a; }
                        elseif ($a[0] === '/') { $postUrl = 'https://remitova.co.ke' . $a; }
                        else { $postUrl = $base . '/' . $a; }
                    }
                    break;
                }
            }
            if (preg_match_all('/<input[^>]*>/i', $html, $mm)) {
                foreach ($mm[0] as $tag) {
                    if (!preg_match('/name=["\']([^"\']+)["\']/i', $tag, $n)) { continue; }
                    $name = $n[1];
                    $val = preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vm) ? html_entity_decode($vm[1]) : '';
                    $type = preg_match('/type=["\']([^"\']+)["\']/i', $tag, $tm) ? strtolower($tm[1]) : 'text';
                    if ($type === 'hidden') { $fields[$name] = $val; }
                    elseif (stripos($name, 'user') !== false) { $fields[$name] = $rvAdmin; }
                    elseif ($type === 'password') { $fields[$name] = $pw; }
                }
            }
            $log('  post=' . $postUrl . ' fields=' . json_encode(array_map(fn ($v) => $v === $pw ? '<pw>' : (strlen($v) > 24 ? '<tok>' : $v), $fields)));
            curl_setopt($ch, CURLOPT_URL, $postUrl);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
            $postBody = (string) curl_exec($ch);
            $postCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            // Follow the post-login chain with GETs (must not keep POSTing —
            // WHMCS's router answers 405 Method Not Allowed to a GET page).
            curl_setopt($ch, CURLOPT_POST, false);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            $chain = ['POST ' . $postCode . ' -> ' . ((string) curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '(none)')];
            $idx = $postBody;
            $ic = $postCode;
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $hop = 0;
            while ($next !== '' && $hop < 6) {
                curl_setopt($ch, CURLOPT_URL, $next);
                $idx = (string) curl_exec($ch);
                $ic = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                $chain[] = 'hop' . ($hop + 1) . ' ' . $ic . ' -> ' . ($next ?: '(end)');
                $hop++;
            }
            $names = [];
            foreach ((curl_getinfo($ch, CURLINFO_COOKIELIST) ?: []) as $cl) {
                $pp = explode("\t", $cl);
                if (count($pp) >= 7) { $names[] = $pp[5]; }
            }
            $log('  chain: ' . implode(' | ', $chain));
            $log('  session cookies: ' . json_encode(array_unique($names)));
            $hasPw = (stripos($idx, 'type="password"') !== false || stripos($idx, "type='password'") !== false);
            $title = preg_match('/<title>([^<]+)<\/title>/i', $idx, $tm) ? trim($tm[1]) : '-';
            $log('  final => ' . $ic . ' pwdform=' . ($hasPw ? 'yes' : 'no') . ' title=' . $title);
            $log('  HANDSHAKE=' . ($ic === 200 && !$hasPw ? 'SUCCESS' : 'FAILED'));
            // Browser-shaped check: does the ROOT /whmadmin/ render the
            // dashboard with this session (post-auth, no /whmcs URL)?
            curl_setopt($ch, CURLOPT_URL, 'https://remitova.co.ke/whmadmin/');
            $rt = (string) curl_exec($ch);
            $rc = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $rLoc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $rPw = (stripos($rt, 'type="password"') !== false || stripos($rt, "type='password'") !== false);
            $rTitle = preg_match('/<title>([^<]+)<\/title>/i', $rt, $tm) ? trim($tm[1]) : '-';
            $log('  ROOT /whmadmin/ with session => ' . $rc . ' loc=' . ($rLoc ?: '-') . ' pwdform=' . ($rPw ? 'yes' : 'no') . ' title=' . $rTitle);
            curl_close($ch);
            @unlink($jar);
            $log('MKADMIN-DONE');
        } elseif ($stage === 'hooktest') {
            // Probe: does WHMCS load includes/hooks/*.php in this install?
            $hooksDir = __DIR__ . '/whmcs/includes/hooks';
            $incDir = __DIR__ . '/whmcs/includes';
            $log('  includes/ exists=' . (is_dir($incDir) ? 'yes' : 'no') . ' hooks/ exists=' . (is_dir($hooksDir) ? 'yes' : 'no'));
            if (!is_dir($hooksDir)) { @mkdir($hooksDir, 0755, true); }
            $markerCode = <<<'MARK'
<?php
@file_put_contents('/tmp/rv-hook-marker.jsonl', json_encode(['t' => time(), 'uri' => $_SERVER['REQUEST_URI'] ?? '']) . "\n", FILE_APPEND | LOCK_EX);
MARK;
            file_put_contents($hooksDir . '/rvmarker.php', $markerCode . "\n");
            @unlink('/tmp/rv-hook-marker.jsonl');
            $log('  marker written ' . $hooksDir . '/rvmarker.php');
            foreach (['/cart.php', '/login.php', '/clientarea.php'] as $p) {
                $ctx = stream_context_create(['http' => [
                    'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                    'timeout' => 20, 'follow_location' => 1, 'ignore_errors' => true,
                ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                $body = (string) @file_get_contents('https://remitova.co.ke' . $p, false, $ctx);
                $st = 0;
                foreach ($http_response_header ?? [] as $h) { if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $hm)) { $st = (int) $hm[1]; } }
                $log('  GET ' . $p . ' => st=' . $st . ' len=' . strlen($body));
            }
            $hits = is_file('/tmp/rv-hook-marker.jsonl') ? file('/tmp/rv-hook-marker.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
            $log('  marker hits: ' . count($hits));
            foreach (array_slice($hits, 0, 8) as $l) { $log('    ' . $l); }
            $log('HOOKTEST-DONE');
        } elseif ($stage === 'hookcheck') {
            $hits = is_file('/tmp/rv-hook-marker.jsonl') ? file('/tmp/rv-hook-marker.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
            $log('  marker hits: ' . count($hits));
            foreach (array_slice($hits, 0, 12) as $l) { $log('    ' . $l); }
            $log('HOOKCHECK-DONE');
        } elseif ($stage === 'storetpl') {
            // Point every product group at the themed remitova order form.
            $n = $C::table('tblproductgroups')->update(['orderfrmtpl' => 'remitova']);
            $log('  groups updated: ' . $n);
            foreach ($C::table('tblproductgroups')->get(['id', 'name', 'orderfrmtpl', 'hidden']) as $g) {
                $log('  group #' . $g->id . ' ' . $g->name . ' tpl=' . $g->orderfrmtpl . ' hidden=' . $g->hidden);
            }
            $log('STORETPL-DONE');
        } elseif ($stage === 'urlfix') {
            // Make WHMCS stop emitting /whmcs/ URLs: buffer its output at the
            // configuration.php level (loaded on every request) and rewrite
            // root equivalents. Backup + eval syntax check + live self-test
            // with automatic restore on failure.
            $cfgPath = __DIR__ . '/whmcs/configuration.php';
            if (!is_file($cfgPath)) {
                $log('  configuration.php missing - abort');
            } else {
                $orig = (string) file_get_contents($cfgPath);
                $log('  configuration.php len=' . strlen($orig));
                if (strpos($orig, 'RV_URLFIX') !== false) {
                    $log('  already applied');
                } else {
                    $snip = <<<'SNIP'
/* rv-urlfix: never emit /whmcs/ URLs - every WHMCS entry point is root-mounted */
if (!defined('RV_URLFIX')) {
    define('RV_URLFIX', 1);
    ob_start(function ($buffer) {
        if (strpos($buffer, '/whmcs/') === false && strpos($buffer, '\/whmcs\/') === false) {
            return $buffer;
        }
        $buffer = str_replace('\/whmcs\/', '\/', $buffer);
        return str_replace('/whmcs/', '/', $buffer);
    });
}
SNIP;
                    $new = preg_replace('/\?>\s*$/', '', $orig);
                    $new .= "\n" . $snip . "\n";
                    $lvl = ob_get_level();
                    $err = '';
                    try { eval('?>' . $new); }
                    catch (\Throwable $e) { $err = get_class($e) . ': ' . $e->getMessage(); }
                    while (ob_get_level() > $lvl) { @ob_end_clean(); }
                    if ($err !== '') {
                        $log('  EVAL CHECK FAILED: ' . $err . ' - NOT written');
                    } else {
                        copy($cfgPath, $cfgPath . '.bak.rv');
                        file_put_contents($cfgPath, $new);
                        $log('  written len=' . strlen($new) . ' (backup configuration.php.bak.rv)');
                        $fail = false;
                        foreach (['/cart.php', '/login.php', '/whmadmin/login.php'] as $p) {
                            $ctx = stream_context_create(['http' => [
                                'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                                'timeout' => 25, 'follow_location' => 1, 'ignore_errors' => true,
                            ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                            $body = (string) @file_get_contents('https://remitova.co.ke' . $p, false, $ctx);
                            $st = 0;
                            foreach ($http_response_header ?? [] as $h) { if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $hm)) { $st = (int) $hm[1]; } }
                            $hits = substr_count($body, '/whmcs/');
                            $log('  test ' . $p . ' st=' . $st . ' len=' . strlen($body) . ' whmcs_links=' . $hits);
                            if ($st >= 500 || strlen($body) < 400) { $fail = true; }
                        }
                        if ($fail) {
                            copy($cfgPath . '.bak.rv', $cfgPath);
                            $log('  SELF-TEST FAILED -> configuration.php RESTORED from backup');
                        } else {
                            $log('  self-test OK');
                        }
                    }
                }
            }
            $log('URLFIX-DONE');
        } elseif ($stage === 'sysurl') {
            $rows = $C::table('tblconfiguration')->where('setting', 'like', '%URL%')->get();
            foreach ($rows as $r) {
                $log('  URLKEY ' . $r->setting . ' = ' . substr((string) $r->value, 0, 140));
            }
            $row = $C::table('tblconfiguration')->where('setting', 'SystemURL')->first();
            if ($row) {
                $C::table('tblconfiguration')->where('setting', 'SystemURL')->update(['value' => 'https://remitova.co.ke/']);
                $log('  SystemURL UPDATED -> https://remitova.co.ke/');
            } else {
                $C::table('tblconfiguration')->insert(['setting' => 'SystemURL', 'value' => 'https://remitova.co.ke/']);
                $log('  SystemURL INSERTED');
            }
            $check = $C::table('tblconfiguration')->where('setting', 'SystemURL')->first();
            $log('  now SystemURL = ' . $check->value);
            $log('SYSURL-DONE');
        } elseif ($stage === 'baseurl') {
            $log('  SystemURL row = [' . $C::table('tblconfiguration')->where('setting', 'SystemURL')->value('value') . ']');
            $cls = 'WHMCS\\Utility\\Environment\\WebHelper';
            $log('  WebHelper exists = ' . (class_exists($cls) ? 'yes' : 'no'));
            if (class_exists($cls)) {
                try {
                    $log('  getBaseUrl() = [' . $cls::getBaseUrl() . ']');
                } catch (\Throwable $e) {
                    $log('  getBaseUrl ERR ' . $e->getMessage());
                }
                foreach ((new \ReflectionClass($cls))->getMethods(\ReflectionMethod::IS_STATIC) as $m) {
                    $log('  static method: ' . $m->getName() . '(' . $m->getNumberOfParameters() . ' params)');
                }
            }
            $ch = curl_init();
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 0, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'rv-probe']);
            foreach ([
                'https://remitova.co.ke/index.php?rp=/login' => 'root-rp',
                'https://remitova.co.ke/cart.php?rvcb=base' => 'root-cart',
                'https://remitova.co.ke/whmcs/index.php?rp=/store/1' => 'whmcs-rp',
            ] as $u => $tag) {
                curl_setopt($ch, CURLOPT_URL, $u);
                $b = (string) curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                $log('  ' . $tag . ' => st=' . $code . ' loc=' . ($loc ?: '-') . ' len=' . strlen($b) . ' whmcs_links=' . substr_count($b, '/whmcs/'));
            }
            curl_close($ch);
            $log('BASEURL-DONE');
        } elseif ($stage === 'ssotest') {
            // End-to-end admin SSO probe without a Laravel session: mint a
            // valid token ourselves, hit the handler, then reuse the cookies
            // it replays to confirm the WHMCS admin session is live.
            $cfgRaw = @file_get_contents('/tmp/rv-sso.json');
            $cfg = is_string($cfgRaw) ? json_decode($cfgRaw, true) : null;
            if (!is_array($cfg) || empty($cfg['secret'])) {
                $log('  /tmp/rv-sso.json missing - run envset first');
            } else {
                $payload = json_encode([
                    'uid' => 1, 'cid' => null, 'email' => 'probe@remitova.co.ke',
                    'role' => 'admin', 'exp' => time() + 120, 'nonce' => bin2hex(random_bytes(8)),
                ], JSON_UNESCAPED_SLASHES);
                $b64 = function ($r) { return rtrim(strtr(base64_encode($r), '+/', '-_'), '='); };
                $token = $b64($payload) . '.' . $b64(hash_hmac('sha256', $payload, (string) $cfg['secret']));
                $ctx = stream_context_create(['http' => [
                    'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                    'timeout' => 40, 'follow_location' => 0, 'ignore_errors' => true,
                ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                $res = @file_get_contents('https://remitova.co.ke/sso-admin.php?e=' . urlencode($token), false, $ctx);
                $st = 0; $loc = '-'; $setCookies = [];
                foreach ($http_response_header ?? [] as $h) {
                    if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $hm)) { $st = (int) $hm[1]; }
                    if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); }
                    if (stripos($h, 'set-cookie:') === 0) { $setCookies[] = trim(explode(';', substr($h, 11), 2)[0]); }
                }
                $log('  GET /sso-admin.php => st=' . $st . ' location=' . $loc . ' cookies=' . count($setCookies));
                if ($st === 302 && $loc === '/whmadmin/' && $setCookies) {
                    $ctx2 = stream_context_create(['http' => [
                        'method' => 'GET',
                        'header' => "Host: remitova.co.ke\r\nCookie: " . implode('; ', $setCookies) . "\r\nConnection: close\r\n",
                        'timeout' => 25, 'follow_location' => 0, 'ignore_errors' => true,
                    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                    $r2 = (string) @file_get_contents('https://remitova.co.ke/whmadmin/', false, $ctx2);
                    $st2 = 0;
                    foreach ($http_response_header ?? [] as $h) { if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $hm)) { $st2 = (int) $hm[1]; } }
                    $pw2 = (stripos($r2, 'type="password"') !== false || stripos($r2, "type='password'") !== false);
                    $t2 = preg_match('/<title>([^<]+)<\/title>/i', $r2, $tm) ? trim($tm[1]) : '-';
                    $log('  GET /whmadmin/ with replayed cookies => st=' . $st2 . ' pwdform=' . ($pw2 ? 'yes' : 'no') . ' title=' . $t2);
                    $log('  SSO=' . ($st2 === 200 && !$pw2 ? 'LIVE' : 'FAIL'));
                } else {
                    $log('  SSO=FAIL (handler did not redirect to /whmadmin/)');
                }
                $tail = is_file('/tmp/rv-sso.log') ? array_slice(file('/tmp/rv-sso.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -4) : [];
                foreach ($tail as $l) { $log('    log: ' . $l); }
            }
            $log('SSOTEST-DONE');
        } elseif ($stage === 'probe') {
            // Diagnose: configuration.php/urlfix state, opcache, LiteSpeed
            // cache, and the whmadmin login 404 vs /whmcs path.
            $cfgPath = __DIR__ . '/whmcs/configuration.php';
            $cfg = (string) @file_get_contents($cfgPath);
            $log('  cfg len=' . strlen($cfg) . ' hasRV=' . (strpos($cfg, 'RV_URLFIX') !== false ? 'yes' : 'no'));
            $log('  RV_URLFIX defined HERE=' . (defined('RV_URLFIX') ? 'yes' : 'no') . ' ob_level=' . ob_get_level());
            $log('  cfg: ' . str_replace("\n", ' | ', $cfg));
            $log('  ob level=' . ob_get_level() . ' handlers=' . json_encode(ob_list_handlers()));
            foreach (['whmcs/whmadmin/.htaccess', 'whmcs/.htaccess', 'whmcs/includes/hooks/rvmarker.php'] as $rel) {
                $p = __DIR__ . '/' . $rel;
                if (is_file($p)) {
                    $c = (string) file_get_contents($p);
                    $log('  ' . $rel . ' EXISTS len=' . strlen($c) . ' :: ' . str_replace("\n", ' | ', substr($c, 0, 400)));
                } else {
                    $log('  ' . $rel . ' absent');
                }
            }
            if (function_exists('opcache_get_status')) {
                $st = @opcache_get_status(false);
                if (is_array($st)) {
                    $log('  opcache enabled=' . (!empty($st['opcache_enabled']) ? 'yes' : 'no'));
                    $tr = $st['timestamp_revalidate'] ?? [];
                    $log('  revalidate=' . json_encode($tr));
                    $f = $st['scripts'][realpath($cfgPath) ?: $cfgPath] ?? $st['scripts'][$cfgPath] ?? null;
                    $log('  configuration.php in opcache=' . ($f ? ('yes hits=' . $f['hits'] . ' mtime=' . $f['timestamp']) : 'no'));
                } else {
                    $log('  opcache_get_status => ' . var_export($st, true));
                }
                if (function_exists('opcache_reset')) {
                    $log('  opcache_reset=' . (@opcache_reset() ? 'ok' : 'FAILED'));
                }
            } else {
                $log('  opcache extension absent');
            }
            $probe = function ($url) use ($log) {
                $ctx = stream_context_create(['http' => [
                    'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                    'timeout' => 20, 'follow_location' => 0, 'ignore_errors' => true,
                ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                $body = (string) @file_get_contents($url, false, $ctx);
                $s = 0; $loc = '-'; $ls = '-';
                foreach ($http_response_header ?? [] as $h) {
                    if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $m)) { $s = (int) $m[1]; }
                    if (stripos($h, 'location:') === 0) { $loc = trim(substr($h, 9)); }
                    if (stripos($h, 'x-litespeed-cache:') === 0) { $ls = trim(substr($h, 17)); }
                }
                $log('  ' . $url . ' => st=' . $s . ' loc=' . $loc . ' len=' . strlen($body) . ' whmcs_links=' . substr_count($body, '/whmcs/') . ' lscache=' . $ls);
            };
            $probe('https://remitova.co.ke/whmadmin/login.php');
            $probe('https://remitova.co.ke/whmadmin/');
            $probe('https://remitova.co.ke/whmcs/whmadmin/login.php');
            $probe('https://remitova.co.ke/login.php?rvcb=' . time());
            $probe('https://remitova.co.ke/cart.php?rvcb=' . time());
            // Who owns the /whmadmin/login.php 404? Grab title + opening bytes.
            $ctx404 = stream_context_create(['http' => [
                'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                'timeout' => 20, 'follow_location' => 0, 'ignore_errors' => true,
            ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
            $b404 = (string) @file_get_contents('https://remitova.co.ke/whmadmin/login.php', false, $ctx404);
            $t404 = preg_match('/<title>([^<]+)<\/title>/i', $b404, $tm) ? trim($tm[1]) : '-';
            $log('  404 title=' . $t404 . ' bodyhead=' . json_encode(substr(preg_replace('/\s+/', ' ', strip_tags($b404)), 0, 300)));
            $bIdx = (string) @file_get_contents('https://remitova.co.ke/whmadmin/index.php', false, $ctx404);
            $stIdx = 0; $locIdx = '-';
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $m)) { $stIdx = (int) $m[1]; }
                if (stripos($h, 'location:') === 0) { $locIdx = trim(substr($h, 9)); }
            }
            $log('  /whmadmin/index.php => st=' . $stIdx . ' loc=' . $locIdx);
            $log('PROBE-DONE');
        } elseif ($stage === 'urlfix2') {
            // Re-arm the URL rewrite with an on-disk marker so we can tell
            // whether the output-buffer callback actually fires on page
            // requests, then re-measure live pages.
            $cfgPath = __DIR__ . '/whmcs/configuration.php';
            $orig = (string) file_get_contents($cfgPath);
            $pos = strpos($orig, '/* rv-urlfix');
            $head = $pos !== false ? substr($orig, 0, $pos) : preg_replace('/\?>\s*$/', '', $orig) . "\n";
            $snip = <<<'SNIP'
/* rv-urlfix: never emit /whmcs/ URLs - every WHMCS entry point is root-mounted */
if (!defined('RV_URLFIX')) {
    define('RV_URLFIX', 1);
    ob_start(function ($buffer) {
        if (strpos($buffer, '/whmcs/') === false && strpos($buffer, '\/whmcs\/') === false) {
            return $buffer;
        }
        $n = substr_count($buffer, '/whmcs/');
        $buffer = str_replace('\/whmcs\/', '\/', $buffer);
        $buffer = str_replace('/whmcs/', '/', $buffer);
        @file_put_contents('/tmp/rv-urlfix.log', date('c') . ' replaced=' . $n . "\n", FILE_APPEND | LOCK_EX);
        return $buffer;
    });
}
SNIP;
            $new = rtrim($head) . "\n" . $snip . "\n";
            $lvl = ob_get_level();
            $err = '';
            try { eval('?>' . $new); }
            catch (\Throwable $e) { $err = get_class($e) . ': ' . $e->getMessage(); }
            while (ob_get_level() > $lvl) { @ob_end_clean(); }
            if ($err !== '') {
                $log('  EVAL FAILED: ' . $err . ' - NOT written');
            } else {
                copy($cfgPath, $cfgPath . '.bak.rv2');
                file_put_contents($cfgPath, $new);
                @unlink('/tmp/rv-urlfix.log');
                $log('  rewritten len=' . strlen($new));
                foreach (['/whmcs/whmadmin/login.php', '/login.php', '/cart.php'] as $p) {
                    $ctx = stream_context_create(['http' => [
                        'method' => 'GET', 'header' => "Host: remitova.co.ke\r\nConnection: close\r\n",
                        'timeout' => 25, 'follow_location' => 1, 'ignore_errors' => true,
                    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
                    $body = (string) @file_get_contents('https://remitova.co.ke' . $p, false, $ctx);
                    $st = 0;
                    foreach ($http_response_header ?? [] as $h) { if (preg_match('#HTTP/[0-9.]+ +([0-9]+)#', $h, $hm)) { $st = (int) $hm[1]; } }
                    $log('  test ' . $p . ' st=' . $st . ' len=' . strlen($body) . ' whmcs_links=' . substr_count($body, '/whmcs/'));
                }
                $mlog = is_file('/tmp/rv-urlfix.log') ? array_slice(file('/tmp/rv-urlfix.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -8) : [];
                $log('  callback marker lines: ' . count($mlog));
                foreach ($mlog as $l) { $log('    ' . $l); }
            }
            $log('URLFIX2-DONE');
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

// Default: read back results + recon.
echo '== recon: whmcs/hooks ==';
foreach (glob(__DIR__ . '/whmcs/hooks/*.php') ?: [] as $f) {
    echo "\n   " . basename($f) . ' (' . filesize($f) . 'b)';
}
echo "\n== /tmp/result ==\n";
echo is_file($resultFile) ? file_get_contents($resultFile) : "(absent)\n";
