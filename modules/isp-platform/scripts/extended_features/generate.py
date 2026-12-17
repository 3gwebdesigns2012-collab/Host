#!/usr/bin/env python3
"""EXTENDED FEATURE SPECIFICATION generator (sections AJ-AZ, 270 features).

    python3 scripts/extended_features/generate.py

Reads the single source of truth in scripts/extension_spec/ and writes / splices every generated artefact:

  * database/migrations/<stamp>_extended_features_tables.php  (new record tables + alters on core tables)
  * app/Support/RecordCatalog.php        between  // EXTENDED FEATURES:BEGIN/END
  * resources/views/admin.blade.php      drawer groups, panels, SECTION_TEXT
  * public_html/assets/console-ops.js    OPS_LOADERS entries
  * resources/views/dashboard.blade.php  reseller drawer groups/links, hide rules, panels, script tag, page count
  * public_html/assets/console-reseller.js  LOADERS entries
  * app/Http/Controllers/ResellerConsoleController.php  SECTIONS entries
  * routes/api.php                       // EXTENDED FEATURES:BEGIN/END route block
  * docs/openapi.yaml                    # EXTENDED FEATURES:BEGIN/END path block
  * docs/feature-matrix.json             section E2 (270 items)  + docs/FEATURE-MATRIX.md
  * tests/Feature/ExtendedFeaturesTest.php  (generated test staying in sync with the spec)

Hand-written code (InsightService, Extension controllers, QrCode, console-ext.js, hotspot-ext.js) is referenced
through the evidence strings; the generator refuses to run when an evidence string names a class or method that
does not exist in app/, when an insight key is not served by InsightService, or when an action endpoint is not a
registered route.
"""
from __future__ import annotations

import datetime as _dt
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
sys.path.insert(0, os.path.join(ROOT, 'scripts', 'extension_spec'))
import spec as S  # noqa: E402
import spec_admin_intel  # noqa: E402,F401
import spec_admin_ops  # noqa: E402,F401
import spec_reseller_ai  # noqa: E402,F401
import spec_reseller_ops  # noqa: E402,F401

STAMP = os.environ.get('EXT_STAMP') or '2026_12_04_000004'   # after 2026_12_04_000003_extended_admin_tables.php
MIGRATION = f'{STAMP}_extended_features_tables.php'
Q = "'"
BEGIN_CAT = '            // EXTENDED FEATURES:BEGIN'
END_CAT = '            // EXTENDED FEATURES:END'

# Alters on core tables (plain fields the portal and console read; all nullable so live rows keep working).
# Only columns that no earlier migration declares: isp_clients.preferred_language and internet_packages.promo_note already come from
# the master-feature / store migrations, so declaring them again is a duplicate column in MySQL. scripts/check_mysql_migration.py
# compares every alter against the other migrations and fails the build on an overlap.
ALTERS: dict = {
    'client_sessions': ['ts:paused_at', 'pause_remaining_minutes:ui', 'rollover_mb:ui', 'ts:starts_at'],
    'isp_clients': ['rollover_balance_mb:ui', 'preferred_method:s40', 'birthday:s10', 'loyalty_points:ui', 'wallet_balance_minor:ui'],
    'internet_packages': ['ts:promo_ends_at', 'stock_limit:ui', 'stock_sold:ui', 'faq:t', 'preview_note:s240', 'preview_image_url:s500', 'gift_note:s120'],
}


def q(v) -> str:
    return Q + str(v).replace('\\', '\\\\').replace("'", "\\'") + Q


def h(v: str) -> str:
    return str(v).replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;').replace('"', '&quot;')


# ---------------------------------------------------------------------------------------------- fields
def nf(f: list) -> dict:
    """Normalise a field tuple of any accepted length into a dict (the specs use the short forms)."""
    name, typ, label = f[0], f[1], f[2]
    rest = list(f[3:])
    d = dict(name=name, type=typ, label=label, hint='', required=False, default=None, max=None, min=0, options=None)
    if typ == 'txt':
        if len(rest) >= 3:
            d['hint'], d['required'], d['max'] = rest[0], bool(rest[1]), int(rest[2])
        else:
            d['required'], d['max'] = bool(rest[0]) if rest else False, int(rest[1]) if len(rest) > 1 else 160
    elif typ in ('area', 'lines', 'dec', 'dt'):
        d['hint'] = rest[0] if rest else ''
        if typ == 'dt' and len(rest) >= 2:
            d['required'] = bool(rest[1])
        if typ == 'dec' and len(rest) >= 2 and rest[1] not in ('', None):
            d['default'] = rest[1]
    elif typ == 'num':
        if len(rest) >= 3:
            d['hint'], d['required'], d['default'] = rest[0], bool(rest[1]), int(rest[2] or 0)
        elif len(rest) == 2:
            d['hint'], d['min'] = rest[0], int(rest[1] or 0)
        elif len(rest) == 1:
            d['hint'] = rest[0]
    elif typ == 'bool':
        if len(rest) >= 2:
            d['hint'], d['default'] = rest[0], bool(rest[1])
        else:
            d['default'] = bool(rest[0]) if rest else True
    elif typ == 'sel':
        d['options'] = rest[0]
        d['default'] = rest[1] if len(rest) > 1 else ''
        d['hint'] = rest[2] if len(rest) > 2 else ''
    else:
        raise SystemExit(f'unknown field type {typ} in {f}')
    return d


def field_php(d: dict) -> str:
    name, lab, hint = q(d['name']), q(d['label']), (', ' + q(d['hint']) if d['hint'] else '')
    t = d['type']
    if t == 'txt':
        return f"{name} => $text({lab}, {d['max']}, {'true' if d['required'] else 'false'}{hint})"
    if t == 'area':
        return f"{name} => $area({lab}{hint})"
    if t == 'lines':
        return f"{name} => $lines({lab}{hint})"
    if t == 'num':
        mx = ', ' + str(d['max']) if d['max'] else ', null'
        return f"{name} => $num({lab}, {d['min']}{mx}{hint}{', true' if d['required'] else ''})"
    if t == 'dec':
        return f"{name} => $dec({lab}{hint})"
    if t == 'bool':
        return f"{name} => ['type' => 'boolean', 'label' => {lab}, 'default' => {'true' if d['default'] else 'false'}{hint}]"
    if t == 'sel':
        opts = ', '.join(q(k) + ' => ' + q(v) for k, v in d['options'].items())
        return f"{name} => $select({lab}, [{opts}], {q(d['default'])}{hint})"
    if t == 'dt':
        return f"{name} => $date({lab}{hint})"
    if t == 'ref':
        return f"{name} => $ref({lab}, 'resellers', 'name'{hint})"
    raise SystemExit(t)


def field_col(d: dict) -> str:
    """Migration column token for a normalised field (name:kind form understood by col())."""
    name, t = d['name'], d['type']
    if t == 'txt':
        return f'{name}:s{d["max"]}' if d['max'] and d['max'] <= 255 else f'{name}:t'
    if t in ('area',):
        return f'{name}:t'
    if t == 'lines':
        return f'{name}:j'
    if t == 'num':
        return f'{name}:ui={int(d["default"] or 0)}' if d['default'] is not None else f'{name}:i'
    if t == 'dec':
        return f'{name}:d'
    if t == 'bool':
        return f'{name}:b={"1" if d["default"] else "0"}'
    if t == 'sel':
        return f'{name}:s60'
    if t == 'dt':
        return f'ts:{name}'
    if t == 'ref':
        return 'rid'
    raise SystemExit(t)


# ---------------------------------------------------------------------------------------------- record sets
# Per-reseller one-row settings tables (the record endpoint refuses a second row with a plain message).
# Tables the hand-written services write to (chat turns, NPS answers, AI call log, product events, session alerts,
# growth decisions). They have no page of their own: every page that shows them is an insight reading them.
EXTRA_TABLES = {
    'chatbot_turns': ['rid', 'question:t', 'answer:t', 'matched:b=', 'idx:reseller_id', 'dt'],
    'client_nps_responses': ['rid', 'client_phone:s32', 'score:i', 'comment:t', 'idx:reseller_id', 'dt'],
    'ai_call_log': ['feature:s60', 'provider:s60', 'ok:b=', 'latency_ms:i', 'tokens:i', 'cost_minor:ui', 'idx:feature', 'dt'],
    'product_events': ['rid', 'feature:s60', 'event:s60', 'path:s190', 'idx:reseller_id', 'dt'],
    'session_alert_log': ['rid', 'type:s40', 'session_id:ui', 'client_phone:s32', 'idx:reseller_id', 'dt'],
    'growth_action_decisions': ['rid', 'action_key:s80', 'decision:s20', 'note:t', 'idx:reseller_id', 'dt'],
    # Public trust centre / DSR form (AM.168-169), client push subscriptions (AO.211) and scheduled purchase reminders (AJ.67).
    'dsr_requests': ['rid', 'type:s30', 'name:s120', 'email:s190', 'phone:s32', 'details:t', 'status:s20=received', 'reference:s24', 'ip_hash:s64', 'user_agent:s250', 'idx:reseller_id', 'dt'],
    'client_push_subscriptions': ['rid', 'client_phone:s32', 'endpoint:s600', 'p256dh:s500', 'auth:s200', 'topic:s40', 'idx:reseller_id', 'dt'],
    'scheduled_purchases': ['rid', 'isp_client_id:ui', 'package_id:ui', 'start_at:ts', 'method:s40', 'note:s120', 'status:s20=scheduled', 'idx:reseller_id', 'dt'],
}

