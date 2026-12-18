#!/usr/bin/env python3
"""MySQL-compatibility check for a generated migration (the CI database is MySQL 8; the sandbox has no MySQL).

Parses `Schema::create('t', function (Blueprint $t) { ... })` bodies of the migration given (default: the extended
features migration) and reports what MySQL would reject at run time:
  * duplicate columns (including created_at/updated_at/deleted_at next to timestamps()/softDeletes())
  * duplicate tables, index/unique/FK names longer than 64 characters
  * indexes or unique keys on TEXT/BLOB/JSON columns (need a prefix; Laravel does not add one)
  * unique keys whose utf8mb4 width exceeds 3072 bytes (InnoDB DYNAMIC row format limit)
  * DEFAULT values on TEXT/BLOB/JSON columns (MySQL 8 rejects them for TEXT/BLOB/JSON unless an expression)
  * duplicate index names within a table
Usage: check_mysql_migration.py [migration.php ...]
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DEFAULT = ROOT / 'database' / 'migrations' / '2026_12_04_000004_extended_features_tables.php'

TEXTUAL = {'text', 'mediumtext', 'longtext', 'tinytext', 'json', 'binary'}


def parse_args(args: str) -> list[str]:
    return [a.strip().strip("'\"[] ") for a in re.split(r",(?=(?:[^']*'[^']*')*[^']*$)", args) if a.strip()]


def split_statements(body: str) -> list[str]:
    """Split a Blueprint body on ';' outside strings and brackets."""
    out: list[str] = []
    depth = 0
    cur = []
    quote = None
    for c in body:
        if quote:
            cur.append(c)
            if c == quote:
                quote = None
            continue
        if c in ('"', "'"):
            quote = c
            cur.append(c)
            continue
        if c in '([{':
            depth += 1
        elif c in ')]}':
            depth -= 1
        elif c == ';' and depth == 0:
            out.append(''.join(cur))
            cur = []
            continue
        cur.append(c)
    if ''.join(cur).strip():
        out.append(''.join(cur))
    return out


def parse_migration(path: Path) -> list[str]:
    src = path.read_text(errors='replace')
    problems: list[str] = []
    tables: dict[str, dict] = {}
    # iterate over Schema::create / Schema::table with bracket matching
    for m in re.finditer(r"Schema::(create|table)\('([a-z0-9_]+)', function \(Blueprint \$t\) \{", src):
        kind, table = m.group(1), m.group(2)
        i = m.end()
        depth = 1
        j = i
        while j < len(src) and depth > 0:
            if src[j] == '{':
                depth += 1
            elif src[j] == '}':
                depth -= 1
            j += 1
        body = src[i:j - 1]
        if kind == 'create' and table in tables:
            problems.append(f'{path.name}: table `{table}` created twice')
            continue
        t = tables.setdefault(table, {'cols': {}, 'indexes': [], 'uniques': [], 'fks': [], 'create': kind == 'create'})
        # one statement per column / index / key: "$t->type('name', ...)->modifier()->...;"
        for stmt in [x.strip() for x in split_statements(body)]:
            first = re.match(r"\$t->(\w+)\((.*?)\)(.*)$", stmt, re.S)
            if not first:
                continue
            fn, args, rest = first.group(1), first.group(2), first.group(3)
            a = parse_args(args)
            name = a[0] if a else ''
            if fn in ('timestamps', 'timestampsTz'):
                for c in ('created_at', 'updated_at'):
                    if c in t['cols']:
                        problems.append(f'{path.name}: `{table}`: column `{c}` declared twice (explicit column + timestamps())')
                    t['cols'][c] = 'timestamp'
                continue
            if fn in ('softDeletes', 'softDeletesTz'):
                t['cols']['deleted_at'] = 'timestamp'
                continue
            if fn == 'rememberToken':
                t['cols']['remember_token'] = 'varchar'
                continue
            if fn in ('id', 'bigIncrements', 'increments', 'uuid', 'ulid') and (not name or name in ('id',)):
                t['cols']['id'] = {'id': 'bigint', 'bigIncrements': 'bigint', 'increments': 'int', 'uuid': 'char', 'ulid': 'char'}[fn]
                continue
            if fn in ('index', 'unique', 'primary'):
                cols = a
                t['indexes' if fn == 'index' else 'uniques'].append(cols)
                continue
            if fn == 'foreign':
                t['fks'].append(f"{table}_{name}_foreign")
                continue
            if fn == 'dropColumn' or fn == 'dropUnique' or fn == 'dropIndex' or fn == 'dropForeign':
                continue
            if not name or not re.match(r'^[a-z0-9_]+$', name):
                continue
            typ = {'string': 'varchar', 'char': 'char', 'text': 'text', 'mediumText': 'mediumtext', 'longText': 'longtext', 'tinyText': 'tinytext', 'json': 'json', 'boolean': 'bool', 'integer': 'int',
                   'unsignedInteger': 'int', 'tinyInteger': 'tinyint', 'unsignedTinyInteger': 'tinyint', 'smallInteger': 'smallint', 'unsignedSmallInteger': 'smallint', 'bigInteger': 'bigint', 'unsignedBigInteger': 'bigint',
                   'foreignId': 'bigint', 'foreignUuid': 'char', 'decimal': 'decimal', 'double': 'double', 'float': 'float', 'date': 'date', 'dateTime': 'datetime', 'dateTimeTz': 'datetime', 'timestamp': 'timestamp', 'timestampTz': 'timestamp', 'time': 'time', 'year': 'year', 'enum': 'enum', 'set': 'set', 'binary': 'binary'}.get(fn, fn)
            if name in t['cols']:
                problems.append(f'{path.name}: `{table}`: column `{name}` declared twice')
            t['cols'][name] = typ
            if typ in TEXTUAL and re.search(r'->default\(', rest):
                problems.append(f'{path.name}: `{table}`.`{name}` is {typ} with a DEFAULT (MySQL rejects defaults on TEXT/BLOB/JSON)')
            if re.search(r'->unique\(\s*\)', rest):
                t['uniques'].append([name])
            elif re.search(r'->unique\(([^)]*)\)', rest):
                t['uniques'].append(parse_args(re.search(r'->unique\(([^)]*)\)', rest).group(1)) or [name])
            elif re.search(r'->unique\(\[(.*?)\]\)', rest):
                t['uniques'].append(parse_args(re.search(r'->unique\(\[(.*?)\]\)', rest).group(1)))
            if re.search(r'->index\(', rest):
                m2 = re.search(r'->index\((.*?)\)\s*(?:->|$)', rest)
                t['indexes'].append(parse_args(m2.group(1)) if m2 else [name])
            if 'constrained(' in rest:
                t['fks'].append(f'{table}_{name}_foreign')
    # alters (Schema::table) must only add columns that no OTHER migration declares on that table
    sys.path.insert(0, str(Path(__file__).resolve().parent))
    from check_db_columns import load_schema  # noqa: E402  (same scripts/ folder)
    before = load_schema(exclude=path.name)
    for table, t in tables.items():
        if not t['create']:
            for col in t['cols']:
                if col in before.get(table, set()) and col not in ('created_at', 'updated_at', 'deleted_at'):
                    problems.append(f'{path.name}: `{table}`: alter adds `{col}` which an earlier migration already declares')
            continue
        seen_idx: set[str] = set()
        for kind, lists in (('index', t['indexes']), ('unique', t['uniques'])):
            for cols in lists:
                iname = f"{table}_{'_'.join(cols)}_{kind}"
                if iname in seen_idx:
                    problems.append(f'{path.name}: `{table}`: duplicate {kind} name `{iname}`')
                seen_idx.add(iname)
                if len(iname) > 64:
                    problems.append(f'{path.name}: `{table}`: {kind} name `{iname}` is {len(iname)} chars (MySQL limit 64)')
                width = 0
                for c in cols:
                    typ = t['cols'].get(c)
                    if typ is None:
                        problems.append(f'{path.name}: `{table}`: {kind} on unknown column `{c}`')
                    elif typ in TEXTUAL:
                        problems.append(f'{path.name}: `{table}`: {kind} on {typ} column `{c}` (MySQL needs a prefix length)')
                    elif typ == 'varchar':
                        width += 255 * 4
                    elif typ in ('char',):
                        width += 255 * 4
                    else:
                        width += 8
                if kind == 'unique' and width > 3072:
                    problems.append(f"{path.name}: `{table}`: unique({','.join(cols)}) is ~{width} bytes in utf8mb4 (InnoDB limit 3072)")
        for fk in t['fks']:
            if len(fk) > 64:
                problems.append(f'{path.name}: `{table}`: foreign key name `{fk}` is {len(fk)} chars (MySQL limit 64)')
    return problems


def main() -> int:
    targets = [(Path(a) if Path(a).is_absolute() else ROOT / a) for a in sys.argv[1:]] or [DEFAULT]
    problems: list[str] = []
    for t in targets:
        problems += parse_migration(t)
    seen: list[str] = []
    for p in problems:
        if p not in seen:
            seen.append(p)
            print(p)
    print(f'checked {len(targets)} migration(s): {len(seen)} problem(s)')
    return 1 if seen else 0


if __name__ == '__main__':
    sys.exit(main())
