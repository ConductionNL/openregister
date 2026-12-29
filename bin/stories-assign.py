#!/usr/bin/env python3
"""Assign ready stories to the worker accounts by priority (accounts/WORKER.md, "Assignment"; Ruben, 24 Dec 2026).

  bin/stories-assign.py [--per-account 8] [--opus 2] [--stale-hours 6] [--active-hours 3]   # DRY=1 prints only

Each account with its own GitHub login (accounts/worker-logins.tsv) runs 6 Sonnet and 2 Opus workers, so it holds at
most 8 assigned ready stories, at most 2 of them `model:opus`: one per worker. An account counts as active when its
login commented or opened anything in the organisation in the last 3 hours; an inactive account (out of tokens) gets
its unclaimed stories back in the pool. A story assigned for 6 hours without a claim goes back too, so nothing waits on
an account that does not pick it up. The rest is filled from the unassigned ready stories, highest priority first,
round robin over the active accounts. REST only; run by the coordinator round.
"""
import argparse
import importlib.util
import os
import time
from datetime import datetime, timedelta, timezone

_spec = importlib.util.spec_from_file_location("pick", os.path.join(os.path.dirname(os.path.abspath(__file__)), "stories-pick.py"))
pick = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(pick)
gh, ready, ref, ORG = pick.gh, pick.ready, pick.ref, pick.ORG
DRY = bool(os.environ.get("DRY"))


def logins():
    p = os.path.join(os.path.dirname(pick.HERE), "accounts/worker-logins.tsv")
    out = {}
    for l in open(p):
        f = l.split("#")[0].split()
        if len(f) >= 2:
            out[f[1]] = f[0]
    return out


def heartbeat_since(short, since):
    """True when one of the account's workers wrote a heartbeat after `since` (ISO UTC): an account is active even
    before its own GitHub user shows activity (a new account, or one whose token was just switched)."""
    d = os.path.join(os.path.dirname(pick.HERE), "accounts", "heartbeat")
    try:
        names = [n for n in os.listdir(d) if n == f"{short}.log" or n.startswith(f"{short}-")]
    except OSError:
        return False
    for n in names:
        for line in open(os.path.join(d, n), errors="replace"):
            w = line.split()
            t = w[1] if w[:1] == ["-"] and len(w) > 1 else (w[0] if w else "")
            if t[:19] >= since[:19]:
                return True
    return False


def opus(i):
    return any(l["name"] == "model:opus" for l in i["labels"])


def assigned_at(i, login):
    o, r = i["repository_url"].rsplit("/", 2)[-2:]
    ev = gh(f"repos/{o}/{r}/issues/{i['number']}/events?per_page=100")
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
        busy = heartbeat_since(shorts[login], since) or \
            gh(f"search/issues?q=org:{ORG}+is:issue+involves:{login}+updated:>={since}&per_page=1").get("total_count", 0)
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
