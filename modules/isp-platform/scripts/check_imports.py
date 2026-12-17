#!/usr/bin/env python3
"""Static check: every project class reference resolves to a real file.

A `use App\\Services\\ResellerTenantResolver;` whose class lives in another namespace (the real one is
App\\Services\\Tenancy\\ResellerTenantResolver) is a run-time "Target [...] is not instantiable" / "Class not found"
500 that php -l, the method-call check and PHPUnit only reveal when the specific endpoint is hit. This script
walks the PHP sources (default: app/, routes/, tests/, bootstrap/, database/) and checks, by PSR-4 path:

  1. every `use App\\...;` / `use Tests\\...;` (plain, aliased and group form) names an existing class file;
  2. every fully-qualified `\\App\\...` / `\\Tests\\...` reference names an existing class file;
  3. every unqualified reference to a project class whose short name is unique in the project (`new X(`,
     `X::class`, `X::method(`, `instanceof X`, `catch (X`, `X $var`) is imported, or lives in the same namespace.

Vendor, PHP and extension classes are out of scope (Composer and php -l cover those). Exit status 1 when a
problem is found, so CI fails before PHPUnit spends minutes on a mistyped namespace.

Usage: check_imports.py [file-or-directory ...]
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
ROOTS = ['app', 'routes', 'tests', 'bootstrap', 'database']

# Top-level namespaces of this project and the directory each maps to (composer.json autoload / autoload-dev).
PSR4 = {'App': 'app', 'Tests': 'tests'}

# Identifiers that look like class references but are PHP / extension / vendor names we do not resolve here.
# Anything that is not a project short name is ignored anyway; this list only keeps the "same namespace" rule
# from firing on names that happen to equal a project class short name in a string-free context we mis-tokenise.
NOT_PROJECT = {'self', 'static', 'parent', 'true', 'false', 'null', 'array', 'string', 'int', 'float', 'bool', 'void', 'mixed', 'object', 'callable', 'iterable'}


def strip_strings_and_comments(src: str) -> str:
    """Blank out comments and string literals (keeping newlines) so their contents are never mistaken for code."""
    out = []
    i, n = 0, len(src)
    while i < n:
        c = src[i]
        two = src[i:i + 2]
        if two == '//':
            j = src.find('\n', i)
            j = n if j < 0 else j
            out.append(' ' * (j - i))
            i = j
        elif c == '#':
            # #[Attribute] is real code; a plain comment is not.
            if src[i + 1:i + 2] == '[':
                out.append(c)
                i += 1
            else:
                j = src.find('\n', i)
                j = n if j < 0 else j
                out.append(' ' * (j - i))
                i = j
        elif two == '/*':
            j = src.find('*/', i + 2)
            j = n if j < 0 else j + 2
            out.append(re.sub(r'[^\n]', ' ', src[i:j]))
            i = j
        elif c in ('"', "'"):
            q = c
            j = i + 1
            while j < n and src[j] != q:
                if src[j] == '\\':
                    j += 1
                j += 1
            j = min(j + 1, n)
            out.append(q + re.sub(r'[^\n]', ' ', src[i + 1:j - 1]) + (q if j - i >= 2 else ''))
            i = j
        else:
            out.append(c)
            i += 1
    return ''.join(out)


def line_of(src: str, pos: int) -> int:
    return src.count('\n', 0, pos) + 1


def class_files() -> dict[str, list[str]]:
    """Short class name -> fully qualified names of the real classes declared in app/ and tests/.

    Only files that declare `namespace N; class Stem` count (PSR-4): the legacy procedural helpers and views kept
    under app/config, app/views, app/helpers, app/controllers are not classes and never resolve as one."""
    found: dict[str, list[str]] = {}
    decl = re.compile(r'^\s*(?:namespace\s+([^;]+);)?.*?\b(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+(\w+)', re.S | re.M)
    for top, folder in PSR4.items():
        base = ROOT / folder
        if not base.is_dir():
            continue
        for path in base.rglob('*.php'):
            src = strip_strings_and_comments(path.read_text(encoding='utf-8', errors='replace'))
            ns = re.search(r'^\s*namespace\s+([^;]+);', src, re.M)
            name = re.search(r'\b(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+(\w+)', src)
            if not ns or not name or name.group(1).lower() != path.stem.lower():
                continue
            rel = path.relative_to(base).with_suffix('')
            fq = top + '\\' + '\\'.join(rel.parts)
            if fq.lower() != (ns.group(1).strip().strip('\\') + '\\' + name.group(1)).lower():
                continue
            found.setdefault(name.group(1), []).append(fq)
    return found


def fq_to_path(fq: str) -> Path | None:
    top, _, rest = fq.partition('\\')
    if top not in PSR4:
        return None
    return ROOT / PSR4[top] / (rest.replace('\\', '/') + '.php')


def parse_uses(code: str):
    """Yield (fqcn, alias, position) for every `use ...;` import of a project class (incl. group use)."""
    for m in re.finditer(r'^\s*use\s+([^;]+?);', code, re.M):
        clause = m.group(1)
        if clause.startswith(('function ', 'const ')):
            continue
        if clause.startswith('\\'):
            clause = clause[1:]
        if '{' in clause:
            prefix, _, body = clause.partition('{')
            prefix = prefix.strip()
            if prefix not in PSR4 and prefix.split('\\')[0] not in PSR4:
                continue
            for part in body.strip().rstrip('}').split(','):
                part = part.strip()
                if not part:
                    continue
                alias = part.split(' as ')[-1].strip() if ' as ' in part else part
                yield prefix + '\\' + part, alias, m.start()
            continue
        top = clause.split('\\')[0]
        if top not in PSR4:
            continue
        if ' as ' in clause:
            name, alias = (x.strip() for x in clause.split(' as '))
        else:
            name, alias = clause.strip(), clause.strip().rsplit('\\', 1)[-1]
        yield name, alias, m.start()


def check_file(path: Path, project: dict[str, list[str]]) -> list[str]:
    raw = path.read_text(encoding='utf-8', errors='replace')
    code = strip_strings_and_comments(raw)
    problems: list[str] = []
    namespace = ''
    nm = re.search(r'^\s*namespace\s+([^;]+);', code, re.M)
    if nm:
        namespace = nm.group(1).strip().strip('\\')

    # 1. use statements
    imported: dict[str, str] = {}
    for fq, alias, pos in parse_uses(code):
        fq = fq.strip('\\')
        target = fq_to_path(fq)
        if target is None:
            continue
        if not target.exists():
            hint = ''
            short = fq.rsplit('\\', 1)[-1]
            if short in project:
                hint = ' - did you mean ' + ' or '.join(sorted(project[short])) + '?'
            problems.append(f'{path.relative_to(ROOT)}:{line_of(code, pos)}: use {fq} - no such class (expected {target.relative_to(ROOT)}){hint}')
            continue
        imported[alias] = fq

    # 2. fully-qualified references
    for m in re.finditer(r'(?<![\w$\\])\\((?:' + '|'.join(PSR4) + r')\\[A-Za-z_\\][\w\\]*)', code):
        fq = m.group(1)
        if fq_to_path(fq) is not None and not fq_to_path(fq).exists():
            problems.append(f'{path.relative_to(ROOT)}:{line_of(code, m.start())}: reference to unknown class \\{fq}')

    # 3. unqualified references to unique project class names that are neither imported nor in this namespace
    for short, fqs in project.items():
        if short in NOT_PROJECT or short in imported or len(fqs) != 1:
            continue
        fq = fqs[0]
        same_namespace = fq.rsplit('\\', 1)[0] == namespace
        if same_namespace:
            continue
        token = re.compile(r'(?<![\w$\\>])' + re.escape(short) + r'(?![\w\\])')
        after = re.compile(r'\s*(?:::\s*(?:class\b|[a-zA-Z_]\w*\s*\()|\(|\s+\$)')
        for m in token.finditer(code):
            before = code[max(0, m.start() - 24):m.start()]
            if not (after.match(code, m.end()) or re.search(r'(?:instanceof|catch\s*\(\s*)$', before)):
                continue
            problems.append(f'{path.relative_to(ROOT)}:{line_of(code, m.start())}: {short} is used without a use statement (class is {fq}; this file is in namespace {namespace or "<root>"})')
            break
    return problems


def main(argv: list[str]) -> int:
    targets = [ROOT / a for a in argv] if argv else [ROOT / r for r in ROOTS]
    files: list[Path] = []
    for t in targets:
        if t.is_dir():
            files.extend(sorted(p for p in t.rglob('*.php') if 'vendor' not in p.parts))
        elif t.exists():
            files.append(t)
    project = class_files()
    problems: list[str] = []
    for f in files:
        problems.extend(check_file(f, project))
    for p in problems:
        print('problem', p)
    print(f'check_imports: {len(files)} file(s), {len(problems)} problem(s)')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