SINGLE_ROW = {'portal_experience_settings', 'chatbot_settings', 'session_pause_rules', 'device_cleanup_rules', 'anti_sharing_rules', 'loyalty_rules'}


def record_sets() -> list[dict]:
    """Every table-backed record set: numbered features (record/both) and the backing sets, in spec order."""
    out = []
    for f in S.FEATURES:
        if f['kind'] in ('record', 'both'):
            out.append(dict(f, fid=f['id']))
    for b in S.BACKING_RECORDS:
        out.append(dict(b, fid='backing', kind='backing', title=b['label'], section='AJ', hint=b.get('hint', ''), widget=b.get('widget', ''),
                        evidence='', acceptance='', status='done', note='', params='', insight=None))
    seen = set()
    for r in out:
        if r['table'] in seen:
            raise SystemExit(f'duplicate table {r["table"]}')
        seen.add(r['table'])
        if r['kind'] == 'backing':
            r['scope'] = 'reseller' if r['page'] in S.RESELLER_PAGES else 'platform'
        else:
            r['scope'] = 'platform' if r['section'] in ('AK', 'AL', 'AM') else 'reseller'
        r['slug'] = r['table'].replace('_', '-')
        fields = [nf(x) for x in r['fields']]
        if r['scope'] == 'platform':
            for d in fields:
                if d['name'] == 'reseller_id' and d['type'] == 'num':      # admin-governed rows that belong to a reseller
                    d['type'] = 'ref'
                    d['ref'] = ['resellers', 'name']
                    r['tenant'] = True
        r['nfields'] = fields
        r['search'] = r.get('search') or [d['name'] for d in fields if d['type'] in ('txt', 'area')][:3] or [d['name'] for d in fields if d['type'] == 'sel'][:2] or [d['name'] for d in fields][:1]
        r['single'] = r['scope'] == 'reseller' and r['table'] in SINGLE_ROW
        for d in fields:
            if d['name'] not in r['columns'] and d['type'] == 'bool' and r.get('toggle') == d['name']:
                r['columns'][d['name']] = d['label']
    return out


def col(tok: str, alter: bool = False) -> str:
    """Column token -> Blueprint call (same vocabulary as scripts/extended_admin/generate.py)."""
    parts = tok.split(':')
    name, kind = parts[0], (parts[1] if len(parts) > 1 else parts[0])
    rest = parts[2:]
    if name in ('ts', 'uid', 'rid', 'dt', 'uniq', 'idx'):
        kind, rest = name, (parts[1:] if len(parts) > 1 else [])
        name = rest[0] if rest else None
    m = re.match(r'^([a-z]+)(\d+)?(?:=(.*))?$', kind)
    if m and m.group(1) in ('s', 't', 'j', 'b', 'i', 'ui', 'ub', 'd', 'fid'):
        kind = m.group(1)
        rest = ([m.group(2)] if m.group(2) else []) + ([('=' + m.group(3))] if m.group(3) is not None else []) + rest
    if kind in ('uniq', 'idx'):
        return f"$t->{'unique' if kind == 'uniq' else 'index'}([{', '.join(q(c) for c in name.split(','))}]);"
    if kind == 'dt':
        return '$t->timestamps();'
    if kind == 'rid':
        return f"$t->foreignId({q(name or 'reseller_id')})->nullable()->constrained('resellers')->nullOnDelete();"
    default = None
    if rest and rest[-1].startswith('='):
        default = rest[-1][1:]
        rest = rest[:-1]
    length = rest[0] if rest else None
    if kind == 's':
        return f"$t->string({q(name)}" + (f", {length}" if length else '') + ')' + (f"->default({q(default)})" if default is not None else '->nullable()') + ';'
    if kind == 't':
        return f"$t->text({q(name)})->nullable();"
    if kind == 'j':
        return f"$t->json({q(name)})->nullable();"
    if kind == 'b':
        return f"$t->boolean({q(name)})" + (f"->default({'true' if default in ('1', 'true') else 'false'})" if default is not None else '') + ';'
    if kind == 'i':
        return f"$t->integer({q(name)})->nullable();"
    if kind == 'ui':
        return f"$t->unsignedInteger({q(name)})" + (f"->default({int(default)})" if default is not None else '->nullable()') + ';'
    if kind == 'ub':
        return f"$t->unsignedBigInteger({q(name)})" + (f"->default({int(default)})" if default is not None else '->nullable()') + ';'
    if kind == 'd':
        return f"$t->decimal({q(name)}, 16, 4)->nullable();"
    if kind == 'ts':
        return f"$t->timestamp({q(name)})->nullable();"
    raise SystemExit(f'unknown column token {tok!r}')


def migration_php(records: list[dict]) -> str:
    out = ['<?php\n\n',
           '/**\n * EXTENDED FEATURE SPECIFICATION (sections AJ-AZ): record sets behind the client-portal switches, the admin intelligence,\n',
           ' * enterprise, operations and growth pages and the reseller AI, client-experience, operations and growth pages.\n *\n',
           ' * Generated by scripts/extended_features/generate.py - edit scripts/extension_spec/*.py, not this file. Every table carries a\n',
           ' * surrogate key and timestamps; reseller-owned tables reference resellers with nullOnDelete. Columns are only ever written through\n',
           ' * the plain-field record endpoints. The alters add nullable plain fields to the core tables the portal reads (pause, rollover,\n',
           ' * promotions, stock, FAQ, previews) so live rows keep working unchanged.\n */\n\n',
           'use Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n',
           'return new class extends Migration\n{\n    public function up(): void\n    {\n']
    for r in records:
        toks = []
        if r['scope'] == 'reseller':
            toks.append('rid')
        for d in r['nfields']:
            if d['name'] in ('created_at', 'updated_at', 'deleted_at'):
                continue   # provided by timestamps()/soft delete at the end of every table - declaring them again is a duplicate column
            toks.append(field_col(d))
        for t in (r.get('extra') or []):          # service-only columns (public keys, owner ids): never form fields
            toks.append(t)
        for u in (r.get('unique') or []):
            cols = list(u) + (['reseller_id'] if r['scope'] == 'reseller' and 'reseller_id' not in u else [])
            toks.append('uniq:' + ','.join(cols))
        if r['scope'] == 'reseller' and not any(t.startswith('uniq:') for t in toks):
            toks.append('idx:reseller_id')
        toks.append('dt')
        out.append(f"        Schema::create({q(r['table'])}, function (Blueprint $t) {{ $t->id(); $t->timestamp('deleted_at')->nullable(); " + ' '.join(col(t) for t in toks) + ' });\n')
    for table, toks in ALTERS.items():
        out.append(f"        Schema::table({q(table)}, function (Blueprint $t) {{ " + ' '.join(col(t, True) for t in toks) + ' });\n')
    for table, toks in EXTRA_TABLES.items():
        out.append(f"        Schema::create({q(table)}, function (Blueprint $t) {{ $t->id(); $t->timestamp('deleted_at')->nullable(); " + ' '.join(col(t) for t in toks) + ' });\n')
    out.append('    }\n\n    public function down(): void\n    {\n')
    for table, toks in ALTERS.items():
        names = [t.split(':')[1] if t.split(':')[0] in ('ts', 'uid', 'rid', 'dt') else t.split(':')[0] for t in toks]
        out.append(f"        Schema::table({q(table)}, function (Blueprint $t) {{ $t->dropColumn([{', '.join(q(c) for c in names)}]); }});\n")
    for r in reversed(records):
        out.append(f"        Schema::dropIfExists({q(r['table'])});\n")
    for table in reversed(list(EXTRA_TABLES)):
        out.append(f"        Schema::dropIfExists({q(table)});\n")
    out.append('    }\n};\n')
    return ''.join(out)


