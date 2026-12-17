#!/usr/bin/env python3
"""Feature + console audit: every tracked feature, every console section and every API call must resolve to real code.

Reads only the repository (no PHP runtime, no database), so it runs anywhere CI runs:

  A. docs/feature-matrix.json — every evidence token names a file that exists (class, view, asset, test, route file).
  B. Consoles — reseller (resources/views/dashboard.blade.php) and admin (resources/views/admin.blade.php):
     B1 drawer links == controller sections (reseller) / drawer groups (admin) == panels present in the view;
     B2 every section has a loader (console-reseller.js LOADERS, console-ops.js OPS_LOADERS, the base
        monitoringLoader cases, the boot list, or an inline script that fills one of the panel's hosts);
     B3 every load target in a panel (id="…Host|List|Table|…" / data-crud / data-ext-insight / data-ext-widget) is
        referenced by some script — a host nobody fills is a tab that stays empty;
     B4 every data-crud resource exists in RecordCatalog (and is reseller-usable inside reseller pages);
     B5 every insight key exists in InsightService::REGISTRY for the console that renders it;
     B6 every widget/action endpoint exists in routes/api.php.
  C. API references — every static path passed to api()/call()/fetch() in the console and portal scripts resolves to a
     route in routes/api.php (prefix /api, nested prefixes admin/reseller honoured).
  D. Assets — every <script src> / <link rel=stylesheet> in the console and portal views exists in public_html.

Exit status 1 when anything is missing, so CI fails on a dangling reference. `--json` prints machine-readable output.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from collections import defaultdict

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

def read(*parts: str) -> str:
    with open(os.path.join(ROOT, *parts), encoding='utf-8') as fh:
        return fh.read()

def exists(*parts: str) -> bool:
    return os.path.isfile(os.path.join(ROOT, *parts))

VIEW_RESELLER = ('resources', 'views', 'dashboard.blade.php')
VIEW_ADMIN = ('resources', 'views', 'admin.blade.php')
CONSOLE_SCRIPTS = [
    ('public_html', 'assets', 'console-crud.js'),
    ('public_html', 'assets', 'console-ext.js'),
    ('public_html', 'assets', 'console-ops.js'),
    ('public_html', 'assets', 'console-reseller.js'),
    ('public_html', 'assets', 'console-core.js'),
    ('public_html', 'assets', 'portal', 'hotspot.js'),
    ('public_html', 'assets', 'hotspot-ext.js'),
    ('public_html', 'assets', 'portal', 'hotspot-templates.js'),
]
API_BASE = {
    'public_html/assets/console-ops.js': '/api/admin',
    'public_html/assets/console-reseller.js': '/api/reseller',
    'public_html/assets/console-core.js': '/api/reseller',
    'resources/views/admin.blade.php': '/api/admin',
    'resources/views/dashboard.blade.php': '/api/reseller',
}
LOAD_TARGET = re.compile(r'(Host|List|Table|Grid|Body|Rows|Summary|Cards|Metrics|Output|Wrap|Box|Panel|Chart|Charts|Stats|Tile|Tiles|Feed|Board|Desk|Queue|Stream|Chart)$')


# ---------------------------------------------------------------------------------------------- repository indexes
def index_stems() -> dict[str, list[str]]:
    """file stem (without extension) -> paths, for every source/asset/test file in the repository."""
    stems: dict[str, list[str]] = defaultdict(list)
    for base in ('app', 'resources', 'public_html', 'routes', 'tests', 'database', 'scripts', 'config', 'docs', 'bootstrap', '.github'):
        for dp, dns, files in os.walk(os.path.join(ROOT, base)):
            dns[:] = [d for d in dns if d not in ('node_modules', '__pycache__', 'vendor')]
            for f in files:
                rel = os.path.relpath(os.path.join(dp, f), ROOT)
                stem = f.rsplit('.', 1)[0] if '.' in f else f
                stems[stem].append(rel)
                stems[f].append(rel)
    return stems


def index_routes() -> list[tuple[str, re.Pattern]]:
    """(full path, regex) for every route in routes/api.php (nested prefix() groups honoured)."""
    src = read('routes', 'api.php')
    routes: list[tuple[str, re.Pattern]] = []
    stack: list[str] = []
    pending_prefix: list[str] = []
    for raw in src.split('\n'):
        line = raw.split('//', 1)[0]
        for m in re.finditer(r"->prefix\('([^']*)'\)", line):
            pending_prefix.append(m.group(1))
        for m in re.finditer(r"(?:\bRoute::|^(?!//).*->)(get|post|put|patch|delete)\(\s*'([^']*)'", line):
            path = m.group(2)
            full = re.sub(r'/{2,}', '/', '/api/' + '/'.join(stack) + '/' + path)
            num = bool(re.search(r"whereNumber\(", line))
            wheres = dict(re.findall(r"->where\('(\w+)',\s*'([^']*)'\)", line))
            def sub(mm):
                name = mm.group(1)
                if name in wheres:
                    return wheres[name]
                return r'\d+' if name == 'id' and num else r'[^/]+'
            pattern = re.sub(r'\{(\w+)\}', sub, full)
            routes.append((full, re.compile('^' + pattern + '$')))
        # group openings/closings (brace depth tracked outside of strings, crudely)
        opens = len(re.findall(r'->group\(\s*function', line))
        if opens:
            stack.append(''.join(pending_prefix))
            pending_prefix = []
        if re.search(r'^\s*\}\);', raw) and stack:
            stack.pop()
    return routes


def index_record_catalog() -> dict[str, set[str]]:
    """resource slug -> {'platform'|'reseller', 'reseller_ok'} for RecordCatalog::all()."""
    src = read('app', 'Support', 'RecordCatalog.php')
    body = src.split('return [', 1)[1]
    entries = re.split(r"\n\s{12}'([a-z0-9-]+)' => \$(platform|reseller)\(", body)
    out: dict[str, set[str]] = {}
    # entries: [pre, slug, scope, text, slug, scope, text, ...]
    for i in range(1, len(entries) - 2, 3):
        slug, scope, text = entries[i], entries[i + 1], entries[i + 2]
        flags = set()
        flags.add(scope)
        if scope == 'reseller' or any(k in text for k in ("'nullable_reseller' => true", "'radius_scope' => true", "'user_owned' => true")):
            flags.add('reseller_ok')
        out[slug] = flags
    return out


def index_insights() -> dict[str, str]:
    src = read('app', 'Services', 'Extension', 'InsightService.php')
    body = src.split('REGISTRY = [', 1)[1].split('];', 1)[0]
    return dict(re.findall(r"'([a-z0-9_]+)' => '([a-z]+)'", body))


def index_corpus() -> str:
    """Every PHP/JS/Blade/config/migration source concatenated, for identifier lookups."""
    chunks: list[str] = []
    for base in ('app', 'database', 'routes', 'config', 'resources', 'public_html', 'tests'):
        for dp, dns, files in os.walk(os.path.join(ROOT, base)):
            dns[:] = [d for d in dns if d not in ('node_modules', '__pycache__', 'vendor')]
            for f in files:
                if f.endswith(('.php', '.js', '.css', '.blade.php')):
                    try:
                        chunks.append(open(os.path.join(dp, f), encoding='utf-8', errors='ignore').read())
                    except OSError:
                        pass
    return '\n'.join(chunks)


def index_repo_files() -> set[str]:
    files = set()
    for base in ('app', 'resources', 'public_html', 'routes', 'tests', 'database', 'scripts', 'config', 'docs', 'bootstrap', '.github'):
        for dp, dns, names in os.walk(os.path.join(ROOT, base)):
            dns[:] = [d for d in dns if d not in ('node_modules', '__pycache__', 'vendor')]
            for n in names:
                files.add(os.path.relpath(os.path.join(dp, n), ROOT).replace(os.sep, '/'))
    return files


# ---------------------------------------------------------------------------------------------- view parsing
def inline_scripts(view: str) -> str:
    return '\n'.join(re.findall(r'<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>', view, re.S))


def panels_by_section(view: str) -> dict[str, str]:
    """section slug -> concatenated markup of every element carrying data-panel-section~="slug" (up to the next panel)."""
    out: dict[str, list[str]] = defaultdict(list)
    ms = list(re.finditer(r'data-panel-section="([^"]*)"', view))
    for i, m in enumerate(ms):
        start = view.rfind('<', 0, m.start())          # the tag that carries the attribute belongs to this section
        end = view.rfind('<', 0, ms[i + 1].start()) if i + 1 < len(ms) else len(view)
        chunk = view[max(start, 0):end]
        for sec in m.group(1).split():
            out[sec].append(chunk)
    return {k: '\n'.join(v) for k, v in out.items()}


def loader_keys(js: str, name: str) -> set[str]:
    i = js.find(f'const {name} = {{')
    if i < 0:
        i = js.find(f'const {name}={{')
    if i < 0:
        return set()
    j = js.find('};', i)
    body = re.sub(r'/\*.*?\*/', '', js[i:j], flags=re.S)
    body = re.sub(r'(?m)^\s*//.*$', '', body)
    return set(re.findall(r"(?:^|[,{])\s*'?([a-z0-9-]+)'?:", body))


def reseller_sections() -> list[str]:
    src = read('app', 'Http', 'Controllers', 'ResellerConsoleController.php')
    body = src.split('public const SECTIONS = [', 1)[1].split('];', 1)[0]
    return re.findall(r"'([a-z0-9-]+)' => '", body)


def admin_drawer_sections(view: str) -> list[str]:
    grp = view.split('$drawerGroups = [', 1)[1].split('\n    ];', 1)[0]
    out: list[str] = []
    for slug in re.findall(r"'([a-z0-9-]+)' => \['[^']*', '[^']*'\]", grp):
        if slug not in out:
            out.append(slug)
    return out


def js_token_referenced(token: str, haystack: str) -> bool:
    return re.search(r"['\"]#?" + re.escape(token) + r"['\"]", haystack) is not None


# ---------------------------------------------------------------------------------------------- checks
EXTERNAL_NAMES = {'NDEFReader', 'IndexedDB', 'Cloudflare', 'Web', 'SnapCashPayClient', 'speechSynthesis', 'localStorage', 'sessionStorage', 'WebAuthn', 'FreeRADIUS', 'MikroTik', 'RouterOS', 'Paystack', 'PayHero', 'IntaSend', 'KopoKopo', 'Daraja', 'M-Pesa', 'Airtel', 'Telkom'}
CODE_TOKEN = re.compile(r"[A-Za-z_][A-Za-z0-9_-]*(?:::[A-Za-z_][A-Za-z0-9_]*)?(?:\([^)]*\))?|[A-Za-z0-9_./-]+\.(?:php|js|css|md|yaml|yml|json|svg|yml)")


def check_matrix(stems: dict[str, list[str]], corpus: str, insights_keys: set[str], env_corpus: str = '') -> list[str]:
    """Every code-like token in an item's evidence must resolve: `Class::method` → class file + method, `Class` →
    class file, `path/file.ext` → file, `snake_or_camel` identifier → appears somewhere in the code corpus."""
    problems: list[str] = []
    data = json.loads(read('docs', 'feature-matrix.json'))
    total = 0
    unverified: list[str] = []
    for sec in data['sections']:
        for item in sec.get('items', []):
            total += 1
            evidence = str(item.get('evidence', '')).strip()
            if not evidence:
                problems.append(f"[matrix {item['id']}] no evidence recorded")
                continue
            resolved = 0
            strong = 0
            missing: list[str] = []
            weak_missing: list[str] = []
            for tok in CODE_TOKEN.findall(evidence):
                tok = tok.strip()
                if tok.startswith('/') or re.fullmatch(r'[A-Z]{2,}', tok) or len(tok) < 4 or tok.lstrip('./').split('/')[0] in ('api', 'admin', 'reseller', 'portal', 'v6', 'v7'):
                    continue
                tok = tok.split('(')[0]
                if tok.endswith('.blade'):
                    tok += '.php'
                if re.search(r'\.(php|js|css|md|yaml|yml|json|svg)$', tok):
                    strong += 1
                    name = tok.split('/')[-1]
                    if name.endswith('.blade.php'):
                        name = name[:-10]
                    stem = name.rsplit('.', 1)[0]
                    if stem in stems:
                        resolved += 1
                        continue
                    missing.append(tok)
                    continue
                if '::' in tok:
                    cls, member = tok.split('::', 1)
                    strong += 1
                    if cls == 'InsightService' and re.sub(r'([a-z0-9])([A-Z])', r'\1_\2', member).lower() in insights_keys:
                        # InsightService::get() dispatches REGISTRY keys to AdminInsights/ResellerInsights::<camel>
                        camel = re.sub(r'_(.)', lambda mm: mm.group(1).upper(), re.sub(r'([a-z0-9])([A-Z])', r'\1_\2', member).lower())
                        if any(re.search(r'\bfunction\s+' + re.escape(camel) + r'\b', read('app', 'Services', 'Extension', c + '.php')) for c in ('AdminInsights', 'ResellerInsights')):
                            resolved += 1
                            continue
                    if cls in stems and any(re.search(r'\b(?:function|const)\s+' + re.escape(member) + r'\b', read(*p.split('/'))) for p in stems[cls] if p.endswith('.php')):
                        resolved += 1
                        continue
                    missing.append(tok)
                    continue
                if tok[0].isupper():
                    if tok in EXTERNAL_NAMES:
                        continue
                    strong += 1
                    if tok in stems or tok in corpus or re.fullmatch(r'[A-Z][A-Z0-9_]{3,}', tok) and tok in env_corpus:
                        resolved += 1
                        continue
                    missing.append(tok)
                    continue
                # snake_case / camelCase identifiers (columns, events, settings, helpers) and hyphenated asset names
                if '_' in tok or re.search(r'[a-z][A-Z]', tok) or '-' in tok:
                    if tok in corpus:
                        resolved += 1
                    else:
                        weak_missing.append(tok)
            if missing and resolved == 0 and not weak_missing:
                problems.append(f"[matrix {item['id']}] nothing in the evidence resolves to code: {', '.join(missing[:6])}")
            elif missing:
                problems.append(f"[matrix {item['id']}] unresolved evidence tokens: {', '.join(missing[:6])} (from “{evidence[:90]}…”)")
            elif strong == 0 and resolved == 0 and weak_missing:
                problems.append(f"[matrix {item['id']}] no evidence token resolves to code: {', '.join(weak_missing[:6])}")
            if resolved == 0 and not missing and not weak_missing:
                unverified.append(item['id'])
    print(f"A. feature matrix: {total} items checked ({len(unverified)} with prose-only evidence)")
    return problems


def check_console(label: str, view_path: tuple[str, ...], sections: list[str], drawers: list[str],
                  loaders: set[str], base_cases: set[str], boot: set[str], crud: dict[str, set[str]],
                  insights: dict[str, str], audience: str, all_js: dict[str, str], routes: list[tuple[str, re.Pattern]]) -> list[str]:
    view = read(*view_path)
    rel_view = '/'.join(view_path)
    inline = inline_scripts(view)
    panels = panels_by_section(view)
    problems: list[str] = []
    for slug in sections:
        if slug not in panels:
            problems.append(f"[{label} {slug}] no panel with data-panel-section=\"{slug}\" in {rel_view}")
    for slug in drawers:
        if slug not in sections:
            problems.append(f"[{label} {slug}] drawer link points at a section the controller does not serve")
    for slug, markup in panels.items():
        if slug not in sections:
            problems.append(f"[{label} {slug}] panel exists but no drawer entry/section")
    # loaders
    for slug in sections:
        if slug in loaders or slug in base_cases or slug in boot:
            continue
        hosts = set(re.findall(r'id="([A-Za-z0-9_-]+)"', panels.get(slug, '')))
        covered = any(js_token_referenced(h, inline) for h in hosts)
        if not covered:
            problems.append(f"[{label} {slug}] no loader: not in LOADERS/OPS_LOADERS, not a base/boot section, and no inline script fills any of its hosts")
    # load targets referenced by some script
    js_all = '\n'.join(all_js.values()) + '\n' + inline
    for slug, markup in panels.items():
        ids = set()
        for tag, attrs in re.findall(r'<([a-zA-Z][a-zA-Z0-9]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>', markup):
            if tag in ('input', 'select', 'textarea', 'button', 'a', 'label', 'option', 'img', 'script', 'style', 'link', 'meta', 'details', 'summary', 'fieldset', 'template'):
                continue
            if 'data-panel-section=' in attrs:      # the panel root itself
                continue
            ids.update(re.findall(r'\bid="([A-Za-z0-9_-]+)"', attrs))
        for el_id in sorted(ids):
            if LOAD_TARGET.search(el_id) and not js_token_referenced(el_id, js_all):
                problems.append(f"[{label} {slug}] load target #{el_id} is never filled by any script (empty tab)")
        for res in re.findall(r'data-crud="([^"]+)"', markup):
            if res not in crud:
                problems.append(f"[{label} {slug}] data-crud=\"{res}\" is not in RecordCatalog")
            elif audience == 'reseller' and 'reseller_ok' not in crud[res]:
                problems.append(f"[{label} {slug}] data-crud=\"{res}\" is platform-only in RecordCatalog (reseller page could never load it)")
        for key in re.findall(r'data-ext-insight="([^"]+)"', markup):
            scope = insights.get(key)
            if scope is None:
                problems.append(f"[{label} {slug}] insight key “{key}” is not in InsightService::REGISTRY")
            elif scope not in (audience, 'both'):
                problems.append(f"[{label} {slug}] insight key “{key}” is registered for {scope}, not {audience}")
        for ep in re.findall(r'data-endpoint="([^"]+)"', markup):
            if not route_matches(ep, routes):
                problems.append(f"[{label} {slug}] widget/action endpoint {ep} has no route")
    print(f"B. {label} console: {len(sections)} sections, {len(panels)} panels, {len(loaders)} loaders")
    return problems


def route_matches(path: str, routes: list[tuple[str, re.Pattern]]) -> bool:
    if path.startswith('/isp/'):
        path = path[4:]
    return any(rx.match(path) for _, rx in routes)


def check_api_refs(routes: list[tuple[str, re.Pattern]]) -> list[str]:
    problems: list[str] = []
    checked = 0
    for rel, src in list({k: read(*k.split('/')) for k in API_BASE}.items()):
        base = API_BASE[rel]
        for m in re.finditer(r"\b(?:api|call|fetch|downloadWithToken)\(\s*(['\"`])([^'\"`]+)\1(\s*\+)?", src):
            literal, concat = m.group(2), m.group(3)
            if concat or '{' in literal or literal.startswith(('http', '#', 'data:', '/assets', 'blob:')):
                continue
            if not literal.startswith('/'):
                if not re.match(r'^[a-z]', literal):
                    continue
                literal = base + '/' + literal.lstrip('/')
            if literal.startswith('/isp/api/'):
                literal = literal[4:]
            if not literal.startswith('/api/') or literal in ('/api/admin', '/api/reseller'):
                continue
            checked += 1
            path = literal.split('?')[0]
            if not route_matches(path, routes):
                problems.append(f"[api {rel}] {m.group(2)} → {path} has no route in routes/api.php")
    print(f"C. api references: {checked} static paths checked")
    return problems


def check_assets(views: list[tuple[str, ...]]) -> list[str]:
    problems: list[str] = []
    for vp in views:
        view = read(*vp)
        for ref in re.findall(r'(?:src|href)="(/assets/[^"?]+)', view) + re.findall(r"url\(['\"]?(/assets/[^)'\"]+)", view):
            if not exists('public_html', ref.lstrip('/')):
                problems.append(f"[asset {'/'.join(vp)}] {ref} does not exist in public_html")
    return problems


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--json', action='store_true')
    args = ap.parse_args()

    stems = index_stems()
    routes = index_routes()
    crud = index_record_catalog()
    insights = index_insights()
    all_js = {'/'.join(p): read(*p) for p in CONSOLE_SCRIPTS}

    reseller_view = read(*VIEW_RESELLER)
    admin_view = read(*VIEW_ADMIN)
    reseller_drawers = sorted(set(re.findall(r'href="/(?:isp/)?reseller/([a-z0-9-]+)"', reseller_view)) | {'dashboard'})
    reseller_sections_list = sorted(set(reseller_sections()) | set(reseller_drawers))
    reseller_boot = set(re.findall(r'load(\w+)\(\)', re.search(r'bootstrapWorkspace\(\)\{.*?loadTeam\(\)', reseller_view, re.S).group(0).replace('load()', 'loadOverview()'))) if re.search(r'bootstrapWorkspace\(\)\{.*?loadTeam\(\)', reseller_view, re.S) else set()
    # bootstrapWorkspace() calls load() for the base pages and a few named loaders; map those to their sections.
    reseller_boot_sections = {'dashboard', 'customers', 'packages', 'routers', 'themes', 'gateways', 'billing', 'reports', 'sms', 'team', 'tickets'}

    admin_sections = admin_drawer_sections(admin_view)
    admin_ops = loader_keys(all_js['public_html/assets/console-ops.js'], 'OPS_LOADERS')
    base = re.search(r'function monitoringLoader\(sec\)\{switch\(sec\)\{(.*?)\}return null\}', admin_view, re.S)
    base_cases = set(re.findall(r"case '([a-z0-9-]+)'", base.group(1))) if base else set()
    boot_list = re.search(r'\[load,([^\]]*)\]\.forEach', admin_view)
    boot = {b.strip() for b in boot_list.group(1).split(',')} if boot_list else set()
    boot_sections = {'overview', 'resellers', 'plans', 'payments', 'messaging', 'operations', 'settings', 'sandbox', 'pruning'}

    problems: list[str] = []
    env_corpus = read('.env.example') if exists('.env.example') else ''
    problems += check_matrix(stems, index_corpus(), set(insights), env_corpus)
    problems += check_console('reseller', VIEW_RESELLER, reseller_sections_list, reseller_drawers,
                              loader_keys(all_js['public_html/assets/console-reseller.js'], 'LOADERS'), set(), reseller_boot_sections,
                              crud, insights, 'reseller', all_js, routes)
    problems += check_console('admin', VIEW_ADMIN, admin_sections, admin_sections, admin_ops, base_cases, boot_sections,
                              crud, insights, 'admin', all_js, routes)
    problems += check_api_refs(routes)
    problems += check_assets([VIEW_RESELLER, VIEW_ADMIN, ('resources', 'views', 'hotspot', 'portal.blade.php')])

    if args.json:
        print(json.dumps({'problems': problems}, indent=1))
    else:
        for p in problems:
            print('  ✗ ' + p)
        print(f"\n{len(problems)} problem(s)")
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main())
