<?php
// Root shim: serve WHMCS's login with SCRIPT_NAME=/login.php so generated
// URLs stay root-based (never /whmcs). Temporary — delete together with
// rv-hop.php at cleanup.
chdir(__DIR__ . '/whmcs');
require __DIR__ . '/whmcs/login.php';
