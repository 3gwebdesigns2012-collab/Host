<?php
// TEMPORARY WHMCS configuration one-shot v3 — runs at INCLUDE TIME (no hook point).
// Trigger: GET any WHMCS-served page with ?rvsetup=<token>&rvstage=<diag|captcha|verify>
// Markers/results go to /tmp (always writable) — read via /rv-hop.php.
@file_put_contents(
    sys_get_temp_dir() . '/rv-setup.loaded',
    date('c') . ' uri=' . ($_SERVER['REQUEST_URI'] ?? '?') . ' getkeys=' . implode(',', array_keys($_GET)) . "\n",
    FILE_APPEND
);

if (!isset($_GET['rvsetup']) || !hash_equals('45d93604f3adb1b4ee3fad42781f31ec', (string) $_GET['rvsetup'])) {
    return; // top-level return is valid in an included file
}

$stage = (string) ($_GET['rvstage'] ?? 'diag');
$resultFile = sys_get_temp_dir() . '/rv-setup.result';
if ($stage === 'diag') {
    @unlink($resultFile);
}
$log = function ($msg) use ($resultFile) {
    file_put_contents($resultFile, $msg . "\n", FILE_APPEND);
};
$log('== STAGE ' . date('c') . ' ' . $stage . ' (include-time) ==');

try {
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
    } else {
        $log('unknown stage: ' . $stage);
    }
} catch (\Throwable $e) {
    $log('ERROR: ' . $e->getMessage());
}

if ($stage === 'verify') {
    $log('one-shot self-deleted');
    @unlink(__FILE__);
}
