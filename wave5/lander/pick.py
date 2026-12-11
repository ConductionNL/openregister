#!/usr/bin/env python3
"""Pick the next package for a cloud builder (wave 5, then wave 6).

Usage: pick.py [EXCLUDED_IDS...]   prints `FIX <id>` (open PRs the lander skipped), `BUILD <id>`
(dependencies done, not built yet) or `NONE`. EXCLUDED_IDS are packages another builder leases.
Uses only the REST API (the GraphQL endpoint is refused in the cloud). A package is done when it
is in wave5/lander/done-before.txt (everything done up to 11 Dec) or has a merged PR on a
cloud/mod-<id>- branch among the 300 most recently closed PRs, and has no open PR. Run from an openregister checkout with origin/modularity/packages fetched.
"""
import json, re, subprocess, sys

REPO = 'ConductionNL/openregister'

def sh(*a):
    return subprocess.run(a, capture_output=True, text=True).stdout

def api(path, pages=10):
    items = []
    sep = '&' if '?' in path else '?'
    for page in range(1, pages + 1):
        out = sh('gh', 'api', f'{path}{sep}page={page}')
        data = json.loads(out) if out.strip() else []
        batch = data.get('items', []) if isinstance(data, dict) else data
        items.extend(batch)
        if len(batch) < 100:
            break
    return items


def ident(ref):
    m = re.match(r'cloud/mod-([XY]\d\d)-', ref or '')
    return m.group(1) if m else None

leased = set(sys.argv[1:])
done = set(sh('git', 'show', 'origin/modularity/packages:wave5/lander/done-before.txt').split())
rnd, deps = {}, {}
for wave in ('wave5', 'wave6'):
    rows = sh('git', 'show', f'origin/modularity/packages:{wave}/index.tsv').splitlines()[1:]
    for r in (l.split('\t') for l in rows):
        if len(r) < 2:
            continue
        rnd[r[0]] = (0 if wave == 'wave5' else 100) + int(r[1])
        t = sh('git', 'show', f'origin/modularity/packages:{wave}/packages/{r[0]}.md')
        m = re.search(r'\*\*Depends on[^\n]*', t)
        deps[r[0]] = re.findall(r'[XY]\d\d', m.group(0)) if m else []

openprs = {}
for p in api(f'repos/{REPO}/pulls?state=open&per_page=100'):
    x = ident(p['head']['ref'])
    if x:
        openprs.setdefault(x, []).append(p['number'])
for p in api(f'repos/{REPO}/pulls?state=closed&sort=updated&direction=desc&per_page=100', pages=3):
    x = ident(p['head']['ref'])
    if x and p.get('merged_at'):
        done.add(x)
done -= set(openprs)

skipped = set()
for x, nums in openprs.items():
    for n in nums:
        if any('or-mod-lander' in (c.get('body') or '') for c in api(f'repos/{REPO}/issues/{n}/comments?per_page=100')):
            skipped.add(x)
for x in sorted(skipped, key=lambda k: (rnd.get(k, 999), k)):
    if x not in leased:
        print('FIX', x); sys.exit(0)
for x in sorted(rnd, key=lambda k: (rnd[k], k)):
    if x in done or x in leased or x in openprs:
        continue
    if all(d in done for d in deps.get(x, [])):
        print('BUILD', x); sys.exit(0)
print('NONE')
