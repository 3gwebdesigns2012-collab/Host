#!/usr/bin/env python3
"""Integration audit for the MASTER feature set.

Cross-checks that every menu section has a page, every page has a loader, every loader calls a route that exists
(with the HTTP method it uses), every record slug used by a console exists in RecordCatalog for that portal, and that
the evidence recorded in docs/feature-matrix.json points at real classes/methods.

Usage: python3 scripts/check_feature_integration.py   (exit 1 when a problem is found)
"""
import json
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def read(rel):
    return open(os.path.join(ROOT, rel), encoding='utf-8').read()


def norm(path):
    return re.sub(r'\{[^}]+\}', '{x}', path)


def inline_scripts(rel):
    return '\n'.join(re.findall(r'<script nonce="[^"]*">(.*?)</script>', read(rel), re.S))


# ----------------------------------------------------------------------------- route table
def route_table():
    routes = read('routes/api.php')
    table, stack = {}, []

    def strip_strings(line):
        out, in_str, i = [], False, 0
        while i < len(line):
            c = line[i]
            if in_str:
                if c == '\\':
                    i += 2
                    continue
                if c == "'":
                    in_str = False
            else:
                if c == "'":
                    in_str = True
                elif line.startswith('//', i):
                    break
                else:
                    out.append(c)
            i += 1
        return ''.join(out)

    for line in routes.split('\n'):
        m = re.search(r"prefix\('([a-z/-]+)'\)", line)
        if m:
            stack.append(m.group(1))
        for meth, path in re.findall(r"(?:Route::|->)(get|post|put|patch|delete)\('([^']+)'", line):
            key = norm(('/' + '/'.join(stack) + path) if stack else path)
            table.setdefault(key, set()).add(meth.upper())
        code = strip_strings(line)
        if code.count('}') > code.count('{'):
            for _ in range(code.count('}') - code.count('{')):
                if stack:
                    stack.pop()
    return table


def method_after(src, pos):
    tail = src[pos:pos + 320]
    mm = re.search(r"method:\s*'(\w+)'", tail)
    nested = min([x for x in (tail.find('api('), tail.find('call(')) if x != -1] or [-1])
    if mm and (nested == -1 or mm.start() < nested):
        return mm.group(1).upper()
    return 'GET'


