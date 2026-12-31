#!/usr/bin/env python3
"""Assign ready stories to the worker accounts by priority (accounts/WORKER.md, "Assignment"; Ruben, 24 Dec 2026).

  bin/stories-assign.py [--per-account 8] [--opus 2] [--stale-hours 6] [--active-hours 3]   # DRY=1 prints only

Each account with its own GitHub login (accounts/worker-logins.tsv) runs 6 Sonnet and 2 Opus workers, so it holds at
most 8 assigned ready stories, at most 2 of them `model:opus`: one per worker. An account counts as active when one
of its workers wrote a heartbeat that is not a budget stop, or (without heartbeats) its login opened
an issue or PR, in the last 3 hours (an assignment updates the issue, so `involves:` made every assigned account
look active); an inactive account (out of tokens) gets
its unclaimed stories back in the pool. A story assigned for 6 hours without a claim goes back too, so nothing waits on
an account that does not pick it up. The rest is filled from the unassigned ready stories, highest priority first,
round robin over the active accounts. REST only; run by the coordinator round.
"""
import argparse
import importlib.util
import os
import re
import time
from datetime import datetime, timedelta, timezone

_spec = importlib.util.spec_from_file_location("pick", os.path.join(os.path.dirname(os.path.abspath(__file__)), "stories-pick.py"))
pick = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(pick)
gh, ready, ref, ORG = pick.gh, pick.ready, pick.ref, pick.ORG
DRY = bool(os.environ.get("DRY"))
BUDGET_STOP = re.compile(r"(?<!no )budget[ -]?stop|week (is )?at 9\d%", re.I)


def logins():
    p = os.path.join(os.path.dirname(pick.HERE), "accounts/worker-logins.tsv")
    out = {}
    for l in open(p):
        f = l.split("#")[0].split()
        if len(f) >= 2:
            out[f[1]] = f[0]
    return out


def heartbeat_since(short, since):
    """True when one of the account's workers wrote a heartbeat after `since` (ISO UTC) and the newest run since did not
    stop on the weekly budget; False when it did; None when no worker wrote anything. An account is active even
    before its own GitHub user shows activity (a new account, or one whose token was just switched)."""
    d = os.path.join(os.path.dirname(pick.HERE), "accounts", "heartbeat")
    try:
        names = [n for n in os.listdir(d) if n == f"{short}.log" or n.startswith(f"{short}-")]
    except OSError:
        return False
    seen, ends = False, []
    for n in names:
        for line in open(os.path.join(d, n), errors="replace"):
            w = line.split()
            t = w[1] if w[:1] == ["-"] and len(w) > 1 else (w[0] if w else "")
            # Untimed lines (pat-check) sort after every date as text, so only a timestamp counts.
            if re.match(r"\d{4}-\d\d-\d\dT", t) and t[:19] >= since[:19]:
                seen = True
                if " run-end " in line:
                    ends.append((t, line))
    # An account whose newest run stopped on the weekly budget is out, whatever else it wrote (30 Dec 2026: dd and rn
    # at 99% each kept 8 stories). None: no run ended yet, so the caller asks GitHub.
    if ends:
        return not BUDGET_STOP.search(max(ends)[1])
    return True if seen else None


def opus(i):
    return any(l["name"] == "model:opus" for l in i["labels"])


def assigned_at(i, login):
    o, r = i["repository_url"].rsplit("/", 2)[-2:]
    try:
        ev = gh(f"repos/{o}/{r}/issues/{i['number']}/events?per_page=100")
    except RuntimeError:
        # A repo outside the token's scope (31 Dec 2026: openproject-thematiq crashed every coordinator round): treat the
        # assignment as fresh, so the story is neither released nor the run stopped.
        return datetime.now(timezone.utc)
    at = [e["created_at"] for e in ev if e.get("event") == "assigned" and (e.get("assignee") or {}).get("login") == login]
    return datetime.fromisoformat(max(at).replace("Z", "+00:00")) if at else datetime.now(timezone.utc)