def catalog_php(records: list[dict]) -> str:
    out = ['            // ---------------------------------------------------------------- EXTENDED FEATURES (generated by scripts/extended_features/generate.py — sections AJ–AZ)\n']
    for r in records:
        fields = [d for d in r['nfields'] if not (d['type'] == 'ref' and d['name'] == 'reseller_id')]
        head = (f"            {q(r['slug'])} => ${r['scope']}(['table' => {q(r['table'])}, 'label' => {q(r['label'])}, 'search' => [{', '.join(q(c) for c in r['search'])}], "
                f"'toggle' => {q(r['toggle']) if r['toggle'] else 'null'}")
        if r.get('read_only'):
            head += ", 'read_only' => true"
        if r.get('role') and r['role'] != 'manager':
            head += f", 'role' => {q(r['role'])}"
        uniques = [list(u) + (['reseller_id'] if r['scope'] == 'reseller' and 'reseller_id' not in u else []) for u in (r.get('unique') or [])]
        if r['scope'] == 'reseller' and r['single']:
            uniques = [['reseller_id']]
        if uniques:
            head += ", 'unique' => [" + ', '.join('[' + ', '.join(q(c) for c in u) + ']' for u in uniques) + ']'
        if r.get('tenant'):
            head += ", 'tenant_scope' => true"
        head += ", 'soft_delete' => true, 'reason' => true, 'fields' => ["
        if fields:
            head += ', '.join(field_php(d) for d in fields)
        head += '], \'columns\' => [' + ', '.join(q(k) + ' => ' + q(v) for k, v in r['columns'].items()) + ']]),\n'
        out.append(head)
    return ''.join(out)


# ---------------------------------------------------------------------------------------------- pages
def page_features() -> dict:
    """page slug -> ordered list of features (non-portal kinds) in spec order."""
    out: dict = {}
    for f in S.FEATURES:
        if f['kind'] == 'portal' or not f.get('page'):
            continue
        out.setdefault(f['page'], []).append(f)
    return out


def records_by_page(records: list[dict]) -> dict:
    out: dict = {}
    for r in records:
        out.setdefault(r['page'], []).append(r)
    return out


def actions_by_page(pf: dict, records: list[dict]) -> dict:
    """page slug -> ordered action keys (widget of each feature / record set, then the feature's own action)."""
    out: dict = {}
    for slug, feats in pf.items():
        keys = []
        for f in feats:
            if f.get('widget') and f['widget'] in S.ACTIONS and f['widget'] not in keys:
                keys.append(f['widget'])
        out[slug] = keys
    for r in records:
        if r.get('widget') and r['widget'] in S.ACTIONS and r['widget'] not in out.setdefault(r['page'], []):
            out[r['page']].append(r['widget'])
    return out


def action_portal(key: str) -> str:
    return 'reseller' if S.ACTIONS[key]['endpoint'].startswith('/api/reseller') else 'admin'


def ext_panel_inner(slug: str, feats: list[dict], recs: list[dict], actions: list[str], portal: str) -> str:
    # admin and reseller consoles share several page slugs (ai-copy, ai-translation ...): each console renders only its own
    # insights, widgets, record sets and actions.
    feats = [f for f in feats if portal_of(f) == portal]
    recs = [r for r in recs if ('reseller' if r['scope'] == 'reseller' else 'admin') == portal]
    actions = [k for k in actions if action_portal(k) == portal]
    out = []
    seen_ins, seen_widget = set(), set()
    for f in feats:
        if f.get('insight') and f['insight'] not in seen_ins:
            seen_ins.add(f['insight'])
            out.append(f'<div class="ext-insight" data-ext-insight="{h(f["insight"])}"' + (f' data-params="{h(f["params"])}"' if f.get('params') else '') + f' data-feature="{h(f["id"])}"></div>')
        if f['kind'] == 'bespoke' and f['widget'] not in seen_widget:
            seen_widget.add(f['widget'])
            a = S.ACTIONS.get(f['widget'])
            if not a:
                continue
            if not a['fields'] and a['method'] == 'GET' and not a['endpoint'].startswith('/api/'):
                out.append(f'<p class="ext-link" data-ext-widget="{h(f["widget"])}" data-feature="{h(f["id"])}"><a class="ext-action-link" href="{h(a["endpoint"])}" data-ext-action="{h(f["widget"])}">{h(a["title"])}</a> <span class="small">{h(a["hint"])}</span></p>')
            else:
                out.append(f'<div class="ext-widget" data-ext-widget="{h(f["widget"])}" data-feature="{h(f["id"])}" data-title="{h(a["title"])}" data-endpoint="{h(a["endpoint"])}" data-method="{h(a["method"])}" data-fields="{h(a["fields"])}" data-hint="{h(a["hint"])}" data-confirm="{h(a["confirm"])}"></div>')
    for r in recs:
        if r.get('hint'):
            out.append(f'<h3>{h(r["label"])}s</h3><p class="small">{h(r["hint"])}</p>')
        else:
            out.append(f'<h3>{h(r["label"])}s</h3>')
        out.append(f'<div data-crud="{h(r["slug"])}" data-title="{h(r["label"])}"></div>')
    for key in actions:
        a = S.ACTIONS[key]
        fields = a['fields'].replace('"', '&quot;')
        # GET actions that open a public page are plain links; /api/ GET actions (narrate, board pack, downloads) need the bearer token, so they are widgets
        if not a['fields'] and a['method'] == 'GET' and not a['endpoint'].startswith('/api/'):
            out.append(f'<p class="ext-link"><a class="ext-action-link" href="{h(a["endpoint"])}" data-ext-action="{h(key)}">{h(a["title"])}</a> <span class="small">{h(a["hint"])}</span></p>')
        else:
            out.append(f'<div class="ext-action" data-ext-action="{h(key)}" data-title="{h(a["title"])}" data-endpoint="{h(a["endpoint"])}" data-method="{h(a["method"])}" data-fields="{fields}" data-hint="{h(a["hint"])}" data-confirm="{h(a["confirm"])}"></div>')
    return ''.join(out)


# ---------------------------------------------------------------------------------------------- admin console
def admin_groups() -> dict:
    groups: dict = {}
    for slug, (group, title, icon, _sub) in S.ADMIN_PAGES.items():
        groups.setdefault(group, []).append(f"'{slug}' => ['{title.replace(chr(39), chr(92) + chr(39))}', '{icon}']")
    return groups


def drawer_php() -> str:
    return ''.join(f"        '{g}' => [{', '.join(items)}],\n" for g, items in admin_groups().items())


def panels_html(pf: dict, rbw: dict, abp: dict) -> str:
    out = []
    for slug, (_group, title, _icon, sub) in S.ADMIN_PAGES.items():
        out.append(f'<section class="panel ext-page" style="margin-top:18px" id="{slug}Panel" data-panel-section="{slug}"><h2>{h(title)}</h2><p class="small">{h(sub)}</p>')
        out.append(ext_panel_inner(slug, pf.get(slug, []), rbw.get(slug, []), abp.get(slug, []), 'admin'))
        out.append('</section>\n')
    return ''.join(out)


def section_text_js() -> str:
    return ''.join(f"'{slug}':['{title.replace(chr(39), chr(92) + chr(39))}','{sub.replace(chr(39), chr(92) + chr(39))}'],"
                   for slug, (_g, title, _i, sub) in S.ADMIN_PAGES.items())


def ops_js() -> str:
    return ',\n  '.join(f"'{slug}':loadExtSection.bind(null,'{slug}')" for slug in S.ADMIN_PAGES) + ',\n'


# ---------------------------------------------------------------------------------------------- reseller console
def reseller_groups() -> dict:
    groups: dict = {}
    for slug, (group, title, _sub) in S.RESELLER_PAGES.items():
        groups.setdefault(group, []).append((slug, title))
    return groups


def reseller_nav_html() -> str:
    out = []
    for group, items in reseller_groups().items():
        out.append(f'<div class="drawer-group" data-drawer-group="ext-{h(group.split(" (")[0].lower().replace(" ", "-"))}">{h(group)}</div>')
        for slug, title in items:
            out.append(f'<a href="/reseller/{slug}"@if(($consoleSection ?? \'all\') === \'{slug}\') class="active" aria-current="page"@endif>{h(title)}</a>')
    return '\n'.join(out) + '\n'


def reseller_css() -> str:
    return '\n'.join(f'body[data-console-section="{slug}"] [data-panel-section]:not([data-panel-section~="{slug}"]){{display:none}}' for slug in S.RESELLER_PAGES) + '\n'


def reseller_panels_html(pf: dict, rbw: dict, abp: dict) -> str:
    out = []
    for slug, (_group, title, sub) in S.RESELLER_PAGES.items():
        out.append(f'<section class="panel ext-page" style="margin-top:18px" id="{slug}Panel" data-panel-section="{slug}"><h2>{h(title)}</h2><p class="small">{h(sub)}</p>')
        out.append(ext_panel_inner(slug, pf.get(slug, []), rbw.get(slug, []), abp.get(slug, []), 'reseller'))
        out.append('</section>\n')
    return ''.join(out)


def reseller_loaders_js() -> str:
    return ' ' + ' '.join(f"'{slug}': () => EXT.loadSection('{slug}')," for slug in S.RESELLER_PAGES)


