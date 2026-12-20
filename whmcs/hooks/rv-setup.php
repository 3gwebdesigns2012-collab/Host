<?php
// TEMPORARY WHMCS configuration one-shot (self-deletes when finished).
// Trigger from any WHMCS client-area page:
//   GET /whmcs/index.php?rp=/store&rvsetup=<token>&rvstage=<diag|captcha|products|tlds|verify>
// Stages append their output to rv-setup.result (read it via /rv-hop.php?k=<token>).
// No credentials live in this file — it runs inside the authenticated WHMCS runtime.
use WHMCS\Database\Capsule;

add_hook('ClientAreaPage', 1, function ($vars) {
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
    $log('== STAGE ' . date('c') . ' ' . $stage . ' ==');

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
            foreach (Capsule::table('tblproducts')->get(['id', 'gid', 'type', 'name', 'hidden', 'available'] ) as $p) {
                $log('  #' . $p->id . ' gid=' . $p->gid . ' ' . $p->type . ' ' . $p->name . ' hidden=' . $p->hidden);
            }
            $log('-- domain tables --');
            foreach (Capsule::select("SHOW TABLES LIKE '%domain%'") as $row) {
                $log('  table: ' . reset($row));
            }
            foreach (Capsule::select("SHOW TABLES LIKE '%registrar%'") as $row) {
                $log('  table: ' . reset($row));
            }
            $log('-- tbldomainpricing structure+rows --');
            try {
                foreach (Capsule::select('SHOW COLUMNS FROM tbldomainpricing') as $col) {
                    $log('  col: ' . $col->Field . ' ' . $col->Type);
                }
                foreach (Capsule::table('tbldomainpricing')->get() as $d) {
                    $log('  row: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('-- domain-related config --');
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', '%omain%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('-- registrar config --');
            foreach (Capsule::table('tblconfiguration')->where('setting', 'like', '%egistrar%')->get(['setting', 'value']) as $r) {
                $log('  ' . $r->setting . ' = ' . $r->value);
            }
            $log('DIAG-DONE');
        } elseif ($stage === 'captcha') {
            // Disable captcha on the domain checker + order forms (search UX).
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
            // Any remaining form-specific captcha keys: report (do not blanket-change).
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
                foreach (Capsule::table('tbldomainpricing')->get() as $d) {
                    $log('  tld: ' . json_encode($d));
                }
            } catch (\Exception $e) {
                $log('  tbldomainpricing: ' . $e->getMessage());
            }
            $log('VERIFY-DONE');
        } else {
            $log('unknown stage');
        }
    } catch (\Throwable $e) {
        $log('ERROR: ' . $e->getMessage());
    }

    // Self-delete once the final stage has run.
    if ($stage === 'verify') {
        @unlink(__FILE__);
        $log('hook self-deleted');
    }
    return '';
});
