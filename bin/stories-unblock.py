#!/usr/bin/env python3
"""Release blocked stories whose blockers have all closed (ConductionNL/.github#1232).

  bin/stories-unblock.py [--dry-run] [--limit 200]

REST only, like bin/stories-pick.py. Searches open `story` issues labelled
`status:blocked` across the organisation and reads each one's native
blocked_by links (`GET repos/{o}/{r}/issues/{n}/dependencies/blocked_by`):

- every blocker closed as completed: drop `status:blocked`, add `status:ready`,
  one comment naming the blockers that closed;
- a blocker still open: nothing changes;
- no blocked_by links at all: nothing changes, listed as "blocked without a link";
- a blocker closed as not planned: add `status:needs-ruben` and one comment
  naming that blocker;
- a story that also carries `status:draft` or `status:needs-ruben`: nothing
  changes, listed as "held", because someone set it back or asked Ruben.

A blocker closed as `duplicate` counts as done: the work it stood for lives on
in the issue it duplicates, which carries on (or closed) under its own number.

A story released once is no longer `status:blocked`, so a second run finds
nothing to do. `--dry-run` prints the decisions and writes nothing. The last
line is the count for the coordinator round's report:
`unblock: released <n>, waiting <n>, without a link <n>, not planned <n>, held <n>, unreadable <n>, failed <n>`.
"""
import argparse
import json
import os
import subprocess
import sys
import time

# The account's own GitHub token (environment variable PAT, Ruben 25 Dec 2026) for every gh call this script makes.
if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]

ORG = "ConductionNL"
QUERY = f"org:{ORG} is:issue is:open label:story label:status:blocked"
SEARCH_MAX = 1000  # the search API serves at most 1000 results per query
HELD = ("status:draft", "status:needs-ruben")


def gh(*args, data=None):
    cmd = ["gh", "api", *args]
    if data is not None:
        cmd += ["--input", "-"]
    out = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr.strip()[:400])
    return json.loads(out.stdout) if out.stdout.strip() else {}


def ref(issue):
    """owner/repo#n of an issue from the search or the dependencies API."""
    repo = issue["repository_url"].rsplit("/", 2)
    return f"{repo[-2]}/{repo[-1]}#{issue['number']}"


def decide(blockers, labels):
    """What to do with one blocked story.

    blockers: the story's blocked_by issues, each {ref, state, state_reason}.
    labels:   the story's label names.
    Answers (action, refs): ("held", []) for a story also labelled `status:draft`
    or `status:needs-ruben`, ("release", the closed blockers), ("wait", the open
    ones), ("nolink", []) or ("needs-ruben", the blockers closed as not planned).
    A blocker closed as `duplicate` counts as completed: its work continues in
    the issue it duplicates.
    """
    if any(label in labels for label in HELD):
        return "held", []
    if not blockers:
        return "nolink", []
    still_open = [b["ref"] for b in blockers if b.get("state") != "closed"]
    if still_open:
        return "wait", still_open
    not_planned = [b["ref"] for b in blockers if b.get("state_reason") == "not_planned"]
    if not_planned:
        return "needs-ruben", not_planned
    return "release", [b["ref"] for b in blockers]


def comment(action, refs):
    """The one comment an action writes, or None."""
    named = ", ".join(refs)
    if action == "release":
        return f"Every story this one waited on is closed ({named}), so it is ready to pick up."
    if action == "needs-ruben":
        return (
            f"QUESTION: this story is blocked by {named}, which was closed as not planned, so it is not released. "
            "Should it go ahead without that work, be rewritten, or be closed? Recommendation: rewrite it so it no "
            "longer depends on the dropped work, or close it if it only made sense with it."
        )
    return None


def blocked_stories(limit):
    items, page = [], 1
    while len(items) < limit:
        res = gh("-X", "GET", "search/issues", "-f", f"q={QUERY}", "-f", "per_page=100", "-f", f"page={page}")
        batch = res.get("items", [])
        items += batch
        if len(batch) < 100:
            break
        page += 1
        time.sleep(2.5)  # search allows 30 calls a minute
    return items[:limit]


def blockers_of(story):
    owner_repo, n = ref(story).split("#")
    rows, page = [], 1
    while True:
        batch = gh(f"repos/{owner_repo}/issues/{n}/dependencies/blocked_by?per_page=100&page={page}")
        if not isinstance(batch, list):
            batch = []
        rows += [{"ref": ref(b), "state": b.get("state"), "state_reason": b.get("state_reason")} for b in batch]
        if len(batch) < 100:
            return rows
        page += 1


def apply(story, action, refs):
    owner_repo, n = ref(story).split("#")
    if action == "release":
        # ready first, so a write that fails halfway never leaves a story with neither label
        gh("-X", "POST", f"repos/{owner_repo}/issues/{n}/labels", data={"labels": ["status:ready"]})
        gh("-X", "DELETE", f"repos/{owner_repo}/issues/{n}/labels/status:blocked")
    if action == "needs-ruben":
        gh("-X", "POST", f"repos/{owner_repo}/issues/{n}/labels", data={"labels": ["status:needs-ruben"]})
    body = comment(action, refs)
    if body:
        gh("-X", "POST", f"repos/{owner_repo}/issues/{n}/comments", data={"body": body})


def main(argv=None):
    p = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    p.add_argument("--dry-run", action="store_true")
    p.add_argument("--limit", type=int, default=SEARCH_MAX)
    a = p.parse_args(argv)

    counts = {"release": 0, "wait": 0, "nolink": 0, "needs-ruben": 0, "held": 0, "unreadable": 0, "failed": 0}
    for story in blocked_stories(a.limit):
        labels = [l["name"] for l in story.get("labels", [])]
        try:
            # a held story needs no blocker read
            action, refs = decide([] if any(h in labels for h in HELD) else blockers_of(story), labels)
        except RuntimeError as e:
            counts["unreadable"] += 1
            print(f"{ref(story)}\tunreadable\t{str(e)[:120]}")
            continue
        counts[action] += 1
        label = {"nolink": "blocked without a link"}.get(action, action)
        print(f"{ref(story)}\t{label}\t{', '.join(refs)}")
        if not a.dry_run and action in ("release", "needs-ruben"):
            try:
                apply(story, action, refs)
            except RuntimeError as e:
                counts[action] -= 1
                counts["failed"] += 1
                print(f"{ref(story)}\tfailed\t{str(e)[:120]}")

    print(
        f"unblock{' (dry run)' if a.dry_run else ''}: released {counts['release']}, waiting {counts['wait']}, "
        f"without a link {counts['nolink']}, not planned {counts['needs-ruben']}, held {counts['held']}, "
        f"unreadable {counts['unreadable']}, failed {counts['failed']}"
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
