#!/usr/bin/env python3
"""Pick the commit a promotion snapshot is cut at (Ruben, 30 Dec 2026: no PR, promotions included, above 1,000 lines).

  promo-cut.py <repo> <stream branch> [--limit 1000]

Prints `<sha> <counted lines> <first-parent commits> <total first-parent commits ahead>`: the newest first-parent commit
of the stream whose diff against main (three-dot, as the PR shows it) counts at most --limit hand-written lines. Lock
files, generated files, quality baselines and snapshots do not count. If even the oldest first-parent commit is over
the limit (one merged PR that is too large on its own), it is cut there anyway up to --block lines (2,000), so the
stream still moves; above that it prints `SPLIT <sha> <lines>` and exits 5: no promotion is opened, the commit has
to be split first (Ruben, 31 Dec 2026: aim for 1,000, never above 2,000).
Exit 2 when the stream is not ahead of main.
"""
import argparse, json, os, re, subprocess, sys

UNCOUNTED = re.compile(r'(^|/)(composer\.lock|package-lock\.json|yarn\.lock|pnpm-lock\.yaml)$'
                       r'|(^|/)sigrid[^/]*\.ya?ml$|^tools/sig/deptrac/areas\.yaml$|^l10n/'
                       r'|(^|/)(phpmd|psalm|phpstan)[^/]*baseline[^/]*$|baseline\.(xml|neon|json)$'
                       r'|__snapshots__/|\.snap$|^js/|^dist/')


def gh(path):
    p = subprocess.run(['gh', 'api', path], capture_output=True, text=True)
    if p.returncode:
        sys.exit(f'promo-cut: gh api {path}: {p.stderr.strip()[:200]}')
    return json.loads(p.stdout)


def counted(repo, sha):
    """Hand-written lines changed between main and `sha` (the compare API lists at most 300 files)."""
    c = gh(f'repos/ConductionNL/{repo}/compare/main...{sha}')
    return sum(f['additions'] + f['deletions'] for f in c.get('files', []) if not UNCOUNTED.search(f['filename'])), \
        len(c.get('files', [])) >= 300


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('repo')
    ap.add_argument('stream')
    ap.add_argument('--limit', type=int, default=1000)
    ap.add_argument('--block', type=int, default=2000)
    a = ap.parse_args()
    d = os.path.expanduser(f'~/sig-lanes/refine/cut/{a.repo}')
    if not os.path.isdir(d):
        subprocess.run(['git', 'clone', '-q', '--bare', '--filter=tree:0', f'https://github.com/ConductionNL/{a.repo}', d],
                       check=True)
    subprocess.run(['git', '-C', d, 'fetch', '-q', '--filter=tree:0', 'origin',
                    f'+refs/heads/main:refs/heads/main', f'+refs/heads/{a.stream}:refs/heads/{a.stream}'], check=True)
    fp = subprocess.run(['git', '-C', d, 'rev-list', '--first-parent', '--reverse', f'main..{a.stream}'],
                        capture_output=True, text=True, check=True).stdout.split()
    if not fp:
        sys.exit(2)
    lines, big = counted(a.repo, fp[-1])
    if lines <= a.limit and not big:
        print(fp[-1], lines, len(fp), len(fp))
        return
    lo, hi, best = 0, len(fp) - 2, None
    while lo <= hi:
        mid = (lo + hi) // 2
        n, big = counted(a.repo, fp[mid])
        if n <= a.limit and not big:
            best, lo = (mid, n), mid + 1
        else:
            hi = mid - 1
    if best is None:
        best = (0, counted(a.repo, fp[0])[0])
        if best[1] > a.block:
            print('SPLIT', fp[0], best[1])
            sys.exit(5)
    print(fp[best[0]], best[1], best[0] + 1, len(fp))


if __name__ == '__main__':
    main()
