#!/usr/bin/env python3
"""Pick, claim, release and finish pool stories (accounts/WORKER.md).

  bin/stories-pick.py list  [--model sonnet|opus] [--login <your login>] [--limit 200]
  bin/stories-pick.py claim <owner/repo#n> --worker <name> --assignee <your login>
  bin/stories-pick.py release <owner/repo#n> --worker <name> [--assignee <login> --stale|--unassign]
  bin/stories-pick.py stale [--hours 2]           # claimed stories with no comment for 2 h
  bin/stories-pick.py next --worker <name> --assignee <your login> [--model sonnet|opus]   # claim the next story, print it
  bin/stories-pick.py release <owner/repo#n> --worker <name> --not-buildable "<why>"      # out of the pool for triage

REST only. `list` searches open `story` issues labelled `status:ready` and
not `status:claimed`, `status:needs-ruben`, `status:in-review` or
`status:blocked` across the organisation (hydra included when the token
can read it), ordered by priority:N, then oldest: first those assigned to
--login (bin/stories-assign.py), then unassigned ones. `claim` assigns your
account's login and adds status:claimed, with no comment; a lock file on the
state branch (bin/claimlock.py) decides between the workers of one account. It
exits 0 when the story is ours and 3 when another worker has it.
"""
import argparse
import json
import os
import re
import subprocess
import sys
import time
from datetime import datetime, timedelta, timezone

# The account's own GitHub token (environment variable PAT, Ruben 25 Dec 2026) for every gh call this script makes.
if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import claimlock  # noqa: E402

ORG = "ConductionNL"
HERE = os.path.dirname(os.path.abspath(__file__))
CLAIM_HOURS = 2
# The ready stories, written to the state branch by the laptop merge round every 15 minutes (`snapshot`): workers read it
# instead of each searching GitHub, which hit the secondary rate limit in 30 runs on 2 Jan 2027 (Ruben: "cache the ready
# list"). A live check of each story before its claim keeps a stale row harmless.
CACHE = os.path.join(os.environ.get("STATE_DIR") or os.path.dirname(HERE), "accounts", "ready-stories.json")
CACHE_MINUTES = 60


def gh(*args, data=None):
    cmd = ["gh", "api", *args]
    if data is not None:
        cmd += ["--input", "-"]
    out = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr.strip()[:400])
    return json.loads(out.stdout) if out.stdout.strip() else {}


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


# A story with one of these labels is waiting on someone else, even when status:ready is still on it: a QUESTION: for
# Ruben, a PR in review, or another story. Listing it sends every worker to check the same story again. `needs-stack`
# marks a story that needs a live Nextcloud or browser, which the cloud sandbox has not (30 Dec 2026: cc runs ended on
# "remaining ready stories need a browser/stack"). `hold` is Ruben's own stop (2 Jan 2027: a held tables-proto story was handed out and built).
WAITING = ("status:needs-ruben", "status:in-review", "status:blocked", "needs-stack", "needs-triage", "hold")
NOT_WAITING = " ".join(f"-label:{w}" for w in WAITING)


def cached():
    """The ready stories from CACHE when it is fresher than CACHE_MINUTES, else None."""
    try:
        data = json.load(open(CACHE))
        at = datetime.fromisoformat(data["at"].replace("Z", "+00:00"))
    except (OSError, ValueError, KeyError):
        return None
    if datetime.now(timezone.utc) - at > timedelta(minutes=CACHE_MINUTES):
        return None
    return data.get("items", [])


def ready(extra, model="opus", pages=10):
    rows = cached()
    if rows is not None and (extra == "no:assignee" or extra.startswith("assignee:")):
        who = extra.split(":", 1)[1].lower()
        if extra == "no:assignee":
            items = [i for i in rows if not i.get("assignees")]
        else:
            items = [i for i in rows if who in {x["login"].lower() for x in i.get("assignees") or []}]
    else:
        items = search(f"org:{ORG} is:issue is:open label:story label:status:ready -label:status:claimed {NOT_WAITING} {extra}", pages)
    if model == "sonnet":
        # A Sonnet worker also takes small Opus stories, at most 3 points (Ruben, 26 Dec 2026).
        def small(i):
            pts = [int(l["name"].split(":")[1]) for l in i["labels"] if re.match(r"points:\d+$", l["name"])]
            return bool(pts) and pts[0] <= 3
        items = [i for i in items if not any(l["name"] == "model:opus" for l in i["labels"]) or small(i)]
    # Within a priority, stories one run can finish (at most 3 points, Ruben 1 Jan 2027) come first, and among those the
    # biggest: big work is often the foundation others wait on (Ruben, 26 Dec 2026).
    return sorted(items, key=lambda i: (prio(i), points(i) > 3, -points(i), i["created_at"]))


