#!/usr/bin/env python3
"""Pick the next wave 5 package for a cloud builder.

Usage: pick.py [EXCLUDED_IDS...]   prints `FIX X<nn>` (open PRs the lander skipped),
`BUILD X<nn>` (dependencies done, not yet built), or `NONE`. EXCLUDED_IDS are packages another
builder holds a lease on. A package is done when it has a merged PR and no open one (or is one of
the four that landed before branches were named per package). Run from an openregister checkout
with origin/modularity/packages fetched.
"""
import json, re, subprocess, sys

def sh(*a):
    return subprocess.run(a, capture_output=True, text=True).stdout

leased = set(sys.argv[1:])
idx = [l.split('\t') for l in sh('git', 'show', 'origin/modularity/packages:wave5/index.tsv').splitlines()[1:]]
rnd = {r[0]: int(r[1]) for r in idx}
deps = {}
for x in rnd:
    t = sh('git', 'show', f'origin/modularity/packages:wave5/packages/{x}.md')
    m = re.search(r'\*\*Depends on[^\n]*', t)
    deps[x] = re.findall(r'X\d\d', m.group(0)) if m else []
prs = json.loads(sh('gh', 'pr', 'list', '-R', 'ConductionNL/openregister', '--state', 'all', '--limit', '500',
                    '--search', 'head:cloud/mod-X', '--json', 'number,state,headRefName,comments'))
openpk, merged, skipped = {}, set(), set()
for p in prs:
    m = re.match(r'cloud/mod-(X\d\d)-', p['headRefName'])
    if not m:
        continue
    x = m.group(1)
    if p['state'] == 'MERGED':
        merged.add(x)
    if p['state'] == 'OPEN':
        openpk.setdefault(x, []).append(p['number'])
        if any('or-mod-lander' in (c.get('body') or '') for c in p.get('comments', [])):
            skipped.add(x)
done = (merged - set(openpk)) | {'X05', 'X11', 'X12', 'X22'}
for x in sorted(skipped, key=lambda k: (rnd.get(k, 99), k)):
    if x not in leased:
        print('FIX', x); sys.exit(0)
for x in sorted(rnd, key=lambda k: (rnd[k], k)):
    if x in done or x in leased or x in openpk:
        continue
    if all(d in done for d in deps[x]):
        print('BUILD', x); sys.exit(0)
print('NONE')
