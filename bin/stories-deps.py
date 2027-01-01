#!/usr/bin/env python3
"""Keep story status in line with dependencies (Ruben, 25 Dec 2026: all offered work must be buildable).

  bin/stories-deps.py            # DRY=1 prints only

A `status:ready` story whose `## Depends on` section names an issue that is still open becomes `status:blocked`, with
one short comment naming what it waits on. A `status:blocked` story whose dependencies are all closed becomes
`status:ready` again. A ready story that an open pull request links to becomes `status:in-review`, and back to ready
when no pull request links it any more, or closed when a merged pull request says Closes or Delivers for it (a merge into a
workstream branch does not close it by itself). Stories blocked for another reason (no `Depends on` section) are left alone. REST only.
"""
import json
import os
import re
import subprocess
import time

if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]
ORG = "ConductionNL"
DRY = bool(os.environ.get("DRY"))
NAMES = re.compile(r"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?|deliver(?:s|ed)?)\s*:?\s+(?:https://github\.com/)?(?:ConductionNL/([\w.-]+))?(?:/issues/|#)(\d+)", re.I)
REF = re.compile(r"(?:https://github\.com/)?(?:ConductionNL/|ConductionNL/)?([\w.-]+)?(?:/issues/|/pull/|#)(\d+)")


def gh(*args, data=None):
    cmd = ["gh", "api", *args] + (["--input", "-"] if data is not None else [])
    r = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if r.returncode != 0:
        raise RuntimeError(r.stderr.strip()[:200])
    return json.loads(r.stdout) if r.stdout.strip() else {}


def search(q):
    items, page = [], 1
    while page <= 10:
        res = gh(f"search/issues?q={q.replace(' ', '+')}&per_page=100&page={page}")
        items += res.get("items", [])
        if len(res.get("items", [])) < 100:
            break
        page += 1
        time.sleep(2.5)
    return items


def deps(issue):
    """(owner/repo, number) pairs named under a `## Depends on` heading of the issue body."""
    body = issue.get("body") or ""
    # Every `## Depends on` heading counts, also one with a suffix such as `## Depends on (slices, 1 Jan 2027)`
    # (1 Jan 2027: dossiq#10443 was released twice while its second section still named open slices).
    sections = re.findall(r"^##+\s*Depends on\b[^\n]*$(.*?)(?=^##+\s|\Z)", body, re.M | re.S | re.I)
    if not sections:
        return None
    own = issue["repository_url"].rsplit("/", 1)[-1]
    out = []
    for section in sections:
        for repo, num in REF.findall(section):
            out.append((f"{ORG}/{repo or own}", int(num)))
    return out


_state = {}


def is_open(repo, num):
    key = (repo, num)
    if key not in _state:
        try:
            _state[key] = gh(f"repos/{repo}/issues/{num}").get("state") == "open"
        except RuntimeError:
            _state[key] = False
    return _state[key]


def open_pr_names(issue):
    """True when an open pull request's body names this story with Closes/Fixes/Resolves/Delivers/Refs.

    GitHub's `linked:pr` only sees closing keywords in the PR's own repository. A PR that must say `Refs` (the story was
    opened by another account) or that lives in another repo never links, and the story was bounced back to ready
    while its PR was open and approved. The issue timeline's cross-references find those PRs.
    """
    repo = "/".join(issue["repository_url"].rsplit("/", 2)[-2:])
    n = issue["number"]
    name = re.compile(rf"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?|deliver(?:s|ed)?|refs?)\s*:?\s+(?:https://github\.com/)?(?:{re.escape(repo)}(?:#|/issues/)|#){n}\b", re.I)
    try:
        events = gh(f"repos/{repo}/issues/{n}/timeline?per_page=100")
    except RuntimeError:
        return True  # unsure: leave the label as it is
    for e in events if isinstance(events, list) else []:
        src = (e.get("source") or {}).get("issue") or {}
        if e.get("event") == "cross-referenced" and src.get("pull_request") and src.get("state") == "open":
            if name.search(src.get("body") or ""):
                return True
    return False


