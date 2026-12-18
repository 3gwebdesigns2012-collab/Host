#!/usr/bin/env python3
"""Turns `phpunit` output into up to ten GitHub error annotations (about 4 KB each) with the failing tests only."""
import re
import sys

text = open(sys.argv[1], encoding="utf-8", errors="replace").read()
blocks = re.findall(r'^\d+\) .*?(?=^\d+\) |^ERRORS!|^FAILURES!|^OK \(|^There (?:was|were)|\Z)', text, re.S | re.M)
out = []
for b in blocks:
    lines = [l for l in b.strip().split('\n') if l.strip() and not l.startswith('#') and '/vendor/' not in l]
    out.append('\n'.join(lines[:14]))
report = '\n'.join(out) if out else text[-8000:]
chunks, cur = [], ''
for l in report.split('\n'):
    if len(cur) + len(l) + 1 > 3500:
        chunks.append(cur); cur = ''
    cur = (cur + '\n' + l) if cur else l
if cur:
    chunks.append(cur)
chunks = chunks[:10]
for i, c in enumerate(chunks):
    c = c.replace('%', '%25').replace('\r', '%0D').replace('\n', '%0A')
    print(f'::error title=PHPUnit failure {i + 1}/{len(chunks)}::{c}')