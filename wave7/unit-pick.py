#!/usr/bin/env python3
"""Pick the next files for a unit-quality lane from main's tools/sig/unit-baseline.json.

    python3 unit-pick.py <axis> [--count N] [--exclude path ...]

axis: size-service | size-other | complexity | interfacing | frontend.
Prints up to N file paths, worst first, skipping files in open cloud/mod-X*, Y* and U* PRs and --exclude.
Run it inside an openregister checkout with origin/main fetched.
"""
import argparse
import json
import subprocess
import sys

AXES = {
    "size-service": ("php", "s", lambda p: p.startswith("lib/Service/")),
    "size-other": ("php", "s", lambda p: p.startswith("lib/") and not p.startswith("lib/Service/")),
    "complexity": ("php", "c", lambda p: p.startswith("lib/")),
    "interfacing": ("php", "i", lambda p: p.startswith("lib/")),
    "frontend": (("javascript", "vue", "typescript"), "sc", lambda p: True),
}
# The highest band weighs most: a 70-line unit costs more rating than three 20-line units.
WEIGHTS = (1, 3, 9)


def score(row, keys):
    return sum(w * row[k][i] for k in keys for i, w in enumerate(WEIGHTS))


def open_pr_files():
    q = '.[]|select(.head.ref|test("^cloud/mod-[XYU][0-9][0-9]-"))|.number'
    out = subprocess.run(["gh", "api", "--paginate", "repos/ConductionNL/openregister/pulls?state=open&per_page=100", "-q", q],
                         capture_output=True, text=True).stdout.split()
    files = set()
    for n in out:
        r = subprocess.run(["gh", "api", f"repos/ConductionNL/openregister/pulls/{n}/files?per_page=100", "-q", ".[].filename"],
                           capture_output=True, text=True)
        files.update(r.stdout.split())
    return files


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("axis", choices=AXES)
    ap.add_argument("--count", type=int, default=3)
    ap.add_argument("--exclude", nargs="*", default=[])
    a = ap.parse_args()
    langs, keys, scope = AXES[a.axis]
    langs = (langs,) if isinstance(langs, str) else langs
    base = json.loads(subprocess.run(["git", "show", "origin/main:tools/sig/unit-baseline.json"],
                                     capture_output=True, text=True, check=True).stdout)
    skip = set(a.exclude) | open_pr_files()
    rows = [(score(r, keys), p) for p, r in base["files"].items()
            if r["lang"] in langs and scope(p) and p not in skip and "/tests/" not in p and not p.startswith("tests/")]
    rows = [x for x in rows if x[0] > 0]
    rows.sort(reverse=True)
    for _, p in rows[:a.count]:
        print(p)
    if not rows:
        print("NONE")


if __name__ == "__main__":
    sys.exit(main())
