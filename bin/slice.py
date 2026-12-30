#!/usr/bin/env python3
"""Lock one slice of a shared cleanup story before working it (28 Dec 2026: a `Slice:` comment alone let about 30
workers write the same test file twice, ClientVcardControllerTest among them, and every pair conflicted).

  bin/slice.py claim <owner/repo> <slice> --worker <WORKER> [--story <owner/repo#n>]
                                                    # exit 0: yours; exit 3: another worker holds it or is changing it; exit 4: lost the push race, claim again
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
class's file under lib/ or src/, or maps that class in scripts/component-map.csv (.github#1344). `taken` lists
both, `pick` offers a candidate outside them, and `claim --story` refuses a class in them.
"""
import argparse
import json
import os
import random
import re
import subprocess
import sys
import time
from datetime import datetime, timedelta, timezone

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import claimlock  # noqa: E402

HOURS = 6
COMMENT_HOURS = 2
SOURCE_DIRS = ("lib/", "src/")
TEST_DIRS = ("tests/",)
TEST_FILE = re.compile(r"/([A-Za-z0-9_]+?)(?:Test|\.test|\.spec)\.(?:php|js|ts)$")
# A second test of a class is often named FooCoverageTest or FooBehaviourTest: the same class Foo (.github#1358).
TEST_SUFFIX = re.compile(r"(?<=[a-z0-9])(?:Behaviou?r|Coverage|Golden|EdgeCases|Edge|Extra|Integration|Unit)$")
# A component-independence slice often only maps a class to a component in this file (openregister#16986).
COMPONENT_MAPS = ("scripts/component-map.csv",)
SLICE_LINE = re.compile(r"^\s*Slice:\s*(.+?)(?:\s+by\s+([A-Za-z0-9_.-]+))?\s*$", re.MULTILINE | re.IGNORECASE)


def key(name):
    """The class a slice names: `lib/Service/Foo.php`, `Service/Foo` and `Foo` are the same slice."""
    # A slice often names its method too: `lib/Service/Foo.php (bar)` or `Foo::bar` is the class Foo.
    stripped = re.sub(r"\(.*$|::.*$", "", name).strip().strip("`").split()
    name = stripped[0].rstrip("/") if stripped else name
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


def pr_slices(prs, worker=None):
    """{class: 'PR #n'} for every lib/ or src/ file the open PRs change.

    A PR whose `Worker:` is this worker is marked `PR #n (your own open PR)` and still counts: worker names repeat
    across runs, so it is usually an earlier run's PR that this run knows nothing about (.github#1347).
    `prs` is a list of {number, body, files: [path, ...]}.
    """
    taken = {}
    for pr in prs:
        m = re.search(r"^Worker:\s*(\S+)", pr.get("body") or "", re.MULTILINE)
        own = bool(worker and m and m.group(1) == worker)
        label = f"PR #{pr['number']}" + (" (your own open PR)" if own else "")
        files = pr.get("files", [])
        # A coverage PR changes no lib/ or src/ file, only adds tests/Unit/.../FooTest.php: it takes class Foo
        # (29 Dec 2026: openregister#21587 had 28 open slice PRs, several classes covered twice, because test files
        # were not counted). A PR that also changes source keeps counting its source only, so a refactor that
        # adjusts a neighbour's test does not take the neighbour.
        tests_only = not any(path.startswith(SOURCE_DIRS) for path in files)
        for path in files:
            if path.startswith(SOURCE_DIRS):
                taken.setdefault(key(path), label)
            elif tests_only and path.startswith(TEST_DIRS):
                m = TEST_FILE.search(path)
                if m:
                    taken.setdefault(m.group(1), label)
                    covered = TEST_SUFFIX.sub("", m.group(1))
                    if covered:
                        taken.setdefault(covered, label)
    return taken


def mapped_classes(patch):
    """The lib/ paths of the class rows a PR adds to a component map, from its diff patch.

    A row is `<path under lib/>,...,<component>`; a directory row (ending in `/`) names no class.
    """
    out = []
    for line in (patch or "").splitlines():
        if not line.startswith("+") or line.startswith("+++"):
            continue
        path = line[1:].split(",", 1)[0].strip()
        if path.endswith(".php"):
            out.append("lib/" + path)
    return out


def pr_files(files):
    """A PR's changed paths, plus the classes it maps in a component map, from the pulls/<n>/files entries."""
    out = []
    for f in files:
        out.append(f["filename"])
        if f["filename"].endswith(COMPONENT_MAPS):
            out.extend(mapped_classes(f.get("patch")))
    return out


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


def taken_for(story, worker=None, now=None):
    """Every class another worker, or an open PR of this worker, is changing for this story: {class: who}."""
    repo, number = split_story(story)
    now = now or datetime.now(timezone.utc)
    since = (now - timedelta(hours=COMMENT_HOURS)).strftime("%Y-%m-%dT%H:%M:%SZ")
    # `since` filters on the last update, so an old comment edited recently still comes back; comment_slices drops it.
    taken = comment_slices(_pages(f"repos/{repo}/issues/{number}/comments?since={since}"), now, worker)
    prs = []
    for pull in _pages(f"repos/{repo}/pulls?state=open"):
        if not refs_story(pull.get("body"), repo, number):
            continue
        files = pr_files(_pages(f"repos/{repo}/pulls/{pull['number']}/files"))
        prs.append({"number": pull["number"], "body": pull.get("body"), "files": files})
    for name, who in pr_slices(prs, worker).items():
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
            who = taken_for(a.story, a.worker).get(key(a.slice))
            if who:
                print(f"slice {a.slice} is being changed by {who} for {a.story}; take another")
                return 3
        # A lost push race also returns False with nobody holding the lock (29 Dec 2026: workers skipped free
        # slices because this said "held by another worker"); try again a few times before giving up.
        ok = claimlock.claim(r, a.worker, HOURS)
        for _ in range(3):
            if ok or claimlock.holder(r, HOURS, live=True):
                break
            time.sleep(random.uniform(2, 6))
            ok = claimlock.claim(r, a.worker, HOURS)
        if ok:
            print(f"slice {a.slice} in {a.target} is yours for {HOURS} hours")
            return 0
        h = claimlock.holder(r, HOURS, live=True)
        if not h:
            print(f"slice {a.slice} in {a.target}: nobody holds it, but every lock push lost the race; run the claim again")
            return 4
        print(f"slice {a.slice} in {a.target} is held by {h[0]}; take another")
        return 3
    if claimlock.release(r, a.worker) is False:
        print(f"slice {a.slice} in {a.target}: the release push lost every race; run the release again")
        return 4
    print(f"released slice {a.slice} in {a.target}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