def sections_php() -> str:
    items = [f"'{slug}' => '{title.replace(chr(39), chr(92) + chr(39))}'" for slug, (_g, title, _s) in S.RESELLER_PAGES.items()]
    return '        // EXTENDED FEATURES:BEGIN\n        ' + ', '.join(items) + ",\n        // EXTENDED FEATURES:END\n"


# ---------------------------------------------------------------------------------------------- routes
def route_block() -> str:
    L = []
    A = L.append
    A('// Extended feature specification (sections AJ-AZ): insights, actions, portal extensions, public trust pages')
    A("$extInsight = \\App\\Http\\Controllers\\Api\\ExtensionInsightController::class;")
    A("$extOps = \\App\\Http\\Controllers\\Api\\ExtensionOpsController::class;")
    A("$portalExtX = \\App\\Http\\Controllers\\Api\\PortalExtensionController::class;")
    A("Route::get('/public/ext/info', [$portalExtX,'publicInfo'])->middleware('throttle:60,1,get_public_ext_info');")
    A("Route::get('/public/ext/legal/{kind}', [$portalExtX,'legal'])->middleware('throttle:60,1,get_public_ext_legal_kind');")
    A("Route::post('/public/ext/dsr', [$portalExtX,'dsrRequest'])->middleware('throttle:3,1,post_public_ext_dsr');")
    A("Route::get('/investor/{token}', [$portalExtX,'investor'])->middleware('throttle:30,1,get_investor_token')->where('token', '[A-Za-z0-9]{16,64}');")
    A("Route::get('/portal/{slug}/ext/recommendations', [$portalExtX,'recommendations'])->middleware('throttle:60,1,get_portal_slug_ext_recommendations');")
    A("Route::get('/portal/{slug}/ext/info', [$portalExtX,'info'])->middleware('throttle:60,1,get_portal_slug_ext_info');")
    A("Route::get('/portal/{slug}/ext/faq', [$portalExtX,'faq'])->middleware('throttle:60,1,get_portal_slug_ext_faq');")
    A("Route::post('/portal/{slug}/ext/chat', [$portalExtX,'chat'])->middleware('throttle:20,1,post_portal_slug_ext_chat');")
    A("Route::post('/portal/{slug}/ext/nps', [$portalExtX,'nps'])->middleware('throttle:10,1,post_portal_slug_ext_nps');")
    A("Route::post('/portal/{slug}/ext/feedback', [$portalExtX,'feedback'])->middleware('throttle:10,1,post_portal_slug_ext_feedback');")
    A("Route::post('/portal/{slug}/ext/track', [$portalExtX,'track'])->middleware('throttle:60,1,post_portal_slug_ext_track');")
    A("Route::get('/portal/ext/session', [$portalExtX,'session'])->middleware('throttle:60,1,get_portal_ext_session');")
    A("Route::post('/portal/ext/session/pause', [$portalExtX,'pause'])->middleware('throttle:10,1,post_portal_ext_session_pause');")
    A("Route::post('/portal/ext/session/resume', [$portalExtX,'resume'])->middleware('throttle:10,1,post_portal_ext_session_resume');")
    A("Route::post('/portal/ext/session/extend', [$portalExtX,'extend'])->middleware('throttle:10,1,post_portal_ext_session_extend');")
    A("Route::get('/portal/ext/loyalty', [$portalExtX,'loyalty'])->middleware('throttle:30,1,get_portal_ext_loyalty');")
    A("Route::post('/portal/ext/loyalty/redeem', [$portalExtX,'redeemPoints'])->middleware('throttle:10,1,post_portal_ext_loyalty_redeem');")
    A("Route::get('/portal/ext/wallet', [$portalExtX,'wallet'])->middleware('throttle:30,1,get_portal_ext_wallet');")
    A("Route::get('/portal/ext/family', [$portalExtX,'family'])->middleware('throttle:30,1,get_portal_ext_family');")
    A("Route::post('/portal/ext/family', [$portalExtX,'addFamilyMember'])->middleware('throttle:10,1,post_portal_ext_family');")
    A("Route::delete('/portal/ext/family/{id}', [$portalExtX,'removeFamilyMember'])->middleware('throttle:10,1,delete_portal_ext_family_id')->whereNumber('id');")
    A("Route::get('/portal/ext/devices', [$portalExtX,'devices'])->middleware('throttle:30,1,get_portal_ext_devices');")
    A("Route::post('/portal/ext/devices/trust', [$portalExtX,'trustDevice'])->middleware('throttle:10,1,post_portal_ext_devices_trust');")
    A("Route::delete('/portal/ext/devices/{id}', [$portalExtX,'revokeDevice'])->middleware('throttle:10,1,delete_portal_ext_devices_id')->whereNumber('id');")
    A("Route::post('/portal/ext/push/subscribe', [$portalExtX,'pushSubscribe'])->middleware('throttle:5,1,post_portal_ext_push_subscribe');")
    A("Route::post('/portal/ext/push/test', [$portalExtX,'pushTest'])->middleware('throttle:3,1,post_portal_ext_push_test');")
    A("Route::post('/portal/ext/schedule', [$portalExtX,'schedulePurchase'])->middleware('throttle:10,1,post_portal_ext_schedule');")
    A("Route::get('/portal/ext/schedules', [$portalExtX,'schedules'])->middleware('throttle:30,1,get_portal_ext_schedules');")
    A("Route::delete('/portal/ext/schedules/{id}', [$portalExtX,'cancelSchedule'])->middleware('throttle:10,1,delete_portal_ext_schedules_id')->whereNumber('id');")
    A("Route::get('/portal/ext/usage', [$portalExtX,'usage'])->middleware('throttle:30,1,get_portal_ext_usage');")
    A("Route::get('/portal/ext/offers', [$portalExtX,'offers'])->middleware('throttle:30,1,get_portal_ext_offers');")
    A("Route::get('/portal/{slug}/ext/insights', [$portalExtX,'insights'])->middleware('throttle:30,1,get_portal_slug_ext_insights');")
    A("Route::get('/portal/{slug}/ext/grace-offer', [$portalExtX,'graceOffer'])->middleware('throttle:30,1,get_portal_slug_ext_grace_offer');")
    A("Route::get('/portal/{slug}/ext/upgrade/quote', [$portalExtX,'upgradeQuote'])->middleware('throttle:30,1,get_portal_slug_ext_upgrade_quote');")
    A("Route::post('/portal/{slug}/ext/paybill/verify', [$portalExtX,'paybillVerify'])->middleware('throttle:10,1,post_portal_slug_ext_paybill_verify');")
    A("$twoFactor = \\App\\Http\\Controllers\\Api\\TwoFactorController::class;")
    A("Route::post('/auth/webauthn/options', [$twoFactor,'webauthnAssertOptions'])->middleware('throttle:8,1,post_auth_webauthn_options');")
    A("Route::post('/auth/webauthn/verify', [$twoFactor,'webauthnVerify'])->middleware('throttle:8,1,post_auth_webauthn_verify');")
    A("Route::middleware(['auth:sanctum','block.enrolment','main.admin'])->prefix('admin')->group(function () use ($extInsight, $extOps, $twoFactor) {")
    A("    Route::get('/insights/{key}', [$extInsight,'admin'])->middleware('throttle:240,1,get_admin_insights_key')->where('key', '[a-z0-9_]+');")
    A("    Route::get('/ext/{action}', [$extOps,'adminGet'])->middleware('throttle:30,1,get_admin_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("    Route::post('/ext/{action}', [$extOps,'adminPost'])->middleware('throttle:30,1,post_admin_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("    Route::post('/auth/webauthn/options', [$twoFactor,'webauthnOptions'])->middleware('throttle:5,1,post_admin_auth_webauthn_options');")
    A("    Route::post('/auth/webauthn/register', [$twoFactor,'webauthnRegister'])->middleware('throttle:5,1,post_admin_auth_webauthn_register');")
    A("});")
    A("Route::middleware(['auth:sanctum','block.enrolment'])->prefix('reseller')->group(function () use ($extInsight, $extOps) {")
    A("    Route::get('/insights/{key}', [$extInsight,'reseller'])->middleware('throttle:240,1,get_reseller_insights_key')->where('key', '[a-z0-9_]+');")
    A("    Route::get('/ext/{action}', [$extOps,'resellerGet'])->middleware('throttle:60,1,get_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("    Route::post('/ext/{action}', [$extOps,'resellerPost'])->middleware('throttle:30,1,post_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("    Route::put('/ext/{action}', [$extOps,'resellerPut'])->middleware('throttle:30,1,put_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("    Route::delete('/ext/{action}', [$extOps,'resellerDelete'])->middleware('throttle:20,1,delete_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');")
    A("});")
    return '\n'.join(L) + '\n'


def route_path_for(action: dict) -> str:
    """Route path (normalised like check_feature_integration.norm) for an action endpoint, inside its portal prefix."""
    ep = action['endpoint']
    if ep.startswith('/api/'):
        return ep[4:]
    base = '/admin' if ep.startswith(A_ADMIN) else ('/reseller' if ep.startswith(A_RESELLER) else '')
    rest = ep[len(A_ADMIN):] if ep.startswith(A_ADMIN) else (ep[len(A_RESELLER):] if ep.startswith(A_RESELLER) else ep)
    rest = re.sub(r'\{[^}]+\}', '{x}', rest)
    if rest.endswith('/'):
        rest = rest[:-1]
    return (base + rest) if base else rest


A_ADMIN = '/api/admin/ext'
A_RESELLER = '/api/reseller/ext'


# ---------------------------------------------------------------------------------------------- openapi
def openapi_block(routes: list) -> str:
    """routes: (method, full path, summary[, secured]) - summaries are quoted because several contain ": " """
    out = ['  # EXTENDED FEATURES:BEGIN\n']
    by_path: dict = {}
    for route in routes:
        method, path, summary = route[0], route[1], route[2]
        secured = route[3] if len(route) > 3 else True
        by_path.setdefault(path, []).append((method, summary, secured))
    for path, ops in by_path.items():
        out.append(f'  {path}:\n')
        for method, summary, secured in ops:
            params = re.findall(r'\{([a-zA-Z]+)\}', path)
            q = json.dumps(summary, ensure_ascii=False)
            out.append(f'    {method.lower()}:\n' + ('      security: [{ bearerAuth: [] }]\n' if secured else '') + f'      summary: {q}\n')
            if params:
                out.append('      parameters:\n')
                for p in params:
                    typ = 'integer' if p == 'id' else 'string'
                    out.append(f'        - {{ in: path, name: {p}, required: true, schema: {{ type: {typ} }} }}\n')
            out.append("      responses:\n        '200': { description: JSON payload }\n" if path.startswith('/api/') else "      responses:\n        '200': { description: HTML page }\n")
            if method in ('POST', 'PUT', 'PATCH'):
                out.append("        '422': { description: Validation failed }\n")
            out.append("        '401': { description: Unauthenticated }\n        '403': { description: Role or scope not permitted }\n")
    out.append('  # EXTENDED FEATURES:END\n')
    return ''.join(out)


def public_routes_for_openapi() -> list[tuple[str, str, str]]:
    block = route_block()
    out = []
    for line in block.split('\n'):
        m = re.search(r"Route::(get|post|put|patch|delete)\('([^']+)'", line)
        if not m:
            continue
        method, path = m.group(1).upper(), m.group(2)
        if path.startswith('/portal/{slug}/ext') or path.startswith('/portal/ext') or path.startswith('/public/ext') or path.startswith('/investor'):
            summary = re.search(r"\[\$portalExtX,'(\w+)'\]", line)
            out.append((method, '/api' + path, 'Portal / public extension · ' + (summary.group(1) if summary else path)))
    return out


# ---------------------------------------------------------------------------------------------- matrix + test
SECTION_TITLES = {
    'AJ': 'Client portal — discovery, checkout, session, UX and power features (1–75)',
    'AK': 'Admin — platform intelligence & AI (76–95)',
    'AL': 'Admin — enterprise & regional controls (96–110)',
    'AM': 'Admin — advanced operations, security, public trust (111–175)',
    'AN': 'Reseller — AI & smart automation (176–191)',
    'AO': 'Reseller — client experience & retention (192–221)',
    'AP': 'Reseller — operations & efficiency (222–246)',
    'AQ': 'Reseller — growth & business (247–270)',
}


def evidence_for(f: dict, rby: dict) -> str:
    kind = f['kind']
    parts = []
    if f.get('evidence'):
        parts.append(f['evidence'])
    if kind in ('record', 'both') and f.get('table'):
        parts.append(f'RecordCatalog resource {f["table"].replace("_", "-")} (page {f["page"]})')
    if kind in ('insight', 'both'):
        parts.append(f'InsightService::{f["insight"]} served at /api/{portal_of(f)}/insights/{f["insight"]}')
    if kind == 'bespoke':
        parts.append(f'console-ext.js widget {f["widget"]} on page {f["page"]}')
    if f.get('page') and kind != 'portal':
        parts.append(f'console page {f["page"]}')
    parts.append(f'migration {MIGRATION}')
    return '; '.join(parts)


def update_matrix(rby: dict) -> None:
    path = os.path.join(ROOT, 'docs', 'feature-matrix.json')
    m = json.load(open(path, encoding='utf-8'))
    m['sections'] = [sec for sec in m['sections'] if sec['id'] != 'E2']
    items = []
    for f in S.FEATURES:
        sec, n = f['section'], f['n']
        kind_note = {'portal': 'Client portal', 'record': 'Record set', 'insight': 'Live insight', 'both': 'Insight + record set', 'bespoke': 'Console widget', 'existing': 'Shipped earlier'}[f['kind']]
        note = f' — {f["note"]}' if f.get('note') else ''
        items.append({'id': f'{sec}.{n:02d}', 'feature': f'{f["title"]} ({kind_note}, {SECTION_TITLES[sec].split(" — ")[0]}){note}',
                      'acceptance': f.get('acceptance') or 'See the evidence column; the page lists what the feature does.',
                      'status': f.get('status', 'done'), 'evidence': evidence_for(f, rby)})
    m['sections'].append({'id': 'E2', 'title': 'Extended feature specification (sections AJ–AZ, 270 features): client portal (AJ), admin intelligence/enterprise/operations (AK–AM), reseller AI, client experience, operations and growth (AN–AQ)',
                          'tier': 'All tiers', 'items': items})
    title = m['_meta']['title'].split(' + extended feature specification')[0]
    m['_meta']['title'] = title + ' + extended feature specification (sections AJ–AZ)'
    m['_meta']['generated'] = _dt.date.today().isoformat()
    open(path, 'w', encoding='utf-8').write(json.dumps(m, indent=1, ensure_ascii=False))


def test_php(records: list[dict], insights: list[tuple[str, str]], pages: dict) -> str:
    admin_pages = sorted(S.ADMIN_PAGES)
    res_pages = sorted(S.RESELLER_PAGES)
    admin_ins = sorted({k for p, k in insights if p == 'admin'})
    res_ins = sorted({k for p, k in insights if p == 'reseller'})
    admin_rec = sorted(r['slug'] for r in records if r['scope'] == 'platform')
    res_rec = sorted(r['slug'] for r in records if r['scope'] == 'reseller')
    actions_admin = sorted({a['endpoint'][len(A_ADMIN):] for a in S.ACTIONS.values() if a['endpoint'].startswith(A_ADMIN)})
    actions_res = sorted({a['endpoint'][len(A_RESELLER):] for a in S.ACTIONS.values() if a['endpoint'].startswith(A_RESELLER)})
    def php_arr(xs):
        return '[' + ', '.join("'" + x + "'" for x in xs) + ']'
    return f'''<?php

namespace Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

/**
 * EXTENDED FEATURE SPECIFICATION (sections AJ-AZ). Generated by scripts/extended_features/generate.py from
 * scripts/extension_spec — the lists below are the spec itself, so a feature that is specified but not served fails here.
 */
final class ExtendedFeaturesTest extends TestCase
{{
    use RefreshDatabase;

    private const ADMIN_PAGES = {php_arr(admin_pages)};
    private const RESELLER_PAGES = {php_arr(res_pages)};
    private const ADMIN_INSIGHTS = {php_arr(admin_ins)};
    private const RESELLER_INSIGHTS = {php_arr(res_ins)};
    private const ADMIN_RECORDS = {php_arr(admin_rec)};
    private const RESELLER_RECORDS = {php_arr(res_rec)};
    private const ADMIN_ACTIONS = {php_arr(actions_admin)};
    private const RESELLER_ACTIONS = {php_arr(actions_res)};

    private string $adminToken = '';
    private string $ownerToken = '';
    private int $reseller = 0;

    protected function setUp(): void
    {{
        parent::setUp(); config(['app.debug' => true]); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \\App\\Models\\User::find($owner)->createToken('owner')->plainTextToken;
        $this->adminToken = \\App\\Models\\User::find($admin)->createToken('admin')->plainTextToken;
        DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }}

    private function as(string $token): static
    {{
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }}

    /** The next requests carry no bearer token: withHeaders() is sticky for the whole test, so drop it explicitly. */
    private function anonymous(): static
    {{
        $this->app['auth']->forgetGuards(); $this->flushHeaders();
        return $this->withHeaders(['Accept' => 'application/json']);
    }}

    /** The server's own message for a 5xx, so a failure in CI names the exception instead of just the number. */
    private static function describe(\\Illuminate\\Testing\\TestResponse $response): string
    {{
        $status = $response->getStatusCode();
        if ($status < 500) {{ return $status === 200 ? '200' : $status.' '.\\Illuminate\\Support\\Str::limit($response->content(), 200); }}
        $json = $response->json();
        $message = is_array($json) ? ($json['message'] ?? '') : '';
        $file = is_array($json) ? ($json['file'] ?? '') : '';
        return $status.' '.\\Illuminate\\Support\\Str::limit($message.' @ '.basename((string) $file).':'.(is_array($json) ? ($json['line'] ?? '') : ''), 220);
    }}

    public function test_every_specified_record_table_and_catalog_resource_exists(): void
    {{
        $catalog = \\App\\Support\\RecordCatalog::all();
        foreach (['ADMIN_RECORDS' => self::ADMIN_RECORDS, 'RESELLER_RECORDS' => self::RESELLER_RECORDS] as $label => $slugs) {{
            foreach ($slugs as $slug) {{
                $this->assertArrayHasKey($slug, $catalog, $label.' resource '.$slug);
                $def = $catalog[$slug];
                $this->assertTrue(\\Illuminate\\Support\\Facades\\Schema::hasTable($def['table']), $slug.' table '.$def['table']);
                foreach ($def['fields'] as $name => $f) {{ $this->assertTrue(\\Illuminate\\Support\\Facades\\Schema::hasColumn($def['table'], $name), $slug.' column '.$name); }}
                foreach (array_keys($def['columns']) as $c) {{ if (in_array($c, ['created_at', 'updated_at'], true)) {{ continue; }} $this->assertTrue(\\Illuminate\\Support\\Facades\\Schema::hasColumn($def['table'], $c), $slug.' column '.$c); }}
                $this->assertFalse(isset($f['json']), 'fields are plain, never raw JSON');
            }}
        }}
        $this->assertSame([], array_values(array_intersect(self::RESELLER_RECORDS, array_diff(array_keys($catalog), array_keys(\\App\\Support\\RecordCatalog::resellerResources())))), 'every reseller record is reachable from the reseller portal');
        $this->assertSame([], array_values(array_intersect(self::ADMIN_RECORDS, array_keys(\\App\\Support\\RecordCatalog::resellerResources()))), 'admin-governed records never leak into the reseller portal');
    }}

    public function test_core_tables_carry_the_new_plain_fields(): void
    {{
        foreach (['client_sessions' => ['paused_at', 'pause_remaining_minutes', 'rollover_mb', 'starts_at'], 'isp_clients' => ['rollover_balance_mb', 'preferred_method', 'birthday', 'loyalty_points', 'wallet_balance_minor'],
                     'internet_packages' => ['promo_note', 'promo_ends_at', 'stock_limit', 'stock_sold', 'faq', 'preview_note', 'preview_image_url', 'gift_note']] as $table => $cols) {{
            foreach ($cols as $c) {{ $this->assertTrue(\\Illuminate\\Support\\Facades\\Schema::hasColumn($table, $c), $table.'.'.$c); }}
        }}
    }}

    public function test_every_admin_and_reseller_page_is_a_console_section_with_a_panel_and_a_drawer_entry(): void
    {{
        $admin = (string)$this->get('/admin')->assertOk()->getContent();
        foreach (self::ADMIN_PAGES as $slug) {{
            $this->assertStringContainsString('data-section="'.$slug.'"', $admin, $slug.' is in the admin drawer');
            $this->assertStringContainsString('data-panel-section="'.$slug.'"', $admin, $slug.' has its own admin panel');
            $this->assertSame(1, preg_match_all('/data-panel-section="'.$slug.'"/', $admin), $slug.' has exactly one panel');
        }}
        $sections = \\App\\Http\\Controllers\\ResellerConsoleController::SECTIONS;
        foreach (self::RESELLER_PAGES as $slug) {{
            $this->assertArrayHasKey($slug, $sections, $slug.' is a reseller console section');
            $html = (string)$this->get('/reseller/'.$slug)->assertOk()->getContent();
            $this->assertStringContainsString('href="/reseller/'.$slug.'" class="active" aria-current="page">', $html);
            $this->assertStringContainsString('body[data-console-section="'.$slug.'"] [data-panel-section]:not([data-panel-section~="'.$slug.'"]){{display:none}}', $html);
            $this->assertGreaterThanOrEqual(1, preg_match_all('/data-panel-section~="'.$slug.'"/', $html), $slug.' shows its panel');
        }}
        $dash = (string)$this->get('/dashboard')->assertOk()->getContent();
        foreach (self::RESELLER_PAGES as $slug) {{ $this->assertStringContainsString('<a href="/reseller/'.$slug.'"', $dash, $slug.' is in the reseller drawer'); }}
        $this->assertStringContainsString('<script src="/assets/console-ext.js" defer></script>', $dash);
        $this->assertStringContainsString('<script src="/assets/console-ext.js" defer></script>', $admin);
    }}

    public function test_every_insight_key_answers_with_the_standard_shape_for_both_portals(): void
    {{
        $this->withoutMiddleware(\\Illuminate\\Routing\\Middleware\\ThrottleRequests::class); // the loops below exceed the per-minute throttles
        foreach (self::ADMIN_INSIGHTS as $key) {{
            $r = $this->as($this->adminToken)->getJson('/api/admin/insights/'.$key);
            $this->assertSame(200, $r->getStatusCode(), $key.': '.self::describe($r));
            $this->assertInsightShape($r->json(), 'admin', $key);
        }}
        foreach (self::RESELLER_INSIGHTS as $key) {{
            $r = $this->as($this->ownerToken)->getJson('/api/reseller/insights/'.$key);
            $this->assertSame(200, $r->getStatusCode(), $key.': '.self::describe($r));
            $this->assertInsightShape($r->json(), 'reseller', $key);
            $this->assertSame(401, $this->anonymous()->getJson('/api/reseller/insights/'.$key)->getStatusCode(), $key.' needs a session');
        }}
        $this->assertSame(404, $this->as($this->adminToken)->getJson('/api/admin/insights/does_not_exist')->getStatusCode());
        $this->assertSame(401, $this->anonymous()->getJson('/api/admin/insights/anomalies')->getStatusCode());
        $this->assertSame(403, $this->as($this->ownerToken)->getJson('/api/admin/insights/anomalies')->getStatusCode(), 'a reseller never reaches admin insights');
    }}

    private function assertInsightShape(array $doc, string $portal, string $key): void
    {{
        $this->assertSame($key, $doc['key'] ?? null);
        $this->assertContains($doc['status'] ?? '', ['ok', 'thin'], 'an insight is ok or says the data is thin');
        $this->assertIsString($doc['summary'] ?? null);
        $this->assertNotSame('', $doc['summary']);
        $this->assertIsArray($doc['tiles'] ?? null);
        $this->assertIsArray($doc['notes'] ?? null);
        $this->assertIsArray($doc['suggestions'] ?? null);
        foreach ($doc['suggestions'] as $s) {{ $this->assertFalse($s['blocking'] ?? true, 'AI suggestions never block a workflow'); }}
        $this->assertIsArray($doc['tables'] ?? null);
        foreach ($doc['tables'] as $tbl) {{ $this->assertIsArray($tbl['columns'] ?? null); $this->assertIsArray($tbl['rows'] ?? null); }}
    }}

    public function test_every_reseller_record_set_round_trips_through_the_plain_field_endpoints(): void
    {{
        $this->withoutMiddleware(\\Illuminate\\Routing\\Middleware\\ThrottleRequests::class); // 80+ lists and CSV exports in one go
        foreach (self::RESELLER_RECORDS as $slug) {{
            $list = $this->as($this->ownerToken)->getJson('/api/reseller/records/'.$slug);
            $this->assertSame(200, $list->getStatusCode(), $slug.': '.self::describe($list));
            $this->assertArrayHasKey('fields', $list->json());
            $this->assertArrayHasKey('columns', $list->json());
            $csv = $this->as($this->ownerToken)->get('/api/reseller/records/'.$slug.'/export.csv');
            $this->assertSame(200, $csv->getStatusCode(), $slug.' csv'); // export.csv is a StreamedResponse (no status() helper), so getStatusCode()
        }}
        foreach (self::ADMIN_RECORDS as $slug) {{
            $this->assertSame(200, $this->as($this->adminToken)->getJson('/api/admin/records/'.$slug)->getStatusCode(), $slug);
            $this->assertContains($this->as($this->ownerToken)->getJson('/api/reseller/records/'.$slug)->getStatusCode(), [403, 404], $slug.' is platform-only');
        }}
    }}

    public function test_every_action_endpoint_is_routed_on_its_portal(): void
    {{
        $this->withoutMiddleware(\\Illuminate\\Routing\\Middleware\\ThrottleRequests::class);
        $routes = app('router')->getRoutes();
        $routed = static function (string $portal, string $method, string $path) use ($routes): bool {{
            $request = \\Illuminate\\Http\\Request::create($path, $method); // ask the router itself: multi-segment actions (ai/copy, exports/download/<token>) are matched by /ext/{{action}}
            foreach ($routes as $route) {{
                if (str_starts_with($route->uri(), 'api/'.$portal.'/ext/') && in_array($method, $route->methods(), true) && $route->matches($request)) {{ return true; }}
            }}
            return false;
        }};
        foreach (['admin' => self::ADMIN_ACTIONS, 'reseller' => self::RESELLER_ACTIONS] as $portal => $actions) {{
            foreach ($actions as $a) {{
                $path = '/api/'.$portal.'/ext/'.ltrim($a, '/');
                $this->assertTrue($routed($portal, 'POST', $path) || $routed($portal, 'GET', $path), $portal.' action '.$a.' is routed');
            }}
        }}
        $this->assertSame(404, $this->as($this->ownerToken)->postJson('/api/reseller/ext/does-not-exist')->getStatusCode());
        $this->assertSame(404, $this->as($this->adminToken)->postJson('/api/admin/ext/does-not-exist')->getStatusCode());
        $this->assertSame(401, $this->anonymous()->postJson('/api/reseller/ext/ai/copy')->getStatusCode(), 'actions need a session');
    }}

    public function test_public_extension_endpoints_and_trust_pages_answer_without_a_session(): void
    {{
        $this->withoutMiddleware(\\Illuminate\\Routing\\Middleware\\ThrottleRequests::class);
        $this->getJson('/api/public/ext/info')->assertStatus(200)->assertJsonPath('platform.country', 'KE');
        $now = now();
        DB::table('tos_versions')->insert(['version' => '1.0', 'title' => 'Privacy policy', 'body' => 'We keep only what billing needs.', 'forced' => false, 'published_at' => $now, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->getJson('/api/public/ext/legal/privacy')->assertStatus(200)->assertJsonPath('title', 'Privacy policy');
        $this->getJson('/api/public/ext/legal/sla')->assertStatus(404);
        // DSR: consent and a real type are required (422); a valid request is stored with a reference and reaches the admin queue
        $this->postJson('/api/public/ext/dsr', ['type' => 'access', 'email' => 'client@example.co.ke', 'details' => 'Please send me my data'])->assertStatus(422);
        $dsr = $this->postJson('/api/public/ext/dsr', ['type' => 'access_export', 'name' => 'Jane Wanjiku', 'email' => 'client@example.co.ke', 'details' => 'Please send me a copy of my data.', 'consent' => true]);
        $dsr->assertStatus(201)->assertJsonPath('received', true);
        $this->assertMatchesRegularExpression('/^DSR-[A-Z0-9]{{6}}$/', $dsr->json('reference'));
        $this->assertDatabaseHas('dsr_requests', ['email' => 'client@example.co.ke', 'status' => 'received', 'type' => 'access_export']);
        // public trust pages, security.txt and the admin manifest (routes/web.php) render the same documents
        $this->get('/trust-center')->assertStatus(200)->assertSee('Compliance evidence')->assertSee('Security disclosure');
        $this->get('/privacy-center')->assertStatus(200)->assertSee('How long we keep data')->assertSee('Your rights');
        $this->get('/privacy/request')->assertStatus(200)->assertSee('Request access, correction or deletion');
        $txt = $this->get('/.well-known/security.txt'); $txt->assertStatus(200);
        $this->assertStringStartsWith('Contact: mailto:', $txt->getContent()); $this->assertStringContainsString('Expires: ', $txt->getContent());
        $this->getJson('/admin-manifest.webmanifest')->assertStatus(200)->assertJsonPath('start_url', '/admin');
        // investor view: token-scoped, read-only, 404 for unknown tokens
        $token = 'investor'.now()->format('YmdHis').'token';
        DB::table('investor_links')->insert(['reseller_id' => $this->reseller, 'name' => 'Partner', 'token' => $token, 'sections' => 'takings,growth', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/investor/'.$token)->assertStatus(200)->assertSee('Takings by day');
        $this->getJson('/api/investor/'.$token)->assertStatus(200)->assertJsonPath('currency', 'KES')->assertJsonPath('business', 'Kahawa WiFi');
        $this->get('/investor/unknowntoken00000000')->assertStatus(404);
    }}
}}
'''


# ---------------------------------------------------------------------------------------------- splicing helpers
def read(rel: str) -> str:
    return open(os.path.join(ROOT, rel), encoding='utf-8').read()


def write(rel: str, src: str) -> None:
    open(os.path.join(ROOT, rel), 'w', encoding='utf-8').write(src)


def splice_marker(path: str, begin: str, end: str, block: str, anchor: str, before: bool = True) -> None:
    """Idempotently place `block` between `begin`/`end` markers inside the file at `path` (relative to ROOT)."""
    src = read(path)
    inner = begin + '\n' + block + end
    if begin not in src or end not in src:
        assert src.count(anchor) == 1, f'{path}: anchor {anchor!r} not unique ({src.count(anchor)})'
        src = src.replace(anchor, (inner + '\n' + anchor) if before else (anchor + '\n' + inner + '\n'), 1)
    else:
        src, n = re.subn(r'\n*' + re.escape(begin) + r'.*?' + re.escape(end) + r'\n*', '\n' + inner.replace('\\', '\\\\') + '\n', src, count=1, flags=re.S)
        assert n == 1, f'{path}: markers present but block not replaced'
        # older runs left repeated END lines behind the block; collapse any run of them to one
        src = re.sub(r'(?:\n' + re.escape(end) + r'){2,}', lambda _m: '\n' + end, src)
    write(path, src)


def splice_inline(path: str, begin: str, end: str, block: str, anchor: str) -> None:
    """Marker pair on ONE line inside an expression (e.g. inside an object literal): `begin … end` replaced in place."""
    src = read(path)
    inner = begin + block + end
    if begin in src:
        src, n = re.subn(re.escape(begin) + r'.*?' + re.escape(end), lambda _m: inner, src, count=1, flags=re.S)
        assert n == 1
    else:
        assert src.count(anchor) == 1, f'{path}: anchor {anchor!r} not unique'
        src = src.replace(anchor, anchor + inner, 1)
    write(path, src)


# ---------------------------------------------------------------------------------------------- verification
def php_sources() -> str:
    chunks = []
    for dp, _, files in os.walk(os.path.join(ROOT, 'app')):
        for f in files:
            if f.endswith('.php'):
                chunks.append(open(os.path.join(dp, f), encoding='utf-8').read())
    return '\n'.join(chunks)


def portal_of(f: dict) -> str:
    """Which console serves a feature. Section-based: admin and reseller share page slugs (ai-copy, ai-translation ...)."""
    if f.get('scope'):
        return 'reseller' if f['scope'] == 'reseller' else 'admin'
    return 'reseller' if f.get('section') in ('AN', 'AO', 'AP', 'AQ') else 'admin'


def verify(records: list[dict], insights: list[tuple[str, str]]) -> None:
    php = php_sources()
    problems = []
    for f in S.FEATURES:
        for cls, meth in re.findall(r'([A-Z][A-Za-z]+)::([A-Za-z_]+)', f.get('evidence', '')):
            if not re.search(r'\bclass ' + cls + r'\b', php):
                problems.append(f'{f["id"]}: evidence class {cls} does not exist')
            elif meth not in ('__construct',) and not re.search(r'function ' + meth + r'\s*\(', php):
                problems.append(f'{f["id"]}: evidence method {cls}::{meth} does not exist')
    served = set(re.findall(r"'([a-z0-9_]+)'\s*=>\s*'(admin|reseller|both)'", php))
    served_keys = {k for k, _p in served}
    for portal, key in insights:
        if key not in served_keys:
            problems.append(f'insight {key} ({portal}) is not registered in InsightService')
        else:
            p = {p for k, p in served if k == key}
            if portal not in p and 'both' not in p:
                problems.append(f'insight {key} is registered for {sorted(p)} but the spec needs {portal}')
    catalog = read('app/Support/RecordCatalog.php')
    keys = re.findall(r"^\s*'([a-z0-9-]+)'\s*=>\s*\$(?:platform|reseller|shared)\(\[", catalog, re.M)
    for r in records:
        if keys.count(r['slug']) > 1:
            problems.append(f'record slug {r["slug"]} is defined twice in RecordCatalog')
    if problems:
        raise SystemExit('spec verification failed:\n  ' + '\n  '.join(problems))


def sync_reseller_sections_test(ctl_path: str) -> None:
    """tests/Feature/ResellerConsoleSectionsTest::SECTIONS must list exactly the controller's sections (one page per section)."""
    m = re.search(r'public const SECTIONS = \[\n(.*?)\n    \];', read(ctl_path), re.S)
    assert m, 'controller SECTIONS block not found'
    body = m.group(1)
    p = 'tests/Feature/ResellerConsoleSectionsTest.php'
    t = read(p)
    t2, n = re.subn(r'(private const SECTIONS = \[\n)(.*?)(\n    \];)', lambda mm: mm.group(1) + body + mm.group(3), t, count=1, flags=re.S)
    assert n == 1, 'test SECTIONS block not found'
    if t2 != t:
        write(p, t2)
    # the platform console's drawer (admin.blade.php) must list every extended admin page; the test pins that order
    adm = read('resources/views/admin.blade.php')
    mg = re.search(r'/\* EXTENDED FEATURES:BEGIN \*/(.*?)/\* EXTENDED FEATURES:END \*/', adm, re.S)
    assert mg, 'admin.blade.php: extended drawer groups not found'
    slugs = re.findall(r"'([a-z0-9-]+)' => \['", mg.group(1))
    assert slugs, 'admin.blade.php: no extended drawer entries parsed'
    rows, cur = [], []
    for slug in slugs:
        cur.append("'" + slug + "'")
        if len(cur) == 12:
            rows.append('            ' + ', '.join(cur)); cur = []
    if cur:
        rows.append('            ' + ', '.join(cur))
    block = '            // EXTENDED FEATURES:BEGIN\n' + ',\n'.join(rows) + ',\n            // EXTENDED FEATURES:END'
    t = read(p)
    t3, n = re.subn(r'            // EXTENDED FEATURES:BEGIN\n.*?            // EXTENDED FEATURES:END', lambda _m: block, t, count=1, flags=re.S)
    assert n == 1, 'test admin drawer block not found'
    if t3 != t:
        write(p, t3)


def main() -> None:
    records = record_sets()
    pf = page_features()
    rbw = records_by_page(records)
    abp = actions_by_page(pf, records)
    insights = sorted({(portal_of(f), f['insight']) for f in S.FEATURES if f.get('insight')})

    mig_dir = os.path.join(ROOT, 'database', 'migrations')
    with open(os.path.join(mig_dir, MIGRATION), 'w', encoding='utf-8') as fh:
        fh.write(migration_php(records))
    for f in os.listdir(mig_dir):
        if f.endswith('_extended_features_tables.php') and f != MIGRATION:
            os.remove(os.path.join(mig_dir, f))

    cat_path = 'app/Support/RecordCatalog.php'
    closing = '\n        ];\n    }\n\n    public static function find'
    src = read(cat_path)
    assert src.count(closing) == 1, 'RecordCatalog::all() closing not unique'
    if BEGIN_CAT in src:
        src, n = re.subn(r'\n*' + re.escape(BEGIN_CAT) + r'.*?' + re.escape(END_CAT) + r'\n*', '\n' + BEGIN_CAT + '\n' + catalog_php(records).replace('\\', '\\\\') + END_CAT + '\n', src, count=1, flags=re.S)
        assert n == 1
    else:
        idx = src.index(closing)
        src = src[:idx] + '\n' + BEGIN_CAT + '\n' + catalog_php(records) + END_CAT + '\n' + src[idx:]
    write(cat_path, src)

    adm = 'resources/views/admin.blade.php'
    splice_marker(adm, '        /* EXTENDED FEATURES:BEGIN */', '        /* EXTENDED FEATURES:END */', drawer_php(), '    ];\n    $adminSections = [];')
    splice_marker(adm, '<!-- EXTENDED FEATURES:BEGIN -->', '<!-- EXTENDED FEATURES:END -->', panels_html(pf, rbw, abp), '</main>')
    splice_marker(adm, '/*EXT:F-BEGIN*/', '/*EXT:F-END*/', section_text_js(), 'const SECTION_TEXT={', before=False)
    admin_src = read(adm)
    if '/assets/console-ext.js' not in admin_src:
        assert admin_src.count('<script src="/assets/console-ops.js" defer></script>') == 1
        admin_src = admin_src.replace('<script src="/assets/console-ops.js" defer></script>', '<script src="/assets/console-ext.js" defer></script>\n<script src="/assets/console-ops.js" defer></script>')
        write(adm, admin_src)
    ops = 'public_html/assets/console-ops.js'
    splice_marker(ops, '  /* EXTENDED FEATURES:BEGIN */', '  /* EXTENDED FEATURES:END */', '  ' + ops_js(), 'const OPS_LOADERS={', before=False)

    dash = 'resources/views/dashboard.blade.php'
    splice_marker(dash, '<!-- EXT:F-BEGIN -->', '<!-- EXT:F-END -->', reseller_nav_html(), '<span class="drawer-foot-note">')
    splice_marker(dash, '/*EXT:F-BEGIN*/', '/*EXT:F-END*/', reseller_css(), '</style>')
    splice_marker(dash, '<!-- EXT:F-PANELS:BEGIN -->', '<!-- EXT:F-PANELS:END -->', reseller_panels_html(pf, rbw, abp), '</main>')
    dsrc = read(dash)
    dsrc, n = re.subn(r'(\d+) pages · tap a section to open it', f'{len(S.RESELLER_PAGES) + 33} pages · tap a section to open it', dsrc)
    assert n == 1, 'drawer foot note not found'
    if '/assets/console-ext.js' not in dsrc:
        assert dsrc.count('<script src="/assets/console-reseller.js" defer></script>') == 1
        dsrc = dsrc.replace('<script src="/assets/console-reseller.js" defer></script>', '<script src="/assets/console-ext.js" defer></script>\n<script src="/assets/console-reseller.js" defer></script>')
    write(dash, dsrc)
    splice_inline('public_html/assets/console-reseller.js', '/*EXT:F-BEGIN*/', '/*EXT:F-END*/', reseller_loaders_js(), 'const LOADERS = {')

    ctl = 'app/Http/Controllers/ResellerConsoleController.php'
    splice_marker(ctl, '        // EXTENDED FEATURES:BEGIN', '        // EXTENDED FEATURES:END', sections_php().replace('        // EXTENDED FEATURES:BEGIN\n', '').replace('        // EXTENDED FEATURES:END\n', ''), '    ];\n\n    public function show')

    splice_marker('routes/api.php', '// EXTENDED FEATURES:BEGIN', '// EXTENDED FEATURES:END', route_block(), "Route::post('/webhooks/snapcashpay'")

    oa = read('docs/openapi.yaml')
    pub = public_routes_for_openapi()
    ins_paths = [('/api/admin/insights/{key}', 'Console insight (admin) — live numbers behind an admin page'), ('/api/reseller/insights/{key}', 'Console insight (reseller) — live numbers behind a reseller page')]
    webauthn = [('POST', '/api/auth/webauthn/options', 'WebAuthn assertion options for an open 2FA challenge', False), ('POST', '/api/auth/webauthn/verify', 'Verify a WebAuthn assertion (completes the admin challenge)', False),
                ('POST', '/api/admin/auth/webauthn/options', 'WebAuthn registration options (admin, opt-in)'), ('POST', '/api/admin/auth/webauthn/register', 'Register a WebAuthn credential (admin, opt-in)')]
    pages = [('GET', '/trust-center', 'Public trust centre (HTML)', False), ('GET', '/privacy-center', 'Public privacy centre (HTML)', False), ('GET', '/privacy/request', 'Data-subject request form (HTML)', False),
             ('GET', '/.well-known/security.txt', 'security.txt (RFC 9116)', False), ('GET', '/admin-manifest.webmanifest', 'Admin console PWA manifest', False), ('GET', '/investor/{token}', 'Investor / partner view (HTML)', False)]
    block = openapi_block(pub + [('GET', p, s) for p, s in ins_paths] + webauthn + pages + [('GET', '/api/admin/ext/{action}', 'Admin extension action (GET: download or open)'), ('POST', '/api/admin/ext/{action}', 'Admin extension action'), ('GET', '/api/reseller/ext/{action}', 'Reseller extension action (GET: download or open)'), ('POST', '/api/reseller/ext/{action}', 'Reseller extension action')])
    if '  # EXTENDED FEATURES:BEGIN' in oa:
        oa, n = re.subn(r'  # EXTENDED FEATURES:BEGIN.*?  # EXTENDED FEATURES:END\n', lambda _m: block, oa, count=1, flags=re.S)
        assert n == 1
    else:
        oa = oa.rstrip('\n') + '\n' + block
    write('docs/openapi.yaml', oa)

    update_matrix(rbw)
    write('tests/Feature/ExtendedFeaturesTest.php', test_php(records, insights, pf))
    sync_reseller_sections_test(ctl)

    verify(records, insights)
    print(f'wrote {MIGRATION} ({len(records)} tables, {len(ALTERS)} altered), {len(records)} catalog resources, {len(S.ADMIN_PAGES)} admin pages, '
          f'{len(S.RESELLER_PAGES)} reseller pages, {len(S.ACTIONS)} actions, {len(insights)} insight keys, {len(S.FEATURES)} matrix items, test')


if __name__ == '__main__':
    main()