def points(i):
    pts = [int(l["name"].split(":")[1]) for l in i["labels"] if re.match(r"points:\d+$", l["name"])]
    return pts[0] if pts else 0


def cmd_list(a):
    """Stories assigned to your account's login first, then unassigned ones; a story assigned to another account is
    theirs."""
    cont = []
    if a.login:
        # Unfinished work of your account: claimed by it, but no worker holds the lock any more (the run that started it
        # ended). Continue it from its branch and the story's progress comment (WORKER.md, ladder step 3).
        for i in search(f"org:{ORG} is:issue is:open label:story label:status:claimed {NOT_WAITING} assignee:{a.login}", 1):
            if not claimlock.holder(ref(i), CLAIM_HOURS):
                cont.append(i)
    mine = ready(f"assignee:{a.login}", a.model, 1) if a.login else []
    rest = ready("no:assignee", a.model)
    for tag, items in (("continue", cont), ("assigned", mine), ("open", rest)):
        for i in items[: a.limit]:
            print(f"{prio(i):>3}  {ref(i):<40} {tag:<8} {i['title'][:90]}")


def parse(r):
    m = re.match(r"([^/]+)/([^#]+)#(\d+)$", r)
    if not m:
        sys.exit("story ref must be owner/repo#n")
    return m.group(1), m.group(2), int(m.group(3))


# Workflows that assign people automatically (the issue-triage workflow assigns rubenvdlinde to every new issue). An
# assignment one of them made is not a claim (hydra#922).
AUTO_ASSIGNERS = {"github-actions[bot]"}


def rival_assignees(issue, assignee, events):
    """The assignees of `issue`, other than `assignee`, that count as a rival claim: every one whose latest `assigned`
    event in `events` (the issue's events, oldest first) was made by a person, not by a workflow in AUTO_ASSIGNERS. An
    assignee with no `assigned` event in the list counts as a rival, so a missing event never frees a story."""
    by = {}
    for e in events:
        if e.get("event") == "assigned" and e.get("assignee"):
            by[e["assignee"]["login"].lower()] = ((e.get("assigner") or e.get("actor") or {}).get("login") or "").lower()
    auto = {x.lower() for x in AUTO_ASSIGNERS}
    return [
        x["login"]
        for x in issue.get("assignees", [])
        if x["login"].lower() != assignee.lower() and by.get(x["login"].lower()) not in auto
    ]


def issue_events(o, r, n):
    """The issue's events, oldest first (up to 1,000)."""
    out = []
    for page in range(1, 11):
        batch = gh(f"repos/{o}/{r}/issues/{n}/events?per_page=100&page={page}")
        out += batch
        if len(batch) < 100:
            break
    return out


def cmd_claim(a):
    """Claim a story: assign your account's login (visible on GitHub) and take the state-branch lock (decides between
    the workers of one account). No comment. Exit 0 the story is yours, 3 someone else has it."""
    o, r, n = parse(a.story)
    issue = gh(f"repos/{o}/{r}/issues/{n}")
    others = [x["login"] for x in issue.get("assignees", []) if x["login"].lower() != a.assignee.lower()]
    if others:
        others = rival_assignees(issue, a.assignee, issue_events(o, r, n))
    if others:
        print(f"lost: assigned to {others}")
        sys.exit(3)
    if not claimlock.claim(f"{o}/{r}#{n}", a.worker, CLAIM_HOURS):
        h = claimlock.holder(f"{o}/{r}#{n}", CLAIM_HOURS, live=True)
        print(f"lost: {h[0]} of your account has it" if h else "lost: the lock push lost the race every time; try again")
        sys.exit(3)
    gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "POST", data={"assignees": [a.assignee]})
    gh(f"repos/{o}/{r}/issues/{n}/labels", "-X", "POST", data={"labels": ["status:claimed"]})
    print(f"claimed {a.story} as {a.worker} ({a.assignee})")


# How far down the ready list `next` goes before it gives up; the search already fetched up to 1,000 stories, so a lost
# claim costs one claim call, not a new search (Ruben, 1 Jan 2027: 20 was too few to pick from).
NEXT_TRIES = 200


def cmd_snapshot(a):
    """Write the ready stories to CACHE (the laptop merge round publishes it to the state branch)."""
    items = search(f"org:{ORG} is:issue is:open label:story label:status:ready -label:status:claimed {NOT_WAITING}", 10)
    keep = [{"repository_url": i["repository_url"], "number": i["number"], "title": i["title"],
             "created_at": i["created_at"], "labels": [{"name": l["name"]} for l in i["labels"]],
             "assignees": [{"login": x["login"]} for x in i.get("assignees") or []]} for i in items]
    with open(a.out or CACHE, "w") as f:
        json.dump({"at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"), "items": keep}, f)
    print(f"snapshot: {len(keep)} ready stories")


