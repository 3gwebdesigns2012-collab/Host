<?php
// TEMPORARY WHMCS configuration one-shot (self-deletes on final stage).
// Trigger: GET any WHMCS client page with ?rvsetup=<token>&rvstage=<diag|captcha|verify>
// Load marker proves inclusion; stages append to rv-setup.result (read via /rv-hop.php).
@file_put_contents(
    __DIR__ . '/rv-setup.loaded',
    date('c') . ' uri=' . ($_SERVER['REQUEST_URI'] ?? '?') . ' getkeys=' . implode(',', array_keys($_GET)) . "\n",
    FILE_APPEND
);

use WHMCS\Database\Capsule;

$rvSetup = function ($vars) {
    $tok = '45d93604f3adb1b4ee3fad42781f31ec';
    if (!isset($_GET['rvsetup']) || !hash_equals($tok, (string) $_GET['rvsetup'])) {
        return;
    }
    $stage = (string) ($_GET['rvstage'] ?? 'diag');
    $resultFile = __DIR__ . '/rv-setup.result';
    if ($stage === 'diag') {
        @unlink($resultFile);
    }
    $log = function ($msg) use ($resultFile) {
        file_put_contents($resultFile, $msg . "\n", FILE_APPEND);
    };
    $log('== STAGE ' . date('c') . ' ' . $stage . ' hookpoint-fired ==');

    try {
        if ($stage === 'diag') {
            $log('-- captcha config --');
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', '%aptcha%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('-- currencies --');
            foreach (Capsule::table('tblcurrencies')->get() as $c) {
                $log('  #' . $c->id . ' ' . $c->code . ' ' . $c->prefix . ' default=' . $c->default . ' rate=' . $c->rate);
            }
            $log('-- product groups --');
            foreach (Capsule::table('tblproductgroups')->get() as $g) {
                $log('  #' . $g->id . ' ' . $g->groupname . ' hidden=' . $g->hidden);
            }
            $log('-- products --');
            foreach (Capsule::table('tblproducts')->get(['id', 'gid', 'type', 'name', 'hidden']) as $p) {
                $log('  #' . $p->id . ' gid=' . $p->gid . ' ' . $p->type . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            $log('-- domain tables --');
            foreach (Capsule::select("SHOW TABLES LIKE '%domain%'") as $row) {
                $log('  table: ' . reset($row));
            }
            $log('-- tbldomainpricing --');
            try {
                foreach (Capsule::select('SHOW COLUMNS FROM tbldomainpricing') as $col) {
                    $log('  col: ' . $col->Field . ' ' . $col->Type);
                }
                foreach (Capsule::table('tbldomainpricing')->limit(20)->get() as $d) {
                    $log('  row: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('-- domain/registrar config --');
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', '%omain%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', '%egistrar%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('DIAG-DONE');
        } elseif ($stage === 'captcha') {
            $targets = ['CaptchaSettingFormDomainChecker', 'CaptchaSettingFormOrder', 'CaptchaSettingFormDomainLookup'];
            $found = 0;
            foreach ($targets as $key) {
                $row = Capsule::table('tblconfiguration')->where('setting', $key)->first();
                if ($row) {
                    Capsule::table('tblconfiguration')->where('setting', $key)->update(['value' => 'none']);
                    $log('  set ' . $key . ' = none (was ' . $row->value . ')');
                    $found++;
                }
            }
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', 'CaptchaSettingForm%')->get(['setting', 'value']) as $r) {
                $log('  present: ' . $r->setting . ' = ' . $r->value);
            }
            $log('CAPTCHA-DONE found=' . $found);
        } elseif ($stage === 'verify') {
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', 'CaptchaSettingForm%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            foreach (Capsule::table('tblproductgroups')->get() as $g) {
                $log('  group #' . $g->id . ' ' . $g->groupname);
            }
            foreach (Capsule::table('tblproducts')->get(['id', 'gid', 'name', 'hidden']) as $p) {
                $log('  product #' . $p->id . ' gid=' . $p->gid . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            try {
                foreach (Capsule::table('tbldomainpricing')->limit(30)->get() as $d) {
                    $log('  tld: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('VERIFY-DONE');
        } else {
            $log('unknown stage: ' . $stage);
        }
    } catch (\Throwable $e) {
        $log('ERROR: ' . $e->getMessage());
    }

    if ($stage === 'verify') {
        $log('hook self-deleted');
        @unlink(__FILE__);
    }
    return '';
};

foreach (['ClientAreaPage', 'ClientAreaHeadOutput', 'ClientAreaFooterOutput', 'KnowledgebasePage', 'PreLogin', 'Login', 'ShoppingCartOutput', 'ClientAreaHome', 'AfterClientAreaPage'] as $rvPoint) {
    add_hook($rvPoint, 1, $rvSetup);
}
