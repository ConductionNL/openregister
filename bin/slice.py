#!/usr/bin/env python3
"""Lock one slice of a shared cleanup story before working it (28 Dec 2026: a `Slice:` comment alone let about 30
workers write the same test file twice, ClientVcardControllerTest among them, and every pair conflicted).

  bin/slice.py claim <owner/repo> <slice> --worker <WORKER> [--story <owner/repo#n>]
                                                    # exit 0: yours; exit 3: another worker holds it or is changing it
  bin/slice.py release <owner/repo> <slice> --worker <WORKER>
  bin/slice.py taken <owner/repo#n> [--worker <WORKER>]
                                                    # the classes other workers are changing for this story
  bin/slice.py pick <owner/repo#n> <candidates-file> --worker <WORKER>
                                                    # one candidate (one per line) nobody else is changing, from a
                                                    # random point in the list; exit 3 when every one is taken

<slice> is the class, directory or spec the slice covers, for example `lib/Service/ClientVcardController` or
`ClientVcardController`. The lock lives on the state branch (bin/claimlock.py) and expires after 6 hours, so a run that
ended without releasing does not block the slice for long.

A class is also taken without a lock (.github#1297; 28 Dec 2026: six PRs into feature/refactoring conflicted because
the same method had been reduced twice, in two slices nobody could see from the other): when a `Slice: <class> by
<worker>` comment on the story is less than 2 hours old, or when an open PR that says `Refs <story>` changes that
class's file under lib/ or src/. `taken` lists both, `pick` offers a candidate outside them, and `claim --story`
refuses a class in them.
"""
import argparse
import json
import os
import random
import re
import subprocess
import sys
from datetime import datetime, timedelta, timezone

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import claimlock  # noqa: E402

HOURS = 6
COMMENT_HOURS = 2
SOURCE_DIRS = ("lib/", "src/")
COMPONENT_MAP = "scripts/component-map.csv"
SLICE_LINE = re.compile(r"^\s*Slice:\s*(.+?)(?:\s+by\s+([A-Za-z0-9_.-]+))?\s*$", re.MULTILINE | re.IGNORECASE)


def key(name):
    """The class a slice names: `lib/Service/Foo.php`, `Service/Foo` and `Foo` are the same slice."""
    # A slice often names its method too: `lib/Service/Foo.php (bar)` or `Foo::bar` is the class Foo.
    name = re.sub(r"\(.*$|::.*$", "", name).strip().strip("`").split()[0].rstrip("/") if name.strip() else name
    return re.sub(r"\.(php|js|ts|vue)$", "", os.path.basename(name)) or name


def ref(repo, name):
    # One lock file per repo and slice; the class name alone, so `lib/Service/Foo.php` and `Foo` are the same slice.
    return f"{repo}#slice-{re.sub(r'[^A-Za-z0-9_.-]', '_', key(name))}"


def _at(text):
    return datetime.fromisoformat(text.replace("Z", "+00:00"))


def comment_slices(comments, now, worker=None, hours=COMMENT_HOURS):
    """{class: worker} named in `Slice:` lines of comments younger than `hours`, other than this worker's own.

    A comment may name several classes, comma-separated (`Slice: Foo, Bar by cx-1`).
    """
    taken = {}
    for c in comments:
        if now - _at(c["created_at"]) >= timedelta(hours=hours):
            continue
        for m in SLICE_LINE.finditer(c.get("body") or ""):
            by = m.group(2) or (c.get("user") or {}).get("login", "")
            if worker and by == worker:
                continue
            for name in re.split(r"[,;]\s*|\s+and\s+", re.sub(r"\([^)]*\)?", "", m.group(1))):
                if name.strip():
                    taken.setdefault(key(name), by)
    return taken


def refs_story(body, repo, number):
    """Whether a PR body says `Refs` (or `Delivers`) to this story, as `#n` or `owner/repo#n`."""
    pattern = rf"\b(?:Refs|Delivers)\s+(?:{re.escape(repo)})?#{number}\b"
    return re.search(pattern, body or "", re.IGNORECASE) is not None


def csv_rows(patch):
    """The first column of every row a patch adds to component-map.csv, as a path or class name."""
    rows = []
    for line in (patch or "").splitlines():
        if line.startswith("+") and not line.startswith("+++"):
            first = line[1:].split(",")[0].strip().strip('"')
            if first and not first.startswith("#"):
                rows.append(first)
    return rows


def _classes(pr):
    """The classes an open PR changes: its lib/ and src/ files and the rows it adds to component-map.csv."""
    names = [path for path in pr.get("files", []) if path.startswith(SOURCE_DIRS)]
    names += pr.get("rows", [])
    return [key(name) for name in names]


def _worker_of(pr):
    m = re.search(r"^Worker:\s*(\S+)", pr.get("body") or "", re.MULTILINE)
    return m.group(1) if m else None


