#!/usr/bin/env python3
"""Renders docs/FEATURE-MATRIX.md from docs/feature-matrix.json (single source of truth)."""
import json, os, collections

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
data = json.load(open(os.path.join(root, 'docs', 'feature-matrix.json'), encoding='utf-8'))

lines = []
lines.append(f"# {data['_meta']['title']}")
lines.append('')
lines.append(f"Generated {data['_meta']['generated']} from `docs/feature-matrix.json`. Run `python3 scripts/build_feature_matrix.py` after editing the JSON.")
lines.append('')
counts = collections.Counter(item['status'] for sec in data['sections'] for item in sec['items'])
total = sum(counts.values())
lines.append(f"**{total} tracked items** — ✅ {counts['done']} done · 🟡 {counts['partial']} partial · ⬜ {counts['planned']} planned.")
lines.append('')
lines.append('The MASTER PROMPT targets a 1,000+ item matrix. Each row below is a *module-level* requirement; the remaining granularity '
             '(per-field validations, per-report columns, per-notification copy) is expanded in the follow-up iteration without changing these IDs.')
lines.append('')
lines.append('## Status legend')
lines.append('')
for k, v in data['_meta']['status_legend'].items():
    lines.append(f"- `{k}` — {v}")
lines.append('')
lines.append('## Summary by section')
lines.append('')
lines.append('| Section | Title | Items | Done | Partial | Planned |')
lines.append('|---|---|---:|---:|---:|---:|')
for sec in data['sections']:
    c = collections.Counter(i['status'] for i in sec['items'])
    lines.append(f"| {sec['id']} | {sec['title']} | {len(sec['items'])} | {c['done']} | {c['partial']} | {c['planned']} |")
lines.append(f"| **Total** | | **{total}** | **{counts['done']}** | **{counts['partial']}** | **{counts['planned']}** |")
lines.append('')
icon = {'done': '✅', 'partial': '🟡', 'planned': '⬜'}
for sec in data['sections']:
    lines.append(f"## {sec['id']} · {sec['title']}  ({sec['tier']} tier)")
    lines.append('')
    lines.append('| ID | Feature | Acceptance test | Status | Evidence |')
    lines.append('|---|---|---|---|---|')
    for item in sec['items']:
        lines.append(f"| {item['id']} | {item['feature']} | {item['acceptance']} | {icon[item['status']]} {item['status']} | {item['evidence']} |")
    lines.append('')
lines.append('## Competitor benchmark (researched 2026-12-02)')
lines.append('')
lines.append('Sources: hotspots.co.ke, jasiyo.com, vunaflow.co.ke, netily.co.ke, centipidbilling.com. Themes encoded into the public pages and roadmap:')
lines.append('')
lines.append('| Theme | What competitors do | Where NetBill covers it |')
lines.append('|---|---|---|')
lines.append('| M-Pesa STK Push with instant activation | All five lead with it | 5.08, 5.09, 5.14 |')
lines.append('| Paybill / Till settlement to the operator’s own account | jasiyo, vunaflow, netily emphasise "0%" and "your Till" | 7.11; Paybill statement reconciliation 7.04 planned |')
lines.append('| Hourly → monthly hotspot bundles with speed tiers | jasiyo shows 10 bundles; vunaflow "KES 20/hr, 50/day, 200/week" | 5.01, 5.02; bundles page lists 8 tiers |')
lines.append('| Branded captive portal builder / templates | hotspots.co.ke drag-drop builder; jasiyo logo + colours; vunaflow portal designer | 5.05–5.06 (50 templates) |')
lines.append('| Vouchers: bulk, print, SMS delivery | all | 5.03, 5.04, 5.27, 5.28 done |')
lines.append('| MikroTik v6/v7, works behind CGNAT/Starlink | vunaflow, jasiyo | 8.01, 8.04 done; RouterOS automation 8.02 planned |')
lines.append('| FUP throttling, roaming, multi-router sync | hotspots.co.ke | 5.12 done, 5.13 partial |')
lines.append('| SMS + WhatsApp notifications | hotspots.co.ke free WhatsApp; jasiyo built-in sender; netily Africa’s Talking | 10.05/10.06, 5.27, 5.31, 5.32, 5.33 done |')
lines.append('| Pricing models: flat per router / per PPPoE customer / % of hotspot sales | vunaflow KES 500/router; jasiyo 3% or KES 25/customer; hotspots.co.ke free <3,500 sales | /pricing page presents all three |')
lines.append('| Disconnection insights, router monitoring | hotspots.co.ke, netily | 5.25 done, 5.35 done |')
lines.append('| TR-069, load-balancing/failover | hotspots.co.ke, netily | 8.08 planned |')
lines.append('')
open(os.path.join(root, 'docs', 'FEATURE-MATRIX.md'), 'w', encoding='utf-8').write('\n'.join(lines) + '\n')
print(f"wrote docs/FEATURE-MATRIX.md: {total} items, {dict(counts)}")
