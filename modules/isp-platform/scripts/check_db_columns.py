#!/usr/bin/env python3
"""Static check: every column the extended-feature code names on a DB::table('<table>') chain must exist in a migration.

Reads database/migrations/*.php (Schema::create / Schema::table -> $t->type('column')), then scans the PHP files given
on the command line (default: app/Services/Extension, app/Http/Controllers/Api/*Extension*, app/Services/Auth) for
DB::table('<table>') chains and the column names they use in where()/get()/select()/insert()/update()/orderBy()/
pluck()/whereNull()/whereNotNull()/groupBy()/whereColumn(). Columns that no migration declares are reported.

Usage: check_db_columns.py [file-or-directory ...]
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
MIGRATIONS = ROOT / 'database' / 'migrations'

TYPE_WORDS = r'(?:bigIncrements|bigInteger|binary|boolean|char|date|dateTime|dateTimeTz|decimal|double|enum|float|foreignId|foreignUuid|increments|integer|json|jsonb|longText|macAddress|mediumIncrements|mediumInteger|mediumText|smallIncrements|smallInteger|string|text|time|timestamp|timestamps|tinyIncrements|tinyInteger|tinyText|uuid|ulid|year|unsignedBigInteger|unsignedInteger|unsignedSmallInteger|unsignedTinyInteger|set)'
COL_CALL = re.compile(r'\$[A-Za-z_][A-Za-z0-9_]*->' + TYPE_WORDS + r"\(\s*'([a-z0-9_]+)'")
TIMESTAMPS = {'created_at', 'updated_at'}


def load_schema(exclude: str | None = None) -> dict[str, set[str]]:
    """table -> declared columns; ``exclude`` skips one migration file name (used when checking that migration's own alters)."""
    tables: dict[str, set[str]] = {}
    for path in sorted(MIGRATIONS.glob('*.php')):
        if exclude and path.name == exclude:
            continue
        src = path.read_text(errors='replace')
        for m in re.finditer(r"Schema::(create|table)\(\s*'([a-z0-9_]+)'", src):
            kind, table = m.group(1), m.group(2)
            # the matching closing of the Blueprint closure: walk brackets from the first '{' after the match
            i = src.find('{', m.end())
            if i < 0:
                continue
            depth = 0
            j = i
            while j < len(src):
                c = src[j]
                if c == '{':
                    depth += 1
                elif c == '}':
                    depth -= 1
                    if depth == 0:
                        break
                j += 1
            body = src[i:j + 1]
            cols = tables.setdefault(table, {'id'} if kind == 'create' else set())
            for cm in COL_CALL.finditer(body):
                cols.add(cm.group(1))
            for cm in re.finditer(r"\$[A-Za-z_][A-Za-z0-9_]*->(?:morphs|nullableMorphs|uuidMorphs|nullableUuidMorphs|ulidMorphs|nullableUlidMorphs)\(\s*'([a-z0-9_]+)'", body):
                cols.update({cm.group(1) + '_type', cm.group(1) + '_id'})
            if re.search(r'\$[A-Za-z_][A-Za-z0-9_]*->timestamps\(\)', body):
                cols |= TIMESTAMPS
            if re.search(r"\$[A-Za-z_][A-Za-z0-9_]*->softDeletes\(", body):
                cols.add('deleted_at')
            if kind == 'create' and re.search(r'\$t->id\(\)', body):
                cols.add('id')
    return tables


TABLE_REF = re.compile(r"DB::table\(\s*'([a-z0-9_]+)'(?:\s+as\s+([a-z]+))?\s*\)")
COL_IN = re.compile(r"->(where|orWhere|whereNotNull|whereNull|orderBy|orderByDesc|pluck|groupBy|value|max|min|avg|sum|increment|decrement|whereYear|whereMonth|whereDay|whereDate|whereTime|whereJsonContains)\(\s*'([a-z0-9_]+)'")
LIST_IN = re.compile(r"->(get|select|first|pluck|insert|insertGetId|update|updateOrInsert|firstOrCreate|firstOrNew|upsert)\(\s*\[")
QUOTED = re.compile(r"'([a-z0-9_]+)'")
RAW_ALIAS = re.compile(r"\b([a-z]+)\.([a-z0-9_]+)\b")


def statement_end(src: str, start: int) -> int:
    """Index just past the statement that begins at ``start``: the first ``;`` outside strings and brackets."""
    depth = 0
    i = start
    quote = None
    n = len(src)
    while i < n:
        c = src[i]
        if quote:
            if c == '\\':
                i += 2
                continue
            if c == quote:
                quote = None
        elif c in ('"', "'"):
            quote = c
        elif c in '([{':
            depth += 1
        elif c in ')]}':
            if depth == 0:
                return i  # the chain is an argument of an enclosing call: its end is the closing bracket
            depth -= 1
        elif c == ';' and depth == 0:
            return i
        i += 1
    return n


def top_level_keys(array_body: str) -> list[str]:
    """Keys of a PHP array literal body at nesting depth 1 (skips nested arrays such as 'meta' => [...])."""
    keys: list[str] = []
    depth = 0
    i = 0
    quote = None
    n = len(array_body)
    while i < n:
        c = array_body[i]
        if quote:
            if c == '\\':
                i += 2
                continue
            if c == quote:
                quote = None
        elif c in ('"', "'"):
            quote = c
        elif c in '([{':
            depth += 1
        elif c in ')]}':
            depth -= 1
        elif depth == 1 and c == "'":
            pass
        if depth == 1 and not quote and c == "'":
            m = re.match(r"'([a-z0-9_]+)'\s*=>", array_body[i:])
            if m:
                keys.append(m.group(1))
        i += 1
    return keys


def closing_bracket(src: str, open_idx: int) -> int:
    depth = 0
    i = open_idx
    quote = None
    while i < len(src):
        c = src[i]
        if quote:
            if c == '\\':
                i += 2
                continue
            if c == quote:
                quote = None
        elif c in ('"', "'"):
            quote = c
        elif c == '[':
            depth += 1
        elif c == ']':
            depth -= 1
            if depth == 0:
                return i
        i += 1
    return len(src)


def table_columns(name: str, schema: dict[str, set[str]]) -> set[str] | None:
    if name in schema:
        return schema[name]
    return None


def check_file(path: Path, schema: dict[str, set[str]]) -> list[str]:
    src = path.read_text(errors='replace')
    problems: list[str] = []
    for m in TABLE_REF.finditer(src):
        table, alias = m.group(1), m.group(2)
        cols = table_columns(table, schema)
        line = src.count('\n', 0, m.start()) + 1
        if cols is None:
            problems.append(f'{path.relative_to(ROOT)}:{line}: table `{table}` is not created by any migration')
            continue
        end = statement_end(src, m.end())
        # a statement often holds several DB::table() calls: this chain ends where the next one starts
        nxt = src.find('DB::table(', m.end())
        if 0 < nxt < end:
            end = nxt
        chain = src[m.end():end]
        used: list[tuple[str, int]] = []
        for cm in COL_IN.finditer(chain):
            used.append((cm.group(2), line))
        for lm in LIST_IN.finditer(chain):
            ob = m.end() + lm.end() - 1  # position of '['
            cb = closing_bracket(src, ob)
            body = src[ob + 1:cb]
            if lm.group(1) in ('insert', 'insertGetId', 'update', 'updateOrInsert', 'upsert', 'firstOrCreate', 'firstOrNew'):
                # for insert/update payloads only the first array is the column map; a second array (upsert) is the idempotency key
                keys = top_level_keys(body)
                for k in keys:
                    used.append((k, line))
            else:
                for q in QUOTED.finditer(body):
                    used.append((q.group(1), line))
        for cm in re.finditer(r'->selectRaw\(\s*([\'"])(.*?)\1', chain):
            for q in RAW_ALIAS.finditer(cm.group(2)):
                if q.group(1) == (alias or table) or q.group(1) == table:
                    used.append((q.group(2), line))
        for cm in re.finditer(r'->whereColumn\(\s*\'([a-z0-9_.]+)\'\s*,\s*\'([a-z0-9_.]+)\'', chain):
            for c in (cm.group(1), cm.group(2)):
                if '.' in c and c.split('.')[0] not in (alias, table):
                    continue  # qualified with another table's alias
                used.append((c.split('.')[-1], line))
        known = cols | {'id', 'created_at', 'updated_at', 'deleted_at'}
        # aliases declared in selectRaw("... as alias" / "COUNT(*) alias") of this chain are legal in orderBy/get
        for rm in re.finditer(r'->selectRaw\(\s*([\'"])(.*?)\1', chain):
            for am in re.finditer(r'\bas\s+([a-z][a-z0-9_]*)\b|\)\s+(?!as\b)([a-z][a-z0-9_]*)\b', rm.group(2)):
                name = am.group(1) or am.group(2)
                if name and name != 'as':
                    known.add(name)
        for col, ln in used:
            if col not in known:
                problems.append(f'{path.relative_to(ROOT)}:{ln}: `{table}` has no column `{col}`')
    return problems


def main() -> int:
    explicit = len(sys.argv) > 1
    targets = [(a if Path(a).is_absolute() else ROOT / a) for a in sys.argv[1:]] or [ROOT / "app"]
    files: list[Path] = []
    for t in targets:
        if t.is_dir():
            files += sorted(p for p in t.rglob('*.php'))
        elif t.exists():
            files.append(t)
    schema = load_schema()
    problems: list[str] = []
    for f in files:
        # without explicit targets only the extended-feature code is checked (the rest of the app predates this check)
        if explicit or f.name.startswith(('Extension', 'PortalExtension', 'TwoFactor', 'WebAuthn')) or 'Extension' in f.parts:
            problems += check_file(f, schema)
    seen = set()
    for p in problems:
        if p not in seen:
            seen.add(p)
            print(p)
    print(f'checked {len(files)} file(s), {len(schema)} tables: {len(seen)} problem(s)')
    return 1 if seen else 0


if __name__ == '__main__':
    sys.exit(main())