def act(verb, i, login):
    o, r = i["repository_url"].rsplit("/", 2)[-2:]
    print(f"{verb:<8} {ref(i):<40} {login:<26} p{pick.prio(i)}{' opus' if opus(i) else ''}  {i['title'][:60]}")
    if DRY:
        return
    path = f"repos/{o}/{r}/issues/{i['number']}/assignees"
    try:
        gh(path, "-X", "POST" if verb == "assign" else "DELETE", data={"assignees": [login]})
    except RuntimeError as e:
        print(f"  refused: {e}")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--per-account", type=int, default=8)
    ap.add_argument("--opus", type=int, default=2)
    ap.add_argument("--stale-hours", type=float, default=6)
    ap.add_argument("--active-hours", type=float, default=3)
    ap.add_argument("--boost", default="", help="short=stories[:opus],... e.g. rc=16:6 gives account rc 16 stories, 6 of them Opus")
    a = ap.parse_args()
    boost = {}
    # Standing boosts with an end time (accounts/assign-boost.txt, one `short=stories[:opus] until=<UTC ISO>` per line;
    # 29 Dec 2026: bb ran 16 workers until its weekly reset, and a one-off --boost wore off within 6 hours).
    try:
        for line in open(os.path.join(os.path.dirname(pick.HERE), "accounts", "assign-boost.txt")):
            spec, _, until = line.split("#")[0].strip().partition(" until=")
            if spec and (not until or datetime.fromisoformat(until.strip().replace("Z", "+00:00")) > datetime.now(timezone.utc)):
                a.boost = ",".join(filter(None, [spec.strip(), a.boost]))
    except OSError:
        pass
    for part in filter(None, a.boost.split(",")):
        short, _, spec = part.partition("=")
        n, _, o = spec.partition(":")
        boost[short.strip()] = (int(n), int(o) if o else a.opus)
    now = datetime.now(timezone.utc)
    since = (now - timedelta(hours=a.active_hours)).strftime("%Y-%m-%dT%H:%M:%SZ")
    held, active = {}, []
    shorts = logins()
    for login in shorts:
        time.sleep(2.5)  # search allows 30 a minute
        beat = heartbeat_since(shorts[login], since)
        if beat is not None:
            busy = beat
        else:
            # The search needs is:pr or is:issue: fine-grained tokens get 422 "Query must include 'is:issue' or
            # 'is:pull-request'" without it (31 Dec 2026: every coordinator round failed on it).
            try:
                busy = gh(f"search/issues?q=org:{ORG}+is:pr+author:{login}+created:>={since}&per_page=1").get("total_count", 0)
            except RuntimeError as e:
                print(f"activity search for {login} refused, counted inactive: {e}")
                busy = 0
        mine = ready(f"assignee:{login}", pages=1)
        keep = []
        for i in mine:
            if not busy:
                act("unassign", i, login)
            elif now - assigned_at(i, login) > timedelta(hours=a.stale_hours):
                act("unassign", i, login)
            else:
                keep.append(i)
        held[login] = keep
        if busy:
            active.append(login)
    print(f"active: {' '.join(active) or 'none'}")
    if not active:
        return
    pool = ready("no:assignee")
    while pool:
        progress = False
        for login in active:
            have = held[login]
            per, op = boost.get(shorts[login], (a.per_account, a.opus))
            if len(have) >= per:
                continue
            room_opus = sum(opus(i) for i in have) < op
            room_any = sum(not opus(i) for i in have) < per - op
            nxt = next((i for i in pool if (opus(i) and room_opus) or (not opus(i) and room_any)), None)
            if nxt is None:
                continue
            pool.remove(nxt)
            have.append(nxt)
            act("assign", nxt, login)
            progress = True
        if not progress:
            break
    for login in active:
        print(f"{login}: {len(held[login])} assigned")


if __name__ == "__main__":
    main()
