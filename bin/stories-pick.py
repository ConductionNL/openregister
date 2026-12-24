#!/usr/bin/env python3
"""Pick, claim, release and finish pool stories (accounts/WORKER.md).

  bin/stories-pick.py list  [--model sonnet|opus] [--login <your login>] [--limit 20]
  bin/stories-pick.py claim <owner/repo#n> --worker <name> [--assignee <login>]
  bin/stories-pick.py release <owner/repo#n> --worker <name> [--stale]
  bin/stories-pick.py stale [--hours 2]           # claimed stories with no comment for 2 h

REST only. `list` searches open `story` issues labelled `status:ready` and
not `status:claimed` across the organisation (hydra included when the token
can read it), ordered by priority:N, then oldest: first those assigned to
--login (bin/stories-assign.py), then unassigned ones. `claim` writes the claim
comment, adds status:claimed (and the assignee once a worker has its own
GitHub account), waits 20 s and checks that its claim is the earliest live
one; it exits 0 when the story is ours and 3 when another worker won.
"""
import argparse
import json
import os
import re
import secrets
import subprocess
import sys
import time
from datetime import datetime, timedelta, timezone

ORG = "ConductionNL"
HERE = os.path.dirname(os.path.abspath(__file__))
CLAIM = re.compile(r"^claim (\S+) (\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ) ([0-9a-f]{8})", re.M)
RELEASE = re.compile(r"^release\b", re.M)


def gh(*args, data=None):
    cmd = ["gh", "api", *args]
    if data is not None:
        cmd += ["--input", "-"]
    out = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr.strip()[:400])
    return json.loads(out.stdout) if out.stdout.strip() else {}


def authors():
    p = os.path.join(os.path.dirname(HERE), "accounts/fleet-authors.txt")
    try:
        return [l.strip() for l in open(p) if l.strip() and not l.startswith("#")]
    except OSError:
        return ["rubenvdlinde"]


def prio(issue):
    for l in issue["labels"]:
        m = re.match(r"priority:(\d+)$", l["name"])
        if m:
            return int(m.group(1))
    return 99


def ref(issue):
    repo = issue["repository_url"].rsplit("/", 2)
    return f"{repo[-2]}/{repo[-1]}#{issue['number']}"


def search(q, pages=10):
    items, page = [], 1
    while True:
        res = gh(f"search/issues?q={q.replace(' ', '+')}&per_page=100&page={page}&sort=created&order=asc")
        items += res.get("items", [])
        if len(res.get("items", [])) < 100 or page >= pages:
            break
        page += 1
        time.sleep(2.5)  # search allows 30 a minute
    return items


def ready(extra, model="opus", pages=10):
    items = search(f"org:{ORG} is:issue is:open label:story label:status:ready -label:status:claimed {extra}", pages)
    if model == "sonnet":
        items = [i for i in items if not any(l["name"] == "model:opus" for l in i["labels"])]
    return sorted(items, key=lambda i: (prio(i), i["created_at"]))


def cmd_list(a):
    """Stories assigned to your account's login first, then unassigned ones; a story assigned to another account is
    theirs."""
    mine = ready(f"assignee:{a.login}", a.model, 1) if a.login else []
    rest = ready("no:assignee", a.model)
    for tag, items in (("assigned", mine), ("open", rest)):
        for i in items[: a.limit]:
            print(f"{prio(i):>3}  {ref(i):<40} {tag:<8} {i['title'][:90]}")


def parse(r):
    m = re.match(r"([^/]+)/([^#]+)#(\d+)$", r)
    if not m:
        sys.exit("story ref must be owner/repo#n")
    return m.group(1), m.group(2), int(m.group(3))


def live_claims(o, r, n):
    comments = gh(f"repos/{o}/{r}/issues/{n}/comments?per_page=100")
    allowed = set(authors())
    cutoff = datetime.now(timezone.utc) - timedelta(hours=2)
    claims, last_release = [], None
    for c in comments:
        body, at = c["body"] or "", datetime.fromisoformat(c["created_at"].replace("Z", "+00:00"))
        if c["user"]["login"] not in allowed:
            continue
        if RELEASE.search(body):
            last_release = at
        m = CLAIM.search(body)
        if m and at >= cutoff:
            claims.append((at, m.group(1), m.group(3)))
    return sorted(c for c in claims if not last_release or c[0] > last_release)


def cmd_claim(a):
    o, r, n = parse(a.story)
    tag = secrets.token_hex(4)
    now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST", data={"body": f"claim {a.worker} {now} {tag}"})
    gh(f"repos/{o}/{r}/issues/{n}/labels", "-X", "POST", data={"labels": ["status:claimed"]})
    if a.assignee:
        gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "POST", data={"assignees": [a.assignee]})
    time.sleep(20)
    claims = live_claims(o, r, n)
    issue = gh(f"repos/{o}/{r}/issues/{n}")
    others = [x["login"] for x in issue.get("assignees", []) if x["login"] != a.assignee]
    if a.assignee and others:
        print(f"lost: assigned to {others}")
        sys.exit(3)
    if claims and claims[0][2] == tag:
        print(f"claimed {a.story} as {a.worker} ({tag})")
        return
    print(f"lost: earliest live claim is {claims[0][1] if claims else 'none'}")
    sys.exit(3)


def cmd_release(a):
    o, r, n = parse(a.story)
    gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST",
       data={"body": f"release {'stale ' if a.stale else ''}{a.worker} {datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')}"})
    try:
        gh(f"repos/{o}/{r}/issues/{n}/labels/status:claimed", "-X", "DELETE")
    except RuntimeError:
        pass
    if a.assignee:
        try:
            gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "DELETE", data={"assignees": [a.assignee]})
        except RuntimeError:
            pass
    print("released")


def cmd_stale(a):
    q = f"org:{ORG} is:issue is:open label:story label:status:claimed"
    res = gh(f"search/issues?q={q.replace(' ', '+')}&per_page=100")
    cutoff = datetime.now(timezone.utc) - timedelta(hours=a.hours)
    for i in res.get("items", []):
        upd = datetime.fromisoformat(i["updated_at"].replace("Z", "+00:00"))
        if upd < cutoff:
            print(f"stale  {ref(i):<40} last activity {i['updated_at']}  {i['title'][:70]}")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("cmd", choices=["list", "claim", "release", "stale"])
    ap.add_argument("story", nargs="?")
    ap.add_argument("--worker", default=os.environ.get("WORKER", "worker"))
    ap.add_argument("--assignee", default="")
    ap.add_argument("--login", default="", help="your account's GitHub login (accounts/worker-logins.tsv)")
    ap.add_argument("--model", default="opus")
    ap.add_argument("--limit", type=int, default=20)
    ap.add_argument("--hours", type=float, default=2)
    ap.add_argument("--stale", action="store_true")
    a = ap.parse_args()
    {"list": cmd_list, "claim": cmd_claim, "release": cmd_release, "stale": cmd_stale}[a.cmd](a)


if __name__ == "__main__":
    main()
