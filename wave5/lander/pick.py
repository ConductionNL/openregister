#!/usr/bin/env python3
"""Pick the next package for a cloud builder (wave 5, then wave 6).

Usage: pick.py [EXCLUDED_IDS...]   prints `FIX <id>` (open PRs the lander skipped), `BUILD <id>`
(dependencies done, not built yet) or `NONE`. EXCLUDED_IDS are packages another builder leases.
Uses only the REST API (the GraphQL endpoint is refused in the cloud). A package is done when it
is in wave5/lander/done-before.txt (everything done up to 11 Dec) or has a merged PR on a
cloud/mod-<id>- branch, or on a pool worker's feature/<n>/modularity-builder-... branch whose body
says `Package <id>` or whose title names `(<id>, 1/n)` (among the 300 most recently closed PRs, else
found by the search API, asked only for a candidate and its dependencies), and has no open PR. Run from an openregister checkout with origin/modularity/packages fetched.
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


def ident(p):
    """The package a PR builds: from a cloud/mod-<id>- branch, or, for a pool worker's
    feature/<n>/modularity-builder-... branch, from the body's `Package <id>` or the title's
    `(<id>, 1/n)` / `<id> 2/2`."""
    ref = p['head']['ref'] or ''
    m = re.match(r'cloud/mod-([XY]\d\d)-', ref)
    if m:
        return m.group(1)
    if not re.match(r'feature/\d+/modularity-builder', ref):
        return None
    m = (re.search(r'^Package ([XY]\d\d)\b', p.get('body') or '', re.M)
         or re.search(r'\b([XY]\d\d)(?:, | \d+(?:-\d+)?/)', p.get('title') or ''))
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
    x = ident(p)
    if x:
        openprs.setdefault(x, []).append(p['number'])
for p in api(f'repos/{REPO}/pulls?state=closed&sort=updated&direction=desc&per_page=100', pages=3):
    x = ident(p)
    if x and p.get('merged_at'):
        done.add(x)
done -= set(openprs)

searched = {}


def is_done(x):
    """Done as above; the 300-PR window misses older merges, so ask the search API for the rest."""
    if x in done:
        return True
    if x in openprs:
        return False
    if x not in searched:
        searched[x] = False
        for q in (f'head:cloud/mod-{x}-', f'head:feature/ {x} in:title'):
            out = sh('gh', 'api', '-X', 'GET', 'search/issues', '-f',
                     f'q=repo:{REPO} is:pr is:merged {q}', '-q', '.total_count')
            if out.strip().isdigit() and int(out.strip()) > 0:
                searched[x] = True
                break
    return searched[x]

skipped = set()
for x, nums in openprs.items():
    for n in nums:
        if any('or-mod-lander' in (c.get('body') or '') for c in api(f'repos/{REPO}/issues/{n}/comments?per_page=100')):
            skipped.add(x)
for x in sorted(skipped, key=lambda k: (rnd.get(k, 999), k)):
    if x not in leased:
        print('FIX', x); sys.exit(0)
for x in sorted(rnd, key=lambda k: (rnd[k], k)):
    if x in leased or x in openprs or is_done(x):
        continue
    if all(is_done(d) for d in deps.get(x, [])):
        print('BUILD', x); sys.exit(0)
print('NONE')
