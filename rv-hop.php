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
