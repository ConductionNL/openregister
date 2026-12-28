#!/usr/bin/env python3
"""Lock one slice of a shared cleanup story before working it (28 Dec 2026: a `Slice:` comment alone let about 30
workers write the same test file twice, ClientVcardControllerTest among them, and every pair conflicted).

  bin/slice.py claim <owner/repo> <slice> --worker <WORKER>     # exit 0: yours; exit 3: another worker holds it
  bin/slice.py release <owner/repo> <slice> --worker <WORKER>

<slice> is the class, directory or spec the slice covers, for example `lib/Service/ClientVcardController` or
`ClientVcardController`. The lock lives on the state branch (bin/claimlock.py) and expires after 6 hours, so a run that
ended without releasing does not block the slice for long.
"""
import argparse
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import claimlock  # noqa: E402

HOURS = 6


def ref(repo, name):
    # One lock file per repo and slice; the class name alone, so `lib/Service/Foo.php` and `Foo` are the same slice.
    base = re.sub(r"\.php$|\.js$|\.ts$|\.vue$", "", os.path.basename(name.rstrip("/"))) or name
    return f"{repo}#slice-{re.sub(r'[^A-Za-z0-9_.-]', '_', base)}"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("cmd", choices=["claim", "release"])
    ap.add_argument("repo")
    ap.add_argument("slice")
    ap.add_argument("--worker", required=True)
    a = ap.parse_args()
    r = ref(a.repo, a.slice)
    if a.cmd == "claim":
        if claimlock.claim(r, a.worker, HOURS):
            print(f"slice {a.slice} in {a.repo} is yours for {HOURS} hours")
            return 0
        print(f"slice {a.slice} in {a.repo} is held by {(claimlock.holder(r, HOURS) or ['another worker'])[0]}; take another")
        return 3
    claimlock.release(r, a.worker)
    print(f"released slice {a.slice} in {a.repo}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