def main():
    problems = []
    table = route_table()

    def route_exists(path, method, where):
        p = path.split('?')[0]
        if p.startswith('/isp/'):
            p = p[4:]
        if p.startswith('/api/'):
            p = p[4:]
        key = norm(p)
        if key not in table:
            problems.append(f'{where}: no route {method} {key}')
            return
        if method not in table[key]:
            problems.append(f'{where}: route {key} lacks {method} (has {sorted(table[key])})')

    # 1) console / portal JavaScript -> routes
    checks = [
        ('/api/admin', 'public_html/assets/console-ops.js', r'api\(', False),
        ('/api/admin', 'resources/views/admin.blade.php', r'api\(', True),
        ('/api/reseller', 'public_html/assets/console-reseller.js', r'api\(', False),
        ('', 'resources/views/dashboard.blade.php', r'api\(', True),
        ('', 'public_html/assets/portal/hotspot.js', r'call\(', False),
        ('', 'resources/views/client-dashboard.blade.php', r'call\(', True),
        ('', 'resources/views/client-billing.blade.php', r'call\(', True),
        ('', 'resources/views/hotspot/partials/extras.blade.php', r'call\(', True),
    ]
    for base, rel, fn, inline in checks:
        src = inline_scripts(rel) if inline else read(rel)
        for m in re.finditer(fn + r"\s*(?:'([^'\n]*)'|`([^`]*)`)", src):
            path = m.group(1) or m.group(2)
            if not path or '$' in path or path.startswith('/records/') or path in ('/api/admin', '/api/reseller'):
                continue
            use_base = '' if path.startswith(('/api/', '/isp/api/')) else base
            path = path.replace("/'+slug+'/", '/demo/').replace("'+slug+'", 'demo').replace("/'+encodeURIComponent(slug)+'/", '/demo/')
            if path.endswith('/'):
                continue  # completed at runtime
            route_exists(use_base + path, method_after(src, m.end()), f'{os.path.basename(rel)} {path}')

    # 2) record slugs used by consoles exist for that portal
    cat = read('app/Support/RecordCatalog.php')
    entries = list(re.finditer(r"^\s*'([a-z0-9-]+)'\s*=>\s*\$(platform|reseller|shared)\(\[", cat, re.M))
    blocks = {}
    for k, m in enumerate(entries):
        end = entries[k + 1].start() if k + 1 < len(entries) else len(cat)
        blocks[m.group(1)] = (m.group(2), cat[m.start():end])

    def reseller_allowed(slug):
        kind, body = blocks.get(slug, ('', ''))
        return kind in ('reseller', 'shared') or any(k in body for k in ("'nullable_reseller'", "'radius_scope'", "'user_owned'", "'scope' => 'reseller'"))

    for rel, where in [('resources/views/admin.blade.php', 'admin'), ('resources/views/dashboard.blade.php', 'reseller')]:
        for u in sorted(set(re.findall(r'data-crud="([a-z0-9-]+)"', read(rel)))):
            if u not in blocks:
                problems.append(f'{where} data-crud "{u}" is not in RecordCatalog')
            elif where == 'reseller' and not reseller_allowed(u):
                problems.append(f'reseller data-crud "{u}" is a platform-only resource')
    for rel, where in [('public_html/assets/console-ops.js', 'admin-ops'), ('public_html/assets/console-reseller.js', 'reseller-ops')]:
        for u in sorted(set(re.findall(r"/records/([a-z0-9-]+)", read(rel)))):
            if u not in blocks:
                problems.append(f'{where} /records/{u} is not in RecordCatalog')
            elif where == 'reseller-ops' and not reseller_allowed(u):
                problems.append(f'{where} /records/{u} is a platform-only resource')

    # 3) reseller console: SECTIONS == nav links; every section has a panel and a loader
    ctrl = read('app/Http/Controllers/ResellerConsoleController.php')
    block = ctrl[ctrl.find('SECTIONS'):]
    sections = re.findall(r"'([a-z0-9-]+)'\s*=>\s*'", block[:block.find('];')])
    dash = read('resources/views/dashboard.blade.php')
    nav = re.findall(r'<a href="/(?:isp/)?reseller/([a-z0-9-]+)"', dash)
    panels = {}
    for slugs, body in re.findall(r'data-panel-section="([^"]+)"[^>]*>(.*?)</(?:article|section|div)>', dash, re.S):
        for s in slugs.split():
            panels.setdefault(s, []).append(body)
    if set(sections) != set(nav):
        problems.append(f'reseller SECTIONS != nav: {sorted(set(sections) ^ set(nav))}')
    js = read('public_html/assets/console-reseller.js')
    binders = set()
    for obj in re.findall(r"const (?:BINDERS|LOADERS) = \{([^}]*)\}", js):
        binders.update(re.findall(r"(?:^|,)\s*'?([a-z0-9-]+)'?\s*:", obj))
    legacy_inline = {'customers', 'packages', 'routers', 'themes', 'gateways', 'billing', 'reports', 'sms', 'team', 'tickets'}
    for s in sections:
        bodies = panels.get(s, [])
        if not bodies:
            problems.append(f'reseller section "{s}" has no panel')
            continue
        wired = any(k in b for b in bodies for k in ('data-crud=', 'data-reseller-op=', 'data-op=', 'data-rs='))
        if s not in binders and not wired and s not in legacy_inline:
            problems.append(f'reseller section "{s}" has no binder in console-reseller.js and no data-crud/data-op panel')

    # 4) admin console: drawer == panels; every section has a loader or record panel
    adm = read('resources/views/admin.blade.php')
    drawer = sorted(set(re.findall(r"'([a-z0-9-]+)' => \['[^']+', '[^']+'\]", adm)))
    apanels = {}
    for slugs, body in re.findall(r'data-panel-section="([^"]+)"[^>]*>(.*?)</section>', adm, re.S):
        for s in slugs.split():
            apanels.setdefault(s, []).append(body)
    ops = read('public_html/assets/console-ops.js')
    ops_inline = inline_scripts('resources/views/admin.blade.php')
    loaders = set(re.findall(r"'?([a-z0-9-]+)'?\s*:\s*load[A-Za-z]+\b", ops)) | set(re.findall(r"'?([a-z0-9-]+)'?\s*:\s*load[A-Za-z]+\b", ops_inline))
    legacy_admin = {'overview', 'resellers', 'plans', 'payments', 'settings', 'operations', 'messaging',
                   'monitoring', 'routers', 'audit', 'jobs', 'webhooks', 'storage'}
    for d in drawer:
        if d not in apanels:
            problems.append(f'admin section "{d}" has no panel')
            continue
        if d in loaders or d in legacy_admin or any('data-crud=' in b for b in apanels[d]):
            continue
        problems.append(f'admin section "{d}" has no loader in console-ops.js and no data-crud panel')

    # 5) feature-matrix evidence points at real code
    matrix = json.load(open(os.path.join(ROOT, 'docs', 'feature-matrix.json'), encoding='utf-8'))
    php = ''
    for dp, _, files in os.walk(os.path.join(ROOT, 'app')):
        for f in files:
            if f.endswith('.php'):
                php += open(os.path.join(dp, f), encoding='utf-8').read() + '\n'
    for sec in matrix['sections']:
        if not sec['id'].startswith('M'):
            continue
        for item in sec['items']:
            for cls, meth in re.findall(r'([A-Z][A-Za-z]+)::([A-Za-z_]+)', item['evidence']):
                if not re.search(r'\bclass ' + cls + r'\b', php):
                    problems.append(f'{item["id"]}: evidence class {cls} does not exist')
                elif not re.search(r'function ' + meth + r'\s*\(', php):
                    problems.append(f'{item["id"]}: evidence method {cls}::{meth} does not exist')

    # 6) PHP: a static closure cannot use $this (runtime "Using $this when not in object context")
    for dp, _, files in os.walk(os.path.join(ROOT, 'app')):
        for f in files:
            if not f.endswith('.php'):
                continue
            path = os.path.join(dp, f)
            src = open(path, encoding='utf-8').read()
            for m in re.finditer(r'static\s+fn\s*\(', src):
                j = m.end(); depth = 1
                while j < len(src) and depth:
                    if src[j] == '(':
                        depth += 1
                    elif src[j] == ')':
                        depth -= 1
                    j += 1
                arrow = src.find('=>', j)
                if arrow == -1 or arrow > j + 5:
                    continue
                k = arrow + 2; depth = 0
                while k < len(src):
                    c = src[k]
                    if c in '([{':
                        depth += 1
                    elif c in ')]}':
                        if depth == 0:
                            break
                        depth -= 1
                    elif c == ';' and depth == 0:
                        break
                    k += 1
                if '$this' in src[arrow + 2:k]:
                    problems.append(f"{os.path.relpath(path, ROOT)}:{src[:m.start()].count(chr(10)) + 1}: static arrow closure uses $this")
            for m in re.finditer(r'static\s+function\s*\([^)]*\)\s*(?:use\s*\([^)]*\)\s*)?\{', src):
                k = m.end(); depth = 1
                while k < len(src) and depth:
                    if src[k] == '{':
                        depth += 1
                    elif src[k] == '}':
                        depth -= 1
                    k += 1
                if '$this' in src[m.end():k]:
                    problems.append(f"{os.path.relpath(path, ROOT)}:{src[:m.start()].count(chr(10)) + 1}: static closure uses $this")

    # 7) Every element id a console script binds to exists in that console's markup (or is created by the script itself).
    consoles = [
        ('resources/views/admin.blade.php', ['public_html/assets/console-ops.js', 'public_html/assets/console-crud.js']),
        ('resources/views/dashboard.blade.php', ['public_html/assets/console-core.js', 'public_html/assets/console-reseller.js', 'public_html/assets/console-crud.js', 'public_html/assets/portal/hotspot-templates.js']),
        ('resources/views/client-dashboard.blade.php', []),
        ('resources/views/client-billing.blade.php', []),
        ('resources/views/security.blade.php', []),
    ]
    for view, scripts in consoles:
        markup = read(view)
        js = inline_scripts(view) + ''.join(read(x) for x in scripts if os.path.exists(os.path.join(ROOT, x)))
        used = set(re.findall(r"""querySelector\(['"]#([A-Za-z][A-Za-z0-9_-]*)['"]\)""", js)) | set(re.findall(r"""getElementById\(['"]([A-Za-z][A-Za-z0-9_-]*)['"]\)""", js)) | set(re.findall(r"""\$\(['"]([A-Za-z][A-Za-z0-9_-]*)['"]\)""", js))
        if re.search(r"['\"`]tpl_", js):  # the template workbench builds its field ids at runtime
            used = {u for u in used if not u.startswith('tpl_')}
        defined = set(re.findall(r'\bid="([A-Za-z][A-Za-z0-9_-]*)"', markup))
        dynamic = set(a or b for a, b in re.findall(r"\.id\s*=\s*['\"]([A-Za-z][A-Za-z0-9_-]*)['\"]|\bid=\\?['\"]([A-Za-z][A-Za-z0-9_-]*)", js))
        missing = sorted(i for i in used if i not in defined and i not in dynamic)
        if missing:
            problems.append(f'{view}: script binds to missing element ids {missing}')

    print(f'sections: reseller {len(sections)} nav {len(nav)} panels {len(panels)} | admin drawer {len(drawer)} panels {len(apanels)}')
    if problems:
        print('\n'.join(problems))
        print(f'problems: {len(problems)}')
        return 1
    print('integration: no problems')
    return 0


if __name__ == '__main__':
    sys.exit(main())