def still_ready(issue):
    """Is a story from the cache still free to claim (open, status:ready, not claimed or waiting)?"""
    names = {l["name"] for l in issue.get("labels", [])}
    return issue.get("state") == "open" and "status:ready" in names and "status:claimed" not in names \
        and not names & set(WAITING)


def cmd_next(a):
    """Claim the next story in `list` order (continue, assigned, open) and print its body, so a worker takes work instead
    of browsing the list and stopping on "nothing buildable" (1 Jan 2027: 42 of 83 runs in three hours ended before 35
    minutes while 517 stories were ready). Exit 0 with a story, 2 when none is left."""
    a.login = a.login or a.assignee
    cont = []
    for i in search(f"org:{ORG} is:issue is:open label:story label:status:claimed {NOT_WAITING} assignee:{a.assignee}", 1):
        # Only stories no worker is on: one this worker claimed earlier in the same run is its own work already, and
        # offering it again made `next` return the same story over and over (1 Jan 2027: rc-2, rc-3).
        if not claimlock.holder(ref(i), CLAIM_HOURS):
            cont.append(i)
    # Three pages (300 stories) cover NEXT_TRIES; ten pages per worker hit GitHub's secondary rate limit (1 Jan 2027).
    candidates = cont + ready(f"assignee:{a.assignee}", a.model, 1) + ready("no:assignee", a.model, 3)
    for i in candidates[:NEXT_TRIES]:
        a.story = ref(i)
        if i not in cont:
            o, r, n = parse(a.story)
            try:
                if not still_ready(gh(f"repos/{o}/{r}/issues/{n}")):
                    continue
            except RuntimeError:
                continue
        try:
            cmd_claim(a)
        except SystemExit as e:
            if e.code == 3:
                continue
            raise
        except RuntimeError as e:
            # A repo outside this token's scope, or a transient API error: try the next story (1 Jan 2027: jc-3 stopped
            # when next chose a story its token could not write).
            print(f"skip {a.story}: {str(e)[:120]}", file=sys.stderr)
            continue
        o, r, n = parse(a.story)
        issue = gh(f"repos/{o}/{r}/issues/{n}")
        print(f"\n{a.story}: {issue['title']}\n{issue.get('html_url', '')}\n\n{issue.get('body') or ''}")
        return
    print("none: no ready story left for this model; take a cleanup-stream story (WORKER.md ladder step 6)")
    sys.exit(2)


def cmd_release(a):
    """Give a story back: drop status:claimed and your lock. The account assignment stays (the coordinator assigned it),
    unless --stale or --unassign."""
    o, r, n = parse(a.story)
    try:
        gh(f"repos/{o}/{r}/issues/{n}/labels/status:claimed", "-X", "DELETE")
    except RuntimeError:
        pass
    if a.assignee and (a.stale or a.unassign):
        try:
            gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "DELETE", data={"assignees": [a.assignee]})
        except RuntimeError:
            pass
    claimlock.release(f"{o}/{r}#{n}", a.worker)
    if a.not_buildable:
        # Out of the ready pool until a groomer fixes it, so the next worker is not sent to the same story again.
        try:
            gh(f"repos/{o}/{r}/issues/{n}/labels/status:ready", "-X", "DELETE")
        except RuntimeError:
            pass
        gh(f"repos/{o}/{r}/issues/{n}/labels", "-X", "POST", data={"labels": ["needs-triage"]})
        gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST",
           data={"body": f"Not buildable in a worker run: {a.not_buildable}\n\nReleased by {a.worker} and labelled "
                         "`needs-triage`; a groomer makes it buildable and puts it back to `status:ready`."})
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
    ap.add_argument("cmd", choices=["list", "claim", "release", "stale", "next", "snapshot"])
    ap.add_argument("--out", default="", help="snapshot: where to write (default accounts/ready-stories.json)")
    ap.add_argument("story", nargs="?")
    ap.add_argument("--worker", default=os.environ.get("WORKER", "worker"))
    ap.add_argument("--assignee", default="")
    ap.add_argument("--login", default="", help="your account's GitHub login (accounts/worker-logins.tsv)")
    ap.add_argument("--model", default="opus")
    ap.add_argument("--limit", type=int, default=200)
    ap.add_argument("--hours", type=float, default=2)
    ap.add_argument("--stale", action="store_true")
    ap.add_argument("--unassign", action="store_true", help="release: also remove your account's assignment")
    ap.add_argument("--not-buildable", default="", help="release: why this story cannot be built in a worker run")
    a = ap.parse_args()
    {"list": cmd_list, "claim": cmd_claim, "release": cmd_release, "stale": cmd_stale, "next": cmd_next, "snapshot": cmd_snapshot}[a.cmd](a)


if __name__ == "__main__":
    main()