def pr_slices(prs, worker=None):
    """{class: 'PR #n'} for every class the open PRs change; a PR whose `Worker:` is this worker is skipped.

    `prs` is a list of {number, body, files: [path, ...], rows: [component-map.csv first columns]}. A class
    counts through a lib/ or src/ file, or through a row the PR adds to scripts/component-map.csv.
    """
    taken = {}
    for pr in prs:
        if worker and _worker_of(pr) == worker:
            continue
        for name in _classes(pr):
            taken.setdefault(name, f"PR #{pr['number']}")
    return taken


def own_slices(prs, worker):
    """{class: 'PR #n'} for the classes open PRs of this same worker name already change (an earlier run's PR)."""
    taken = {}
    for pr in prs:
        if worker and _worker_of(pr) == worker:
            for name in _classes(pr):
                taken.setdefault(name, f"PR #{pr['number']}")
    return taken


def offer(candidates, taken, rng=random):
    """A candidate whose class is not taken, from a random point in the list; None when all are."""
    free = [c for c in candidates if key(c) not in taken]
    if not free:
        return None
    return free[rng.randrange(len(free))]


def _gh(path):
    env = dict(os.environ)
    if env.get("PAT"):
        env["GH_TOKEN"] = env["PAT"]
    out = subprocess.run(["gh", "api", path], capture_output=True, text=True, timeout=60, env=env)
    if out.returncode != 0:
        raise RuntimeError(f"gh api {path}: {out.stderr.strip()[:200]}")
    return json.loads(out.stdout or "null")


def _pages(path):
    sep = "&" if "?" in path else "?"
    items, page = [], 1
    while True:
        got = _gh(f"{path}{sep}per_page=100&page={page}")
        items.extend(got)
        if len(got) < 100:
            return items
        page += 1


def split_story(story):
    m = re.fullmatch(r"([\w.-]+/[\w.-]+)#(\d+)", story)
    if not m:
        raise SystemExit(f"not a story reference: {story} (want owner/repo#n)")
    return m.group(1), int(m.group(2))


def story_prs(story):
    """The open PRs that say `Refs` or `Delivers` to the story, with their files and component-map.csv rows."""
    repo, number = split_story(story)
    prs = []
    for pull in _pages(f"repos/{repo}/pulls?state=open"):
        if not refs_story(pull.get("body"), repo, number):
            continue
        changed = _pages(f"repos/{repo}/pulls/{pull['number']}/files")
        rows = []
        for f in changed:
            if f["filename"] == COMPONENT_MAP:
                rows += csv_rows(f.get("patch"))
        prs.append({"number": pull["number"], "body": pull.get("body"), "files": [f["filename"] for f in changed], "rows": rows})
    return prs


def taken_for(story, worker=None, now=None, prs=None):
    """Every class another worker is changing for this story: {class: who}."""
    repo, number = split_story(story)
    now = now or datetime.now(timezone.utc)
    since = (now - timedelta(hours=COMMENT_HOURS)).strftime("%Y-%m-%dT%H:%M:%SZ")
    # `since` filters on the last update, so an old comment edited recently still comes back; comment_slices drops it.
    taken = comment_slices(_pages(f"repos/{repo}/issues/{number}/comments?since={since}"), now, worker)
    for name, who in pr_slices(story_prs(story) if prs is None else prs, worker).items():
        taken.setdefault(name, who)
    return taken


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("cmd", choices=["claim", "release", "taken", "pick"])
    ap.add_argument("target", help="owner/repo for claim and release, owner/repo#n for taken and pick")
    ap.add_argument("slice", nargs="?", help="the slice (claim, release) or the candidates file (pick)")
    ap.add_argument("--worker")
    ap.add_argument("--story", help="claim: also refuse a class another worker is changing for this story")
    a = ap.parse_args()

    if a.cmd == "taken":
        for name, who in sorted(taken_for(a.target, a.worker).items()):
            print(f"{name}\t{who}")
        return 0

    if a.cmd == "pick":
        if not a.slice or not a.worker:
            ap.error("pick needs a candidates file and --worker")
        candidates = [l.strip() for l in open(a.slice) if l.strip() and not l.startswith("#")]
        choice = offer(candidates, taken_for(a.target, a.worker))
        if choice is None:
            print(f"every one of the {len(candidates)} candidates is taken; take another story's slice")
            return 3
        print(choice)
        return 0

    if not a.slice or not a.worker:
        ap.error(f"{a.cmd} needs a slice and --worker")
    r = ref(a.target, a.slice)
    if a.cmd == "claim":
        if a.story:
            prs = story_prs(a.story)
            mine = own_slices(prs, a.worker).get(key(a.slice))
            if mine:
                print(f"slice {a.slice} is already changed by {mine} of {a.worker} for {a.story}; continue that PR")
                return 3
            who = taken_for(a.story, a.worker, prs=prs).get(key(a.slice))
            if who:
                print(f"slice {a.slice} is being changed by {who} for {a.story}; take another")
                return 3
        if claimlock.claim(r, a.worker, HOURS):
            print(f"slice {a.slice} in {a.target} is yours for {HOURS} hours")
            return 0
        print(f"slice {a.slice} in {a.target} is held by {(claimlock.holder(r, HOURS) or ['another worker'])[0]}; take another")
        return 3
    claimlock.release(r, a.worker)
    print(f"released slice {a.slice} in {a.target}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
