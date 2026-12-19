<?php
/**
 * Remitova hooks for WHMCS (theme + integration glue).
 *
 * Admin palette: injects the Remitova design system into the WHMCS admin
 * area (WHMCS-INTEGRATION.md §6 — AdminAreaHeadOutput hook, no core edits).
 * Client-area styling lives in templates/remitova/css/custom.css.
 */

add_hook('AdminAreaHeadOutput', 1, function () {
    return <<<'HTML'
<style id="remitova-admin-theme">
/* Remitova admin palette — navy / green / red, Plus Jakarta Sans */
:root {
    --rv-navy: #0b1325; --rv-navy-2: #111c33; --rv-green: #15803d;
    --rv-red: #dc2626; --rv-slate-100: #f1f5f9; --rv-slate-200: #e2e8f0;
    --rv-slate-700: #334155; --rv-font: 'Plus Jakarta Sans', Inter, system-ui, sans-serif;
}
body, .wrapper, .content-wrapper { font-family: var(--rv-font) !important; }
/* sidebar */
.skin-blue .sidebar, .skin-blue .left-side, .main-sidebar {
    background: linear-gradient(180deg, var(--rv-navy) 0%, var(--rv-navy-2) 100%) !important;
}
.skin-blue .sidebar-menu > li > a { color: #cbd5e1 !important; font-weight: 600; }
.skin-blue .sidebar-menu > li.active > a,
.skin-blue .sidebar-menu > li:hover > a {
    background: rgba(220, 38, 38, .22) !important; color: #fff !important;
    border-left-color: var(--rv-red) !important;
}
.skin-blue .sidebar-menu > li.header {
    background: transparent !important; color: #94a3b8 !important;
    font-size: 10.5px; letter-spacing: .1em; text-transform: uppercase; font-weight: 800;
}
.skin-blue .brand-link { border-bottom: 2px solid var(--rv-red) !important; color: #fff !important; }
/* top navbar */
.skin-blue .navbar { background: #fff !important; border-bottom: 1px solid var(--rv-slate-200) !important; }
.skin-blue .navbar .nav > li > a { color: var(--rv-slate-700) !important; }
.skin-blue .navbar .nav > li > a:hover { background: var(--rv-slate-100) !important; color: var(--rv-red) !important; }
/* buttons */
.btn { border-radius: 8px !important; font-weight: 700 !important; }
.btn-primary { background: var(--rv-navy) !important; border-color: var(--rv-navy) !important; }
.btn-primary:hover { background: #1e293b !important; border-color: #1e293b !important; }
.btn-success { background: var(--rv-green) !important; border-color: var(--rv-green) !important; }
.btn-danger { background: var(--rv-red) !important; border-color: var(--rv-red) !important; }
/* content */
.content-wrapper { background: #f8fafc !important; }
.box { border-radius: 12px !important; border: 1px solid var(--rv-slate-200) !important; box-shadow: 0 1px 3px rgba(11,19,37,.08); overflow: hidden; }
.box-header > .box-title { font-weight: 800 !important; color: var(--rv-navy) !important; font-size: 15px !important; text-transform: none !important; }
a { color: var(--rv-navy); }
a:hover, a:focus { color: var(--rv-red); }
.table > thead > tr > th { background: var(--rv-navy); color: #fff !important; border-bottom: 0 !important; font-size: 11.5px; text-transform: uppercase; letter-spacing: .06em; }
.form-control { border-radius: 8px !important; border-color: var(--rv-slate-200) !important; }
.form-control:focus { border-color: var(--rv-navy) !important; box-shadow: 0 0 0 3px rgba(11,19,37,.12) !important; }
.label, .badge { border-radius: 999px !important; font-weight: 800 !important; }
.nav-tabs-custom > .nav-tabs > li.active { border-top-color: var(--rv-red) !important; }
.nav-tabs-custom > .nav-tabs > li.active > a { color: var(--rv-navy) !important; font-weight: 800; }
</style>
HTML;
});
