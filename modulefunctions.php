<?php
// Root shim: serve WHMcs entry modulefunctions.php with a root SCRIPT_NAME so generated
// URLs stay root-based (never /whmcs). Temporary - delete with rv-hop at cleanup.
$t = __DIR__ . "/whmcs/modulefunctions.php";
if (!is_file($t)) { http_response_code(404); exit("Not found"); }
chdir(__DIR__ . "/whmcs");
require $t;
