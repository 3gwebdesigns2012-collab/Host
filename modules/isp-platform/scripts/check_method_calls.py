#!/usr/bin/env python3
"""Static check: every method call the extended-feature code makes must exist.

For each PHP file checked (default: the extension code - app/Services/Extension, the Extension* controllers,
PortalExtensionController, PublicInfoController, TwoFactorController, WebAuthn, QrCode) this resolves
  $this->method()      -> a method of the same class (or an obvious Laravel base-class method)
  Class::method()      -> a method of that class (resolved through the file's `use` statements, else the namespace)
and reports anything it cannot find. Facades and PHP built-ins are skipped. It is a cheap stand-in for running
PHP locally (the sandbox has no PHP): it catches typos and renamed methods before CI runs PHPUnit.

Usage: check_method_calls.py [file-or-directory ...]
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
APP = ROOT / 'app'

SKIP_CLASSES = {
    'DB', 'Log', 'Schema', 'Storage', 'Cache', 'Str', 'Arr', 'Hash', 'Crypt', 'Http', 'Validator', 'Response', 'Request', 'View',
    'Date', 'Carbon', 'Collection', 'Artisan', 'Bus', 'Dispatcher', 'Event', 'Queue', 'App', 'Config', 'URL', 'Secure', 'Session', 'RateLimiter',
    'Flash', 'Redirect', 'ViewErrorBag', 'RuntimeException', 'InvalidArgumentException', 'LogicException', 'Throwable', 'Exception',
    'Hasher', 'Random', 'SecureRandom', 'BigInteger', 'EC', 'Point', 'Curve25519', 'Signature', 'KeyFormat', 'JWK', 'Base64',
    'ArrayObject', 'SplFixedArray', 'DateTimeImmutable', 'DateTimeZone', 'Intldatefmt', 'NumberFormatter', 'ReflectionClass', 'Mail', 'Notification', 'Gate', 'Auth', 'Password', 'Lang', 'Trans', 'Context', 'Schedule',
    'Closure', 'Generator', 'Iterator', 'ArrayIterator', 'Static', 'CarbonImmutable', 'Facade', 'Container', 'Router', 'Process',
    'Closure as', 'Expression', 'Blueprint', 'Collection as', 'LazyCollection', 'Stringable', 'JsonSerializable', 'BackedEnum',
    ' Ramsey', 'Vertext', 'Mpdf', 'Mpdf\\Mpdf', 'DOMDocument', 'DOMXPath', 'XMLReader', 'SimpleXMLElement', 'ZipArchive',
}
BASE_METHODS = {'validate', 'user', 'authorize', 'middleware', 'callAction', 'share', 'validateWithBag', 'getValidationData'}
DEFAULT_TARGETS = [
    APP / 'Services' / 'Extension', APP / 'Services' / 'Auth' / 'WebAuthn.php', APP / 'Support' / 'QrCode.php',
    APP / 'Http' / 'Controllers' / 'Api' / 'ExtensionOpsController.php', APP / 'Http' / 'Controllers' / 'Api' / 'ExtensionInsightController.php',
    APP / 'Http' / 'Controllers' / 'Api' / 'PortalExtensionController.php', APP / 'Http' / 'Controllers' / 'Api' / 'TwoFactorController.php',
    APP / 'Http' / 'Controllers' / 'PublicInfoController.php',
]

_index: dict[str, list[Path]] | None = None


def class_index() -> dict[str, list[Path]]:
    global _index
    if _index is None:
        _index = {}
        for p in APP.rglob('*.php'):
            _index.setdefault(p.stem, []).append(p)
    return _index


def find_class(short: str) -> Path | None:
    candidates = class_index().get(short, [])
    return candidates[0] if len(candidates) == 1 else (candidates[0] if candidates else None)


def check_file(f: Path) -> list[str]:
    src = f.read_text(errors='replace')
    problems: list[str] = []
    aliases: dict[str, str] = {}
    for m in re.finditer(r'^use ([A-Za-z\\]+?)(?: as (\w+))?;', src, re.M):
        full = m.group(1)
        aliases[m.group(2) or full.split('\\')[-1]] = full
    ns = re.search(r'^namespace ([^;]+);', src, re.M)
    namespace = ns.group(1) if ns else ''
    this_methods = set(re.findall(r'function (\w+)\s*\(', src))
    line_of = lambda pos: src.count('\n', 0, pos) + 1  # noqa: E731
    for m in re.finditer(r'\$this->(\w+)\(', src):
        if m.group(1) not in this_methods and m.group(1) not in BASE_METHODS:
            problems.append(f'{f.relative_to(ROOT)}:{line_of(m.start())}: $this->{m.group(1)}() is not defined in {f.stem}')
    for m in re.finditer(r'(?<![\w$>])([A-Z]\w*)::(\w+)\(', src):
        cls, meth = m.group(1), m.group(2)
        if cls in ('parent', 'self', 'static') or cls in SKIP_CLASSES:
            continue
        full = aliases.get(cls, namespace + '\\' + cls if namespace else cls)
        short = full.split('\\')[-1]
        cf = find_class(short)
        if cf is None:
            problems.append(f'{f.relative_to(ROOT)}:{line_of(m.start())}: class {cls} not found under app/')
            continue
        csrc = cf.read_text(errors='replace')
        if re.search(r'extends\s+(Model|Authenticatable|Pivot|Migration|Command|Controller)\b', csrc):
            continue  # Eloquent / framework base classes provide the static and instance methods
        if not re.search(r'function\s+' + re.escape(meth) + r'\s*\(', csrc):
            # traits / parents may provide it: look for `use SomeTrait` or `extends X` and check those too
            provided = False
            for um in re.finditer(r'^\s*use ([A-Z]\w+)(?:, [A-Z]\w+)*;', csrc, re.M):
                tf = find_class(um.group(1))
                if tf and re.search(r'function\s+' + re.escape(meth) + r'\s*\(', tf.read_text(errors='replace')):
                    provided = True
                    break
            em = re.search(r'final class \w+ extends (\w+)|class \w+ extends (\w+)', csrc)
            if em:
                pf = find_class(em.group(1) or em.group(2))
                if pf and re.search(r'function\s+' + re.escape(meth) + r'\s*\(', pf.read_text(errors='replace')):
                    provided = True
            if not provided:
                problems.append(f'{f.relative_to(ROOT)}:{line_of(m.start())}: {cls}::{meth}() not found in {cf.relative_to(ROOT)}')
    return problems


def main() -> int:
    explicit = len(sys.argv) > 1
    targets = [(Path(a) if Path(a).is_absolute() else ROOT / a) for a in sys.argv[1:]] or DEFAULT_TARGETS
    files: list[Path] = []
    for t in targets:
        if t.is_dir():
            files += sorted(t.rglob('*.php'))
        elif t.exists():
            files.append(t)
    problems: list[str] = []
    for f in files:
        problems += check_file(f)
    seen: list[str] = []
    for p in problems:
        if p not in seen:
            seen.append(p)
            print(p)
    print(f'checked {len(files)} file(s): {len(seen)} problem(s)')
    return 1 if seen else 0


if __name__ == '__main__':
    sys.exit(main())