def merged_delivery(issue):
    """The first merged PR that names this story with Closes/Fixes/Resolves/Delivers, as (repo#n, merge sha), or None.

    A cleanup PR into a workstream branch (feature/test-coverage and the like) merges without closing its story, and
    GitHub drops the link, so the story used to bounce back to ready with "closed without closing" (31 Dec 2026:
    pipelinq#6591, shillinq#5116 and dossiq#11019 were offered again after their PRs had merged). Refs alone is a slice.
    """
    repo = "/".join(issue["repository_url"].rsplit("/", 2)[-2:])
    n = issue["number"]
    name = re.compile(rf"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?|deliver(?:s|ed)?)\s*:?\s+(?:https://github\.com/)?(?:{re.escape(repo)}(?:#|/issues/)|#){n}\b", re.I)
    try:
        events = gh(f"repos/{repo}/issues/{n}/timeline?per_page=100")
    except RuntimeError:
        return None
    for e in events if isinstance(events, list) else []:
        src = (e.get("source") or {}).get("issue") or {}
        pr = src.get("pull_request") or {}
        if e.get("event") == "cross-referenced" and pr.get("merged_at") and name.search(src.get("body") or ""):
            pr_repo = src.get("repository_url", "").rsplit("/", 1)[-1] or repo.split("/")[1]
            try:
                sha = gh(f"repos/{ORG}/{pr_repo}/pulls/{src['number']}").get("merge_commit_sha") or ""
            except RuntimeError:
                sha = ""
            return f"{ORG}/{pr_repo}#{src['number']}", sha[:8]
    return None


def close_delivered(issue, pr, sha):
    repo = "/".join(issue["repository_url"].rsplit("/", 2)[-2:])
    n = issue["number"]
    msg = f"{pr} merged ({sha}) and delivers this story, so it is closed. A pull request into a workstream branch does not close its story by itself."
    print(f"{repo}#{n}: close ({msg})")
    if DRY:
        return
    try:
        gh(f"repos/{repo}/issues/{n}/comments", "-X", "POST", data={"body": msg})
        gh(f"repos/{repo}/issues/{n}", "-X", "PATCH", data={"state": "closed", "state_reason": "completed"})
    except RuntimeError as e:
        print(f"  refused: {e}")


def relabel(issue, add, remove, comment=None):
    repo = "/".join(issue["repository_url"].rsplit("/", 2)[-2:])
    n = issue["number"]
    print(f"{repo}#{n}: {remove} -> {add}" + (f" ({comment})" if comment else ""))
    if DRY:
        return
    try:
        gh(f"repos/{repo}/issues/{n}/labels/{remove}", "-X", "DELETE")
    except RuntimeError:
        pass
    try:
        gh(f"repos/{repo}/issues/{n}/labels", "-X", "POST", data={"labels": [add]})
        if comment:
            gh(f"repos/{repo}/issues/{n}/comments", "-X", "POST", data={"body": comment})
    except RuntimeError as e:
        # A repo outside the token's scope (31 Dec 2026: crashed every coordinator round); skip this story.
        print(f"  refused: {e}")


def main():
    blocked = unblocked = 0
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:ready -label:status:claimed"):
        d = deps(i)
        if not d:
            continue
        waiting = [f"{r.split('/')[1]}#{n}" for r, n in d if is_open(r, n)]
        if waiting:
            relabel(i, "status:blocked", "status:ready", f"Waits on {', '.join(waiting)}, so it is not offered until those are done.")
            blocked += 1
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:blocked"):
        d = deps(i)
        if d and not any(is_open(r, n) for r, n in d):
            relabel(i, "status:ready", "status:blocked", "Everything it waited on is done, so it is ready again.")
            unblocked += 1
    # A ready story that a pull request already closes is being worked on: offering it again made workers build it twice
    # or give up ("already built", "already has a PR"). It becomes status:in-review until the PR merges or closes.
    inreview = 0
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:ready linked:pr"):
        repo = "/".join(i["repository_url"].rsplit("/", 2)[-2:])
        if not DRY:
            try:
                gh(f"repos/{repo}/labels", "-X", "POST", data={"name": "status:in-review", "color": "fbca04",
                                                                 "description": "A pull request for this story is open"})
            except RuntimeError:
                pass
        relabel(i, "status:in-review", "status:ready")
        inreview += 1
    # The same for a ready story that an open PR names without linking it (a PR into a workstream branch or another
    # repo; only a closing keyword or `Delivers`, since a Refs line may be one slice of it, while `Delivers owner/repo#n`
    # marks a PR that builds the whole story but must say Refs): found from the open PRs' bodies, a few searches instead of one call per story.
    named = set()
    for p in search(f"org:{ORG} is:pr is:open"):
        own = p["repository_url"].rsplit("/", 1)[-1]
        named |= {(repo or own, int(num)) for repo, num in NAMES.findall(p.get("body") or "")}
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:ready -linked:pr"):
        if (i["repository_url"].rsplit("/", 1)[-1], i["number"]) in named:
            relabel(i, "status:in-review", "status:ready")
            inreview += 1
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:in-review -linked:pr"):
        if open_pr_names(i):
            continue
        done = merged_delivery(i)
        if done:
            close_delivered(i, *done)
            continue
        relabel(i, "status:ready", "status:in-review", "Its pull request was closed without closing the story, so it is ready again.")
    print(f"stories-deps: blocked {blocked}, ready again {unblocked}, in review {inreview}")


if __name__ == "__main__":
    main()
