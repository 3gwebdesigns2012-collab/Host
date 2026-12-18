#!/usr/bin/env python3
"""Static check: variables used inside closures in routes/*.php must be captured (use (...)), parameters, or assigned inside.

Laravel route files are loaded once, so top-level `$ctl = ...Controller::class;` aliases are handy - but a
`Route::group(function () { ... })` closure does not inherit them. PHP only fails at run time (route loading boots the
framework, which the sandbox cannot do), so this catches the typo before CI / deploy.

Usage: check_route_scope.py [route-file ...]   (default: routes/*.php)
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SUPERGLOBALS = {'_GET', '_POST', '_SERVER', '_SESSION', '_ENV', '_COOKIE', '_FILES', 'this', 'GLOBALS'}


def closure_body(src: str, start: int) -> tuple[int, int]:
    """Return (body_start, body_end) for a closure whose `{` is at ``start`` (string-aware bracket matching)."""
    depth = 1
    i = start
    quote = None
    while i < len(src) and depth > 0:
        c = src[i]
        if quote:
            if c == '\\':
                i += 2
                continue
            if c == quote:
                quote = None
        elif c in ('"', "'"):
            quote = c
        elif c == '{':
            depth += 1
        elif c == '}':
            depth -= 1
        i += 1
    return start, i - 1


def check_file(f: Path) -> list[str]:
    src = f.read_text(errors='replace')
    problems: list[str] = []
    for m in re.finditer(r'function\s*\(([^)]*)\)\s*(?:use\s*\(([^)]*)\))?\s*(?::\s*[\w\\?|]+\s*)?\{', src):
        params = set(re.findall(r'\$(\w+)', m.group(1) or ''))
        uses = set(re.findall(r'\$(\w+)', m.group(2) or ''))
        b0, b1 = closure_body(src, m.end())
        body = src[b0:b1]
        assigned = set(re.findall(r'\$(\w+)\s*(?:=|\+=|-=|\?\?=|\+\+|--|\[.*?\]\s*=)', body))
        assigned |= set(re.findall(r'\bas\s+\$(\w+)', body))
        assigned |= set(re.findall(r'foreach\s*\([^)]*?\bas\b\s*\$(\w+)', body))
        # nested closures: their parameters are defined inside this body; their use() lists reference THIS scope
        for pm in re.findall(r'function\s*\(([^)]*)\)', body):
            assigned |= set(re.findall(r'\$(\w+)', pm))
        nested_uses = set()
        for um in re.findall(r'use\s*\(([^)]*)\)', body):
            nested_uses |= set(re.findall(r'\$(\w+)', um))
        used = set(re.findall(r'(?<![\w>:$])\$(\w+)', body)) | nested_uses
        undefined = used - params - uses - assigned - SUPERGLOBALS
        if undefined:
            line = src.count('\n', 0, m.start()) + 1
            problems.append(f'{f.relative_to(ROOT)}:{line}: closure uses variable(s) not captured with use(): {", ".join("$" + u for u in sorted(undefined))}')
    return problems


def main() -> int:
    targets = [(Path(a) if Path(a).is_absolute() else ROOT / a) for a in sys.argv[1:]] or sorted((ROOT / 'routes').glob('*.php'))
    problems: list[str] = []
    for t in targets:
        problems += check_file(t)
    for p in problems:
        print(p)
    print(f'checked {len(targets)} route file(s): {len(problems)} problem(s)')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main())
